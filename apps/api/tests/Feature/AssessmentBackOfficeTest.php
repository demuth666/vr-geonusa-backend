<?php

namespace Tests\Feature;

use App\Domain\Heritage\Models\HeritageObject;
use App\Domain\Heritage\Models\PanoramaNode;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Learning\Actions\ManageLearningExperienceRevision;
use App\Domain\Learning\Models\Quiz;
use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\ResearchStudy;
use App\Filament\Resources\AssessmentInstruments\AssessmentInstrumentResource;
use App\Filament\Resources\AssessmentInstruments\Pages\ManageAssessmentInstruments;
use Database\Seeders\BorobudurSeeder;
use Database\Seeders\UserSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class AssessmentBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_internal_roles_can_view_assessment_instruments_but_students_cannot(): void
    {
        foreach ([UserRole::SuperAdmin, UserRole::Researcher, UserRole::Teacher] as $role) {
            $this->assertTrue(Gate::forUser($this->createUser($role))->allows('viewAny', AssessmentInstrument::class));
        }

        $student = StudentProfile::query()->firstOrFail()->user;

        $this->assertFalse(Gate::forUser($student)->allows('viewAny', AssessmentInstrument::class));
        $this->actingAs($student)
            ->get(AssessmentInstrumentResource::getUrl('index'))
            ->assertForbidden();

        $this->actingAs($this->createUser(UserRole::Teacher))
            ->get(AssessmentInstrumentResource::getUrl('index'))
            ->assertOk();
    }

    public function test_only_super_admin_can_manage_assessment_instruments(): void
    {
        $study = ResearchStudy::create(['name' => 'Borobudur Assessment Policy']);
        $instrument = AssessmentInstrument::create([
            'research_study_id' => $study->id,
            'type' => 'pretest',
            'title' => 'Policy Pretest',
        ]);
        $superAdmin = $this->createUser(UserRole::SuperAdmin);

        $this->assertTrue(Gate::forUser($superAdmin)->allows('create', AssessmentInstrument::class));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('update', $instrument));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('delete', $instrument));

        $teacher = $this->createUser(UserRole::Teacher);
        $this->assertFalse(Gate::forUser($teacher)->allows('create', AssessmentInstrument::class));
        $this->assertFalse(Gate::forUser($teacher)->allows('update', $instrument));
        $this->assertFalse(Gate::forUser($teacher)->allows('delete', $instrument));

        $this->actingAs($teacher);

        Livewire::test(ManageAssessmentInstruments::class)
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($instrument))
            ->assertActionHidden(TestAction::make('delete')->table($instrument));
    }

    public function test_filament_authored_pretest_is_used_by_student_api_without_answer_leaks(): void
    {
        $study = ResearchStudy::default();

        $this->seed(BorobudurSeeder::class);
        app(ManageLearningExperienceRevision::class)->createAndPublish(
            $study->id,
            [PanoramaNode::query()->firstOrFail()->id],
            [HeritageObject::query()->sole()->id],
            [Quiz::query()->sole()->id],
        );

        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            'create',
            fn (array $state): array => $this->instrumentFormState(
                $state,
                'pretest',
                true,
            ),
        )
            ->assertHasNoActionErrors();

        $instrument = AssessmentInstrument::query()->with('items.options')->sole();
        $this->assertSame($study->id, $instrument->research_study_id);
        $this->assertSame([1], $instrument->items->pluck('position')->all());
        $this->assertSame([1, 2], $instrument->items->sole()->options->pluck('position')->all());
        $this->assertSame(1, $instrument->items->sole()->options->where('is_correct', true)->count());

        $profile = StudentProfile::query()->firstOrFail();
        $participant = $profile->researchParticipants()->sole();
        Sanctum::actingAs($profile->user);

        $session = $this->postJson('/api/v1/learning-sessions', [
            'respondent_code' => $participant->respondent_code,
        ])->assertCreated();

        $response = $this->postJson(
            "/api/v1/learning-sessions/{$session->json('data.id')}/assessment-attempts",
            [],
            ['X-Session-Write-Token' => $session->json('data.write_token')],
        )
            ->assertCreated()
            ->assertJsonPath('data.title', 'Filament Pretest')
            ->assertJsonPath('data.items.0.prompt', 'Bentuk apa yang mendekati stupa?')
            ->assertJsonPath('data.items.0.photo_caption', 'Foto stupa Borobudur')
            ->assertJsonPath('data.items.0.options.0.text', 'Setengah bola');

        $this->assertStringEndsWith('/images/assessments/spatial/q01-photo.jpg', (string) $response->json('data.items.0.photo_url'));
        $this->assertStringEndsWith('/images/assessments/spatial/q01-diagram.png', (string) $response->json('data.items.0.diagram_url'));
        $this->assertStringEndsWith('/images/assessments/spatial/q01-opt-a.png', (string) $response->json('data.items.0.options.0.image_url'));
        $this->assertStringNotContainsString('is_correct', $response->getContent());
    }

    public function test_instrument_form_enforces_correct_answer_semantics(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            'create',
            fn (array $state): array => $this->instrumentFormState(
                $state,
                'self_efficacy',
                true,
            ),
        )
            ->assertHasActionErrors(['items']);

        $this->assertDatabaseCount('assessment_instruments', 0);
    }

    public function test_editing_assessment_instrument_hydrates_existing_correct_answers(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            'create',
            fn (array $state): array => $this->instrumentFormState(
                $state,
                'pretest',
                false,
            ),
        )->assertHasNoActionErrors();

        $instrument = AssessmentInstrument::query()->with('items.options')->sole();

        Livewire::test(ManageAssessmentInstruments::class)
            ->mountAction(TestAction::make('edit')->table($instrument))
            ->fillForm(function (array $state): array {
                $itemKey = array_key_first($state['items']);
                $optionKeys = array_keys($state['items'][$itemKey]['options']);

                $this->assertFalse((bool) ($state['items'][$itemKey]['options'][$optionKeys[0]]['is_correct'] ?? false));
                $this->assertTrue((bool) ($state['items'][$itemKey]['options'][$optionKeys[1]]['is_correct'] ?? false));

                return $state;
            })
            ->callMountedAction()
            ->assertHasNoActionErrors();
    }

    public function test_editing_assessment_instrument_switches_correct_answer_to_earlier_option(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            'create',
            fn (array $state): array => $this->instrumentFormState(
                $state,
                'pretest',
                false,
            ),
        )->assertHasNoActionErrors();

        $instrument = AssessmentInstrument::query()->with('items.options')->sole();

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            TestAction::make('edit')->table($instrument),
            function (array $state): array {
                $itemKey = array_key_first($state['items']);
                $optionKeys = array_keys($state['items'][$itemKey]['options']);

                $state['items'][$itemKey]['options'][$optionKeys[0]]['is_correct'] = true;
                $state['items'][$itemKey]['options'][$optionKeys[1]]['is_correct'] = false;

                return $state;
            },
        )->assertHasNoActionErrors();

        $instrument->refresh()->load('items.options');
        $this->assertSame(
            [true, false],
            $instrument->items->sole()->options->pluck('is_correct')->all(),
        );
    }

    public function test_editing_assessment_instrument_can_add_new_correct_option(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            'create',
            fn (array $state): array => $this->instrumentFormState(
                $state,
                'pretest',
                false,
            ),
        )->assertHasNoActionErrors();

        $instrument = AssessmentInstrument::query()->with('items.options')->sole();

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            TestAction::make('edit')->table($instrument),
            function (array $state): array {
                $itemKey = array_key_first($state['items']);
                $optionKeys = array_keys($state['items'][$itemKey]['options']);

                $state['items'][$itemKey]['options'][$optionKeys[0]]['is_correct'] = false;
                $state['items'][$itemKey]['options'][$optionKeys[1]]['is_correct'] = false;
                $state['items'][$itemKey]['options'][(string) Str::uuid()] = [
                    'text' => 'Limas segi empat',
                    'image_url' => null,
                    'is_correct' => true,
                ];

                return $state;
            },
        )->assertHasNoActionErrors();

        $instrument->refresh()->load('items.options');
        $this->assertSame(
            [false, false, true],
            $instrument->items->sole()->options->pluck('is_correct')->all(),
        );
    }

    public function test_editing_assessment_instrument_can_add_new_item_and_edit_self_efficacy(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            'create',
            fn (array $state): array => $this->instrumentFormState(
                $state,
                'self_efficacy',
                false,
            ),
        )->assertHasNoActionErrors();

        $instrument = AssessmentInstrument::query()->with('items.options')->sole();

        $this->callFilamentAction(
            Livewire::test(ManageAssessmentInstruments::class),
            TestAction::make('edit')->table($instrument),
            function (array $state): array {
                $state['items'][(string) Str::uuid()] = [
                    'prompt' => 'Saya percaya diri menentukan bangun ruang.',
                    'photo_url' => null,
                    'photo_caption' => null,
                    'diagram_url' => null,
                    'diagram_caption' => null,
                    'options' => [
                        (string) Str::uuid() => [
                            'text' => 'Sangat setuju',
                            'image_url' => null,
                            'is_correct' => false,
                        ],
                        (string) Str::uuid() => [
                            'text' => 'Tidak setuju',
                            'image_url' => null,
                            'is_correct' => false,
                        ],
                    ],
                ];

                return $state;
            },
        )->assertHasNoActionErrors();

        $instrument->refresh()->load('items.options');
        $this->assertCount(2, $instrument->items);
        $this->assertSame(
            [false, false],
            $instrument->items->last()->options->pluck('is_correct')->all(),
        );
    }

    /** @param array<string, mixed> $state */
    private function instrumentFormState(
        array $state,
        string $type,
        bool $firstOptionIsCorrect,
    ): array {
        $itemKey = array_key_first($state['items']);
        $optionKey = array_key_first($state['items'][$itemKey]['options']);

        return [
            'type' => $type,
            'title' => $type === 'pretest' ? 'Filament Pretest' : 'Invalid Self-Efficacy',
            'items' => [
                $itemKey => [
                    'prompt' => $type === 'pretest'
                        ? 'Bentuk apa yang mendekati stupa?'
                        : 'Saya yakin memahami geometri.',
                    'photo_url' => $type === 'pretest' ? 'images/assessments/spatial/q01-photo.jpg' : null,
                    'photo_caption' => $type === 'pretest' ? 'Foto stupa Borobudur' : null,
                    'diagram_url' => $type === 'pretest' ? 'images/assessments/spatial/q01-diagram.png' : null,
                    'diagram_caption' => null,
                    'options' => [
                        $optionKey => [
                            'text' => $type === 'pretest' ? 'Setengah bola' : 'Setuju',
                            'image_url' => $type === 'pretest' ? 'images/assessments/spatial/q01-opt-a.png' : null,
                            'is_correct' => $firstOptionIsCorrect,
                        ],
                        (string) Str::uuid() => [
                            'text' => $type === 'pretest' ? 'Kubus' : 'Tidak setuju',
                            'image_url' => null,
                            'is_correct' => $type === 'pretest' ? ! $firstOptionIsCorrect : false,
                        ],
                    ],
                ],
            ],
        ];
    }
}
