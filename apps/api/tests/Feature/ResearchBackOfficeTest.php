<?php

namespace Tests\Feature;

use App\Domain\Heritage\Models\HeritageObject;
use App\Domain\Heritage\Models\PanoramaNode;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Learning\Actions\ManageLearningExperienceRevision;
use App\Domain\Learning\Models\Quiz;
use App\Domain\Research\Models\ResearchParticipant;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\School\Models\School;
use App\Filament\Resources\ResearchParticipants\Pages\ManageResearchParticipants;
use App\Filament\Resources\ResearchParticipants\ResearchParticipantResource;
use App\Filament\Resources\Students\Pages\ManageStudents;
use Database\Seeders\BorobudurSeeder;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class ResearchBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserSeeder::class);
        $this->seed(BorobudurSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_research_study_admin_page_is_removed(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin))
            ->get('/admin/research-studies')
            ->assertNotFound();
    }

    public function test_internal_roles_can_view_research_participants(): void
    {
        foreach ([UserRole::SuperAdmin, UserRole::Researcher, UserRole::Teacher] as $role) {
            $user = $this->createUser($role);

            $this->assertTrue(Gate::forUser($user)->allows('viewAny', ResearchParticipant::class));
        }

        $this->actingAs($this->createUser(UserRole::Teacher))
            ->get(ResearchParticipantResource::getUrl('index'))
            ->assertOk();
    }

    public function test_students_cannot_access_research_participants(): void
    {
        $student = StudentProfile::query()->firstOrFail()->user;

        $this->assertFalse(Gate::forUser($student)->allows('viewAny', ResearchParticipant::class));
        $this->actingAs($student)
            ->get(ResearchParticipantResource::getUrl('index'))
            ->assertForbidden();
    }

    public function test_research_participants_resource_is_read_only_for_all_roles(): void
    {
        $participant = ResearchParticipant::query()->sole();

        foreach ([UserRole::SuperAdmin, UserRole::Researcher, UserRole::Teacher] as $role) {
            $user = $this->createUser($role);

            $this->assertFalse(Gate::forUser($user)->allows('create', ResearchParticipant::class));
            $this->assertFalse(Gate::forUser($user)->allows('update', $participant));
            $this->assertFalse(Gate::forUser($user)->allows('delete', $participant));
            $this->assertFalse(Gate::forUser($user)->allows('deleteAny', ResearchParticipant::class));
        }

        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        Livewire::test(ManageResearchParticipants::class)
            ->assertCanSeeTableRecords([$participant])
            ->assertSee($participant->respondent_code)
            ->assertActionDoesNotExist('create')
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');
    }

    public function test_registered_student_is_automatically_enrolled_and_can_start_a_student_api_session(): void
    {
        $school = School::query()->firstOrFail();
        $study = ResearchStudy::default();

        app(ManageLearningExperienceRevision::class)->createAndPublish(
            $study->id,
            [PanoramaNode::query()->firstOrFail()->id],
            [HeritageObject::query()->sole()->id],
            [Quiz::query()->sole()->id],
        );

        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        $this->callFilamentAction(
            Livewire::test(ManageStudents::class),
            'create',
            fn (array $state): array => [
                ...$state,
                'email' => 'auto-participant@example.test',
                'password' => 'student-secret',
                'studentProfile' => [
                    ...$state['studentProfile'],
                    'school_id' => $school->id,
                    'name' => 'Siswa Otomatis',
                    'student_number' => 'AUTO-001',
                ],
            ],
        )->assertHasNoActionErrors();

        $student = User::query()->where('email', 'auto-participant@example.test')->sole();
        $profile = $student->studentProfile()->sole();
        $participant = ResearchParticipant::query()
            ->where('student_profile_id', $profile->id)
            ->sole();

        $this->assertSame(ResearchStudy::DEFAULT_NAME, $study->name);
        $this->assertSame($study->id, $participant->research_study_id);
        $this->assertMatchesRegularExpression('/^RSP-[A-Z0-9]{6}$/', $participant->respondent_code);
        $this->assertArrayNotHasKey('name', $participant->getAttributes());
        $this->assertArrayNotHasKey('student_number', $participant->getAttributes());

        Livewire::test(ManageResearchParticipants::class)
            ->assertCanSeeTableRecords([$participant]);

        Sanctum::actingAs($student);

        $this->postJson('/api/v1/learning-sessions', [
            'respondent_code' => $participant->respondent_code,
        ])
            ->assertCreated()
            ->assertJsonPath('data.respondent_code', $participant->respondent_code);
    }
}
