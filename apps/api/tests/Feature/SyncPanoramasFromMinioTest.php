<?php

namespace Tests\Feature;

use App\Domain\Heritage\Models\HeritageArea;
use App\Domain\Heritage\Models\PanoramaNode;
use Database\Seeders\BorobudurSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SyncPanoramasFromMinioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3', ['url' => 'http://127.0.0.1:9000/vr-geonusa-dev']);
        $this->seed(BorobudurSeeder::class);
    }

    public function test_it_syncs_areas_and_nodes_from_minio_and_encodes_spaces_in_urls(): void
    {
        Storage::disk('s3')->put('panorama/Halaman 1/Halaman -087.jpg', 'img-1');
        Storage::disk('s3')->put('panorama/Halaman 1/Halaman -088.jpg', 'img-2');
        Storage::disk('s3')->put('panorama/Lorong 1/Lorong-001.webp', 'img-3');
        Storage::disk('s3')->put('panorama/Halaman 1/.DS_Store', 'junk');
        Storage::disk('s3')->put('panorama/readme.txt', 'ignore');
        Storage::disk('s3')->put('other/ignored.jpg', 'outside-prefix');

        $this->artisan('panoramas:sync-minio')
            ->assertExitCode(0);

        $halaman1 = HeritageArea::query()->where('slug', 'halaman-1')->first();
        $lorong1 = HeritageArea::query()->where('slug', 'lorong-1')->first();

        $this->assertNotNull($halaman1);
        $this->assertSame('Halaman 1', $halaman1->name);
        $this->assertNotNull($lorong1);
        $this->assertSame('Lorong 1', $lorong1->name);

        // 1 seeded area + 2 synced areas, 3 seeded nodes + 3 synced nodes.
        $this->assertDatabaseCount('heritage_areas', 3);
        $this->assertDatabaseCount('panorama_nodes', 6);

        $node = PanoramaNode::query()
            ->where('panorama_url', 'panorama/Halaman 1/Halaman -087.jpg')
            ->firstOrFail();

        $this->assertSame('Halaman -087', $node->name);
        $this->assertSame(
            'http://127.0.0.1:9000/vr-geonusa-dev/panorama/Halaman%201/Halaman%20-087.jpg',
            $node->panoramaUrl(),
        );

        $this->getJson("/api/v1/panorama-nodes/{$node->id}")
            ->assertOk()
            ->assertJsonPath(
                'data.panorama_url',
                'http://127.0.0.1:9000/vr-geonusa-dev/panorama/Halaman%201/Halaman%20-087.jpg',
            );
    }

    public function test_it_is_idempotent_and_handles_colliding_filenames_across_extensions(): void
    {
        Storage::disk('s3')->put('panorama/Teras 1/Stupa.jpg', 'img-1');
        Storage::disk('s3')->put('panorama/Teras 1/Stupa.png', 'img-2');

        $this->artisan('panoramas:sync-minio')->assertExitCode(0);
        $this->artisan('panoramas:sync-minio')->assertExitCode(0);

        $this->assertDatabaseCount('heritage_areas', 2);
        $this->assertDatabaseCount('panorama_nodes', 5);
    }

    public function test_dry_run_does_not_write_to_database(): void
    {
        Storage::disk('s3')->put('panorama/Undag/Undag-01.jpg', 'img-1');

        $this->artisan('panoramas:sync-minio', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertDatabaseCount('heritage_areas', 1);
        $this->assertDatabaseCount('panorama_nodes', 3);
    }

    public function test_it_fails_cleanly_for_missing_site_or_empty_prefix(): void
    {
        $this->artisan('panoramas:sync-minio', ['--site' => 'prambanan'])
            ->assertExitCode(1);

        $this->artisan('panoramas:sync-minio', ['--prefix' => '/'])
            ->assertExitCode(1);
    }
}
