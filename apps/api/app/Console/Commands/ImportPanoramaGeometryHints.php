<?php

namespace App\Console\Commands;

use App\Domain\Heritage\Models\PanoramaNode;
use App\Domain\MachineLearning\Models\MlClassMapping;
use App\Domain\MachineLearning\Models\MlModelVersion;
use App\Domain\MachineLearning\Models\PanoramaGeometryHint;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

/**
 * Imports offline ML `(yaw, pitch)` geometry hints into `panorama_geometry_hints` idempotently.
 */
class ImportPanoramaGeometryHints extends Command
{
    protected $signature = 'panoramas:import-hints
        {file : Path ke file JSON hasil pemindaian layanan ML}';

    protected $description = 'Impor hasil pra-deteksi bentuk geometri panorama dari JSON layanan ML ke database.';

    public function handle(): int
    {
        $fileArg = (string) $this->argument('file');
        $resolvedPath = str_starts_with($fileArg, '/') ? $fileArg : base_path($fileArg);

        if (! File::isFile($resolvedPath)) {
            $this->error("File tidak ditemukan: {$resolvedPath}");

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($resolvedPath), true);
        $payload = $this->validatePayload($decoded);

        if ($payload === null) {
            return self::FAILURE;
        }

        $modelVersion = MlModelVersion::query()
            ->where('version', $payload['model_version'])
            ->first();

        if (! $modelVersion) {
            $this->error("MlModelVersion '{$payload['model_version']}' belum terdaftar. Jalankan GeometryDetectorSeeder terlebih dahulu.");

            return self::FAILURE;
        }

        $shapeIdsByClass = MlClassMapping::query()
            ->where('ml_model_version_id', $modelVersion->id)
            ->pluck('geometry_shape_id', 'class_key')
            ->all();

        [$nodeIdsByUrl, $existingNodeIds, $refreshedNodeIds] = $this->resolveTargetNodes($payload);

        $rows = [];
        $skippedUnmapped = 0;
        $skippedMissingNode = 0;
        $now = now();

        foreach ($payload['hints'] as $hint) {
            $nodeId = $this->resolveHintNodeId($hint, $nodeIdsByUrl, $existingNodeIds);

            if ($nodeId === null) {
                $skippedMissingNode++;

                continue;
            }

            $shapeId = $shapeIdsByClass[$hint['class_key']] ?? null;
            if ($shapeId === null) {
                $skippedUnmapped++;

                continue;
            }

            $refreshedNodeIds[$nodeId] = true;

            $rows[] = [
                'panorama_node_id' => $nodeId,
                'ml_model_version_id' => $modelVersion->id,
                'geometry_shape_id' => (int) $shapeId,
                'class_key' => (string) $hint['class_key'],
                'confidence' => round((float) $hint['confidence'], 4),
                'yaw' => round((float) $hint['yaw'], 3),
                'pitch' => round((float) $hint['pitch'], 3),
                'width_deg' => isset($hint['width_deg']) ? round((float) $hint['width_deg'], 3) : null,
                'height_deg' => isset($hint['height_deg']) ? round((float) $hint['height_deg'], 3) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $nodeIdsToRefresh = array_keys($refreshedNodeIds);
        DB::transaction(function () use ($nodeIdsToRefresh, $rows): void {
            if ($nodeIdsToRefresh !== []) {
                // Replace any prior model version's display hints on the re-scanned nodes
                // so the frontend never renders overlapping v1 + v2 boxes at the same time.
                PanoramaGeometryHint::query()
                    ->whereIn('panorama_node_id', $nodeIdsToRefresh)
                    ->delete();
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                PanoramaGeometryHint::query()->insert($chunk);
            }
        });

        $this->info("Impor hints selesai untuk model '{$modelVersion->version}'.");
        $this->line('Node dipindai         : '.count($nodeIdsToRefresh));
        $this->line('Hint tersimpan        : '.count($rows));
        $this->line("Dilewati (unmapped)   : {$skippedUnmapped}");
        $this->line("Dilewati (node hilang): {$skippedMissingNode}");

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validatePayload(mixed $decoded): ?array
    {
        $validator = Validator::make(is_array($decoded) ? $decoded : [], [
            'model_version' => ['required', 'string', 'max:255'],
            'scanned_node_ids' => ['sometimes', 'array'],
            'scanned_node_ids.*' => ['integer', 'min:1'],
            'scanned_panorama_urls' => ['sometimes', 'array'],
            'scanned_panorama_urls.*' => ['string', 'max:1024'],
            'hints' => ['present', 'array'],
            'hints.*.panorama_node_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'hints.*.panorama_url' => ['sometimes', 'nullable', 'string', 'max:1024'],
            'hints.*.class_key' => ['required', 'string', 'max:255'],
            'hints.*.confidence' => ['required', 'numeric', 'between:0,1'],
            'hints.*.yaw' => ['required', 'numeric', 'between:-180,180'],
            'hints.*.pitch' => ['required', 'numeric', 'between:-90,90'],
            'hints.*.width_deg' => ['nullable', 'numeric', 'between:0.1,180'],
            'hints.*.height_deg' => ['nullable', 'numeric', 'between:0.1,180'],
        ]);

        $validator->after(function ($validator) use ($decoded): void {
            if (! is_array($decoded) || ! is_array($decoded['hints'] ?? null)) {
                return;
            }

            foreach ($decoded['hints'] as $index => $hint) {
                if (! is_array($hint)) {
                    continue;
                }

                $hasNodeId = isset($hint['panorama_node_id']) && $hint['panorama_node_id'] !== '';
                $hasUrl = isset($hint['panorama_url']) && trim((string) $hint['panorama_url']) !== '';

                if (! $hasNodeId && ! $hasUrl) {
                    $validator->errors()->add(
                        "hints.{$index}",
                        'Setiap hint wajib memiliki panorama_node_id atau panorama_url.'
                    );
                }
            }
        });

        if ($validator->fails()) {
            $this->error('Format JSON hints tidak valid: '.$validator->errors()->first());

            return null;
        }

        return $validator->validated();
    }

    /**
     * Resolves portable `panorama_url` keys first so imports work across databases whose auto-increment IDs differ.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: array<string, int>, 1: array<int, int>, 2: array<int, true>}
     */
    private function resolveTargetNodes(array $payload): array
    {
        $scannedUrls = collect($payload['scanned_panorama_urls'] ?? [])
            ->map(fn ($url): string => trim((string) $url))
            ->filter()
            ->unique()
            ->values();

        $hintUrls = collect($payload['hints'])
            ->map(fn (array $hint): string => trim((string) ($hint['panorama_url'] ?? '')))
            ->filter()
            ->unique()
            ->values();

        $allUrls = $scannedUrls->merge($hintUrls)->unique()->values()->all();

        $nodeIdsByUrl = $allUrls === []
            ? []
            : PanoramaNode::query()
                ->whereIn('panorama_url', $allUrls)
                ->pluck('id', 'panorama_url')
                ->map(fn ($id): int => (int) $id)
                ->all();

        $hasPortableUrls = $allUrls !== [];

        $fallbackHintNodeIds = collect($payload['hints'])
            ->filter(fn (array $hint): bool => trim((string) ($hint['panorama_url'] ?? '')) === '')
            ->pluck('panorama_node_id')
            ->filter(fn ($id): bool => $id !== null && $id !== '')
            ->map(fn ($id): int => (int) $id);

        // When portable panorama_url keys are present, ignore source-DB scanned_node_ids to avoid
        // deleting hints on unrelated target-DB nodes that happen to share numeric IDs.
        $candidateNodeIds = $hasPortableUrls
            ? $fallbackHintNodeIds->unique()->values()->all()
            : collect($payload['scanned_node_ids'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->merge($fallbackHintNodeIds)
                ->unique()
                ->values()
                ->all();

        $existingNodeIds = $candidateNodeIds === []
            ? []
            : PanoramaNode::query()
                ->whereIn('id', $candidateNodeIds)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->flip()
                ->all();

        $refreshedNodeIds = [];

        foreach ($scannedUrls as $url) {
            if (isset($nodeIdsByUrl[$url])) {
                $refreshedNodeIds[$nodeIdsByUrl[$url]] = true;
            }
        }

        foreach (array_keys($existingNodeIds) as $id) {
            $refreshedNodeIds[(int) $id] = true;
        }

        return [$nodeIdsByUrl, $existingNodeIds, $refreshedNodeIds];
    }

    /**
     * @param  array<string, mixed>  $hint
     * @param  array<string, int>  $nodeIdsByUrl
     * @param  array<int, int>  $existingNodeIds
     */
    private function resolveHintNodeId(array $hint, array $nodeIdsByUrl, array $existingNodeIds): ?int
    {
        $url = trim((string) ($hint['panorama_url'] ?? ''));

        if ($url !== '') {
            return $nodeIdsByUrl[$url] ?? null;
        }

        $nodeId = isset($hint['panorama_node_id']) ? (int) $hint['panorama_node_id'] : null;

        return $nodeId !== null && isset($existingNodeIds[$nodeId]) ? $nodeId : null;
    }
}
