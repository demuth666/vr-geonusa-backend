<?php

namespace Tests\Feature;

use App\Domain\Geometry\Models\GeometryShape;
use App\Domain\Geometry\Support\GeometryShapeReferenceData;
use App\Domain\Heritage\Models\HeritageObject;
use App\Domain\Heritage\Models\PanoramaNode;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\MachineLearning\Models\MlModelVersion;
use App\Domain\MachineLearning\Models\PanoramaGeometryHint;
use App\Filament\Resources\GeometryShapes\Pages\ManageGeometryShapes;
use Database\Seeders\BorobudurSeeder;
use Database\Seeders\GeometryDetectorSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class GeometryShapeStudyMaterialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3', ['url' => 'http://storage.test/vr-geonusa-dev']);
        $this->seed(BorobudurSeeder::class);
        $this->seed(GeometryDetectorSeeder::class);
    }

    public function test_all_eight_seeded_shapes_have_diagrams_and_complete_study_material(): void
    {
        $response = $this->getJson('/api/v1/geometry-shapes')
            ->assertOk()
            ->assertJsonCount(8, 'data');

        $shapes = collect($response->json('data'))->keyBy('slug');

        foreach (array_keys(GeometryShapeReferenceData::all()) as $slug) {
            $shape = $shapes->get($slug);

            $this->assertNotNull($shape, "Missing geometry shape '{$slug}'.");
            $this->assertStringEndsWith(
                "/images/geometry-shapes/{$slug}.png",
                $shape['diagram_image_url'],
            );
            $this->assertTrue(
                File::exists(public_path("images/geometry-shapes/{$slug}.png")),
                "Missing public diagram asset for '{$slug}'.",
            );
            $this->assertNotEmpty($shape['study_material']['diagram_caption']);
            $this->assertNotEmpty($shape['study_material']['definition']);
            $this->assertNotEmpty($shape['study_material']['elements']['summary']);
            $this->assertNotEmpty($shape['study_material']['surface_area']['formula']);
            $this->assertNotEmpty($shape['study_material']['volume']['formula']);
            $this->assertNotEmpty($shape['study_material']['symbols']);
        }
    }

    public function test_single_shape_endpoint_returns_prerequisites_variants_and_404_for_unknown(): void
    {
        $this->getJson('/api/v1/geometry-shapes/kerucut')
            ->assertOk()
            ->assertJsonPath('data.slug', 'kerucut')
            ->assertJsonPath('data.study_material.elements.vertices_label', 'titik puncak')
            ->assertJsonPath('data.study_material.prerequisites.0.label', 'Garis pelukis (s)')
            ->assertJsonPath('data.study_material.prerequisites.0.formula', 's = √(r² + t²)')
            ->assertJsonPath('data.study_material.volume.formula', 'V = ⅓πr²t');

        $this->getJson('/api/v1/geometry-shapes/setengah-bola')
            ->assertOk()
            ->assertJsonPath('data.study_material.surface_area.formula', 'L = 2πr² + πr² = 3πr²')
            ->assertJsonPath(
                'data.study_material.surface_area.variants.0.formula',
                'L = 2πr²',
            )
            ->assertJsonPath('data.study_material.volume.formula', 'V = ½ × ⁴⁄₃πr³ = ⅔πr³');

        $this->getJson('/api/v1/geometry-shapes/limas-segiempat')
            ->assertOk()
            ->assertJsonPath(
                'data.study_material.surface_area.formula',
                'L = luas alas + jumlah luas 4 sisi tegak (segitiga)',
            )
            ->assertJsonPath('data.study_material.volume.formula', 'V = ⅓ × luas alas × t');

        $this->getJson('/api/v1/geometry-shapes/prisma-segitiga')
            ->assertOk()
            ->assertJsonPath('data.study_material.prerequisites.0.label', 'Luas alas (segitiga)')
            ->assertJsonPath('data.study_material.volume.formula', 'V = luas alas × t = (½ × a × tₐ) × t');

        $this->getJson('/api/v1/geometry-shapes/tidak-ada')
            ->assertNotFound();
    }

    public function test_panorama_geometry_hints_and_learning_material_expose_shape_study_material(): void
    {
        $node = PanoramaNode::query()->where('slug', 'stupa-induk')->sole();
        $stupa = HeritageObject::query()->where('slug', 'stupa')->sole();
        $halfSphere = GeometryShape::query()->where('slug', 'setengah-bola')->sole();
        $tabung = GeometryShape::query()->where('slug', 'tabung')->sole();
        $modelVersion = MlModelVersion::query()
            ->where('version', GeometryDetectorSeeder::MODEL_VERSION)
            ->sole();

        PanoramaGeometryHint::create([
            'panorama_node_id' => $node->id,
            'ml_model_version_id' => $modelVersion->id,
            'geometry_shape_id' => $halfSphere->id,
            'class_key' => 'setengah_bola',
            'confidence' => 0.91,
            'yaw' => 12.0,
            'pitch' => -4.0,
            'width_deg' => 16.0,
            'height_deg' => 14.0,
        ]);

        PanoramaGeometryHint::create([
            'panorama_node_id' => $node->id,
            'ml_model_version_id' => $modelVersion->id,
            'geometry_shape_id' => $tabung->id,
            'class_key' => 'tabung',
            'confidence' => 0.82,
            'yaw' => -35.0,
            'pitch' => 2.0,
        ]);

        $this->getJson("/api/v1/panorama-nodes/{$node->id}")
            ->assertOk()
            ->assertJsonPath(
                'data.geometry_hints.0.geometry_shape.study_material.surface_area.short_formula',
                '3πr²',
            )
            ->assertJsonPath(
                'data.geometry_hints.1.geometry_shape.study_material.surface_area.variants.0.label',
                'Tabung tanpa tutup',
            )
            ->assertJsonPath(
                'data.geometry_hints.1.geometry_shape.study_material.volume.formula',
                'V = πr²t',
            );

        $this->getJson("/api/v1/heritage-objects/{$stupa->id}/learning-material")
            ->assertOk()
            ->assertJsonPath(
                'data.geometry_mappings.0.geometry_shape.study_material.diagram_caption',
                'Setengah bola · jari-jari r',
            )
            ->assertJsonPath(
                'data.geometry_mappings.0.geometry_shape.study_material.volume.short_formula',
                '⅔πr³',
            );
    }

    public function test_super_admin_can_update_shape_study_material_in_filament(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $kubus = GeometryShape::query()->where('slug', 'kubus')->sole();

        $this->callFilamentAction(
            Livewire::test(ManageGeometryShapes::class),
            TestAction::make('edit')->table($kubus),
            [
                'name' => 'Kubus',
                'description' => $kubus->description,
                'diagram_image_url' => 'images/geometry-shapes/kubus.png',
                'study_material' => array_replace_recursive($kubus->study_material, [
                    'diagram_caption' => 'Kubus · panjang rusuk s',
                ]),
            ],
        )->assertHasNoActionErrors();

        $this->getJson('/api/v1/geometry-shapes/kubus')
            ->assertOk()
            ->assertJsonPath('data.study_material.diagram_caption', 'Kubus · panjang rusuk s');
    }
}
