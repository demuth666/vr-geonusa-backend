<?php

namespace Tests\Feature;

use App\Domain\Heritage\Models\PanoramaNode;
use Database\Seeders\BorobudurSeeder;
use Database\Seeders\GeometryDetectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PanoramaGeometryHintsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3', ['url' => 'http://127.0.0.1:9000/vr-geonusa-dev']);
        $this->seed(BorobudurSeeder::class);
        $this->seed(GeometryDetectorSeeder::class);
    }

    public function test_it_exports_manifest_and_imports_hints_idempotently_with_node_resolution(): void
    {
        $stupaNode = PanoramaNode::query()->where('slug', 'stupa-induk')->firstOrFail();
        $timurNode = PanoramaNode::query()->where('slug', 'pelataran-timur')->firstOrFail();

        $manifestPath = storage_path('app/test-scan-manifest.json');
        $hintsPath = storage_path('app/test-scan-hints.json');

        try {
            $this->artisan('panoramas:export-scan-manifest', [
                '--base-url' => 'http://minio:9000/vr-geonusa-dev',
                '--output' => $manifestPath,
            ])->assertExitCode(0);

            $manifest = json_decode(File::get($manifestPath), true);
            $this->assertCount(3, $manifest['nodes']);
            $this->assertSame(
                'http://minio:9000/vr-geonusa-dev/panoramas/borobudur/stupa-induk.jpg',
                collect($manifest['nodes'])->firstWhere('panorama_node_id', $stupaNode->id)['url'],
            );

            File::put($hintsPath, json_encode([
                'model_version' => GeometryDetectorSeeder::MODEL_VERSION,
                'scanned_node_ids' => [$stupaNode->id, $timurNode->id],
                'hints' => [
                    [
                        'panorama_node_id' => $stupaNode->id,
                        'class_key' => 'setengah_bola',
                        'confidence' => 0.88,
                        'yaw' => 15.5,
                        'pitch' => -4.0,
                        'width_deg' => 18.25,
                        'height_deg' => 14.5,
                    ],
                    [
                        'panorama_node_id' => $timurNode->id,
                        'class_key' => 'kubus',
                        'confidence' => 0.79,
                        'yaw' => -60.0,
                        'pitch' => 5.0,
                    ],
                    [
                        'panorama_node_id' => $timurNode->id,
                        'class_key' => 'unknown_shape',
                        'confidence' => 0.91,
                        'yaw' => 0.0,
                        'pitch' => 0.0,
                    ],
                ],
            ]));

            // Run import twice to verify idempotency.
            $this->artisan('panoramas:import-hints', ['file' => $hintsPath])->assertExitCode(0);
            $this->artisan('panoramas:import-hints', ['file' => $hintsPath])->assertExitCode(0);

            $this->assertDatabaseCount('panorama_geometry_hints', 2);

            // Stupa Induk has Stupa -> Setengah Bola heritage mapping.
            $this->getJson("/api/v1/panorama-nodes/{$stupaNode->id}")
                ->assertOk()
                ->assertJsonCount(1, 'data.geometry_hints')
                ->assertJsonPath('data.geometry_hints.0.class', 'setengah_bola')
                ->assertJsonPath('data.geometry_hints.0.width_deg', 18.25)
                ->assertJsonPath('data.geometry_hints.0.height_deg', 14.5)
                ->assertJsonPath('data.geometry_hints.0.geometry_shape.slug', 'setengah-bola')
                ->assertJsonPath('data.geometry_hints.0.heritage_mappings.0.heritage_object.slug', 'stupa');

            // Pelataran Timur has no heritage annotation, yet Kubus hint is still exposed.
            $this->getJson("/api/v1/panorama-nodes/{$timurNode->id}")
                ->assertOk()
                ->assertJsonCount(1, 'data.geometry_hints')
                ->assertJsonPath('data.geometry_hints.0.class', 'kubus')
                ->assertJsonPath('data.geometry_hints.0.geometry_shape.slug', 'kubus')
                ->assertJsonPath('data.geometry_hints.0.heritage_mappings', []);
        } finally {
            @unlink($manifestPath);
            @unlink($hintsPath);
        }
    }

    public function test_import_fails_cleanly_for_unregistered_model_version(): void
    {
        $hintsPath = storage_path('app/test-unknown-hints.json');

        try {
            File::put($hintsPath, json_encode([
                'model_version' => 'missing-v99',
                'hints' => [],
            ]));

            $this->artisan('panoramas:import-hints', ['file' => $hintsPath])
                ->assertExitCode(1);
        } finally {
            @unlink($hintsPath);
        }
    }
}
