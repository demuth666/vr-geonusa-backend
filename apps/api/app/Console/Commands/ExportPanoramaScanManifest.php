<?php

namespace App\Console\Commands;

use App\Domain\Heritage\Models\HeritageSite;
use App\Domain\Heritage\Models\PanoramaNode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Exports a JSON manifest of panorama nodes and fetchable MinIO URLs for offline ML scanning.
 */
class ExportPanoramaScanManifest extends Command
{
    protected $signature = 'panoramas:export-scan-manifest
        {--site=borobudur : Slug HeritageSite}
        {--prefix= : Filter prefix key panorama_url (opsional)}
        {--area= : Filter slug HeritageArea (opsional)}
        {--limit= : Batasi jumlah node (opsional)}
        {--base-url= : Override base URL bucket, mis. http://minio:9000/vr-geonusa-dev}
        {--output=storage/app/panorama-scan-manifest.json : Lokasi file JSON output}';

    protected $description = 'Ekspor daftar panorama node ke manifest JSON untuk pemindaian offline layanan ML.';

    public function handle(): int
    {
        $siteSlug = trim((string) $this->option('site'));
        $site = HeritageSite::query()->where('slug', $siteSlug)->first();

        if (! $site) {
            $this->error("HeritageSite '{$siteSlug}' tidak ditemukan.");

            return self::FAILURE;
        }

        $query = PanoramaNode::query()
            ->whereHas('heritageArea', function ($areaQuery) use ($site): void {
                $areaQuery->where('heritage_site_id', $site->id);

                $areaSlug = trim((string) $this->option('area'));
                if ($areaSlug !== '') {
                    $areaQuery->where('slug', $areaSlug);
                }
            })
            ->orderBy('id');

        $prefix = trim((string) $this->option('prefix'), '/');
        if ($prefix !== '') {
            $query->where('panorama_url', 'like', $prefix.'/%');
        }

        $limitOption = $this->option('limit');
        if ($limitOption !== null && $limitOption !== '') {
            $limit = (int) $limitOption;
            if ($limit <= 0) {
                $this->error('Opsi --limit harus bernilai positif.');

                return self::FAILURE;
            }
            $query->limit($limit);
        }

        $baseUrlOption = trim((string) $this->option('base-url'));
        $baseUrl = $baseUrlOption !== '' ? $baseUrlOption : null;

        $nodes = $query->get()->map(fn (PanoramaNode $node): array => [
            'panorama_node_id' => $node->id,
            'slug' => $node->slug,
            'panorama_url' => $node->panorama_url,
            'url' => $node->panoramaUrl($baseUrl),
        ])->values()->all();

        $outputPath = (string) $this->option('output');
        $resolvedOutput = str_starts_with($outputPath, '/')
            ? $outputPath
            : base_path($outputPath);

        File::ensureDirectoryExists(dirname($resolvedOutput));
        File::put($resolvedOutput, json_encode(['nodes' => $nodes], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->info('Manifest diekspor: '.count($nodes)." node -> {$resolvedOutput}");

        return self::SUCCESS;
    }
}
