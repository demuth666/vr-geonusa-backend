<?php

namespace App\Console\Commands;

use App\Domain\Heritage\Models\HeritageArea;
use App\Domain\Heritage\Models\HeritageSite;
use App\Domain\Heritage\Models\PanoramaNode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Syncs panorama folders and image objects from MinIO (disk s3) into heritage_areas and panorama_nodes.
 */
class SyncPanoramasFromMinio extends Command
{
    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const MAX_PATH_LENGTH = 255;

    protected $signature = 'panoramas:sync-minio
        {--prefix=panorama : Prefix folder objek panorama di disk s3}
        {--site=borobudur : Slug HeritageSite tujuan}
        {--dry-run : Simulasikan sinkronisasi tanpa menulis ke database}';

    protected $description = 'Sinkronkan folder dan gambar panorama dari MinIO (disk s3) ke heritage_areas dan panorama_nodes.';

    public function handle(): int
    {
        $prefix = trim((string) $this->option('prefix'), '/');

        if ($prefix === '') {
            $this->error('Opsi --prefix tidak boleh kosong.');

            return self::FAILURE;
        }

        $siteSlug = trim((string) $this->option('site'));
        $site = HeritageSite::query()->where('slug', $siteSlug)->first();

        if (! $site) {
            $this->error("HeritageSite dengan slug '{$siteSlug}' tidak ditemukan. Jalankan BorobudurSeeder atau buat situs terlebih dahulu.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $files = Storage::disk('s3')->allFiles($prefix);
        sort($files, SORT_NATURAL | SORT_FLAG_CASE);

        [$items, $ignoredFiles] = $this->parseItems($files, $prefix);

        $summary = $this->syncItems($site, $items, $dryRun);
        $summary['ignored_files'] = $ignoredFiles;

        $this->renderSummary($site, $prefix, $dryRun, count($files), $summary);

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string>  $files
     * @return array{0: list<array{area_name: string, area_slug: string, node_name: string, object_key: string}>, 1: int}
     */
    private function parseItems(array $files, string $prefix): array
    {
        $items = [];
        $ignored = 0;

        foreach ($files as $objectKey) {
            $extension = strtolower(pathinfo($objectKey, PATHINFO_EXTENSION));

            if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                $ignored++;

                continue;
            }

            if (strlen($objectKey) > self::MAX_PATH_LENGTH) {
                $this->warn("Melewati objek karena path melebihi 255 karakter: {$objectKey}");
                $ignored++;

                continue;
            }

            $relative = str_starts_with($objectKey, $prefix.'/')
                ? Str::after($objectKey, $prefix.'/')
                : $objectKey;

            $nodeName = trim(pathinfo($relative, PATHINFO_FILENAME));

            if ($nodeName === '') {
                $ignored++;

                continue;
            }

            $dir = dirname($relative);
            $areaName = ($dir === '.' || $dir === '')
                ? 'Umum'
                : str_replace('/', ' - ', trim($dir, '/'));

            $items[] = [
                'area_name' => $areaName,
                'area_slug' => Str::substr(Str::slug($areaName) ?: 'area', 0, 240),
                'node_name' => $nodeName,
                'object_key' => $objectKey,
            ];
        }

        return [$items, $ignored];
    }

    /**
     * @param  list<array{area_name: string, area_slug: string, node_name: string, object_key: string}>  $items
     * @return array{areas_created: int, nodes_created: int, nodes_skipped: int}
     */
    private function syncItems(HeritageSite $site, array $items, bool $dryRun): array
    {
        $areasBySlug = HeritageArea::query()
            ->where('heritage_site_id', $site->id)
            ->get()
            ->keyBy('slug')
            ->all();

        $existingUrls = PanoramaNode::query()
            ->whereHas('heritageArea', fn ($query) => $query->where('heritage_site_id', $site->id))
            ->pluck('id', 'panorama_url')
            ->all();

        $areasCreated = 0;
        $nodesCreated = 0;
        $nodesSkipped = 0;

        $apply = function () use ($site, $items, $dryRun, &$areasBySlug, &$existingUrls, &$areasCreated, &$nodesCreated, &$nodesSkipped): void {
            foreach ($items as $item) {
                $areaSlug = $item['area_slug'];

                if (! isset($areasBySlug[$areaSlug])) {
                    $areasBySlug[$areaSlug] = $dryRun
                        ? true
                        : HeritageArea::create([
                            'heritage_site_id' => $site->id,
                            'name' => $item['area_name'],
                            'slug' => $areaSlug,
                        ]);
                    $areasCreated++;
                }

                if (isset($existingUrls[$item['object_key']])) {
                    $nodesSkipped++;

                    continue;
                }

                if (! $dryRun) {
                    /** @var HeritageArea $area */
                    $area = $areasBySlug[$areaSlug];

                    PanoramaNode::create([
                        'heritage_area_id' => $area->id,
                        'name' => $item['node_name'],
                        'panorama_url' => $item['object_key'],
                    ]);
                }

                $existingUrls[$item['object_key']] = true;
                $nodesCreated++;
            }
        };

        if ($dryRun) {
            $apply();
        } else {
            DB::transaction($apply);
        }

        return [
            'areas_created' => $areasCreated,
            'nodes_created' => $nodesCreated,
            'nodes_skipped' => $nodesSkipped,
        ];
    }

    /**
     * @param  array{areas_created: int, nodes_created: int, nodes_skipped: int, ignored_files: int}  $summary
     */
    private function renderSummary(
        HeritageSite $site,
        string $prefix,
        bool $dryRun,
        int $totalScanned,
        array $summary,
    ): void {
        if ($dryRun) {
            $this->warn('Mode dry-run aktif: tidak ada perubahan yang disimpan ke database.');
        }

        $this->info("Sinkronisasi MinIO selesai untuk situs '{$site->name}' (prefix: {$prefix}/).");
        $this->line("Total objek ditemukan : {$totalScanned}");
        $this->line("Area baru dibuat      : {$summary['areas_created']}");
        $this->line("Node baru dibuat      : {$summary['nodes_created']}");
        $this->line("Node sudah ada        : {$summary['nodes_skipped']}");
        $this->line("Objek diabaikan       : {$summary['ignored_files']}");
    }
}
