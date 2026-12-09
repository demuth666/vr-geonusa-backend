<?php

namespace Tests\Feature;

use App\Domain\Heritage\Models\HeritageObject;
use App\Domain\Heritage\Models\PanoramaNode;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Learning\Actions\ManageLearningExperienceRevision;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningSession;
use App\Domain\Learning\Models\Quiz;
use App\Domain\MachineLearning\Enums\MlInferenceFailureReason;
use App\Domain\MachineLearning\Enums\MlInferenceStatus;
use App\Domain\MachineLearning\Models\MlInferenceRun;
use App\Domain\MachineLearning\Models\MlModel;
use App\Domain\MachineLearning\Models\MlModelVersion;
use App\Domain\Research\Models\ResearchParticipant;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\School\Models\School;
use App\Filament\Widgets\LearningSessionsOverviewTableWidget;
use App\Filament\Widgets\OperationalReadinessStatsWidget;
use App\Filament\Widgets\RecentMlInferenceRunsTableWidget;
use Database\Seeders\BorobudurSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BorobudurSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[DataProvider('internalRoles')]
    public function test_internal_roles_see_dashboard_widgets(UserRole $role): void
    {
        $user = $this->createUser($role);

        $this->actingAs($user);

        $this->assertTrue(OperationalReadinessStatsWidget::canView());
        $this->assertTrue(LearningSessionsOverviewTableWidget::canView());
        $this->assertTrue(RecentMlInferenceRunsTableWidget::canView());

        $this->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(OperationalReadinessStatsWidget::class)
            ->assertSeeLivewire(LearningSessionsOverviewTableWidget::class)
            ->assertSeeLivewire(RecentMlInferenceRunsTableWidget::class);
    }

    public function test_students_cannot_access_dashboard_or_widgets(): void
    {
        $student = $this->createUser(UserRole::Student);
        $this->actingAs($student);

        $this->assertFalse(OperationalReadinessStatsWidget::canView());
        $this->assertFalse(LearningSessionsOverviewTableWidget::canView());
        $this->assertFalse(RecentMlInferenceRunsTableWidget::canView());

        $this->get('/admin')->assertForbidden();
    }

    /** @return array<string, array{UserRole}> */
    public static function internalRoles(): array
    {
        return [
            'super admin' => [UserRole::SuperAdmin],
            'researcher' => [UserRole::Researcher],
            'teacher' => [UserRole::Teacher],
        ];
    }

    public function test_operational_readiness_stats_widget_reports_system_state(): void
    {
        $study = ResearchStudy::create(['name' => 'Studi Dashboard Borobudur']);
        $node = PanoramaNode::query()->firstOrFail();
        $object = HeritageObject::query()->sole();
        $quiz = Quiz::query()->sole();

        $revisionManager = app(ManageLearningExperienceRevision::class);
        $publishedRevision = $revisionManager->createAndPublish($study->id, [$node->id], [$object->id], [$quiz->id]);
        $revisionManager->createDraft($study->id, [$node->id], [$object->id], [$quiz->id]);

        $participantA = $this->createParticipant($study, 'a');
        $participantB = $this->createParticipant($study, 'b');

        $activeSession = LearningSession::create([
            'research_participant_id' => $participantA->id,
            'learning_experience_revision_id' => $publishedRevision->id,
            'write_token_hash' => hash('sha256', 'token-a'),
        ]);
        $activeSession->transitionTo(LearningSessionPhase::Exploration);

        $completedSession = LearningSession::create([
            'research_participant_id' => $participantB->id,
            'learning_experience_revision_id' => $publishedRevision->id,
            'write_token_hash' => hash('sha256', 'token-b'),
        ]);
        $completedSession->transitionTo(LearningSessionPhase::Exploration);
        $completedSession->transitionTo(LearningSessionPhase::Activities);
        $completedSession->transitionTo(LearningSessionPhase::Posttest);
        $completedSession->transitionTo(LearningSessionPhase::SelfEfficacy);
        $completedSession->transitionTo(LearningSessionPhase::Completed);

        $model = MlModel::create(['key' => 'geometry-detector', 'name' => 'Geometry Detector']);
        $version = MlModelVersion::create(['ml_model_id' => $model->id, 'version' => 'v1']);

        MlInferenceRun::create([
            'learning_session_id' => $activeSession->id,
            'panorama_node_id' => $node->id,
            'ml_model_version_id' => $version->id,
            'camera_yaw' => 10.0,
            'camera_pitch' => 5.0,
            'camera_fov' => 75.0,
            'inference_ms' => 40,
            'total_latency_ms' => 100,
            'status' => MlInferenceStatus::Succeeded,
        ]);

        MlInferenceRun::create([
            'learning_session_id' => $activeSession->id,
            'panorama_node_id' => $node->id,
            'ml_model_version_id' => null,
            'camera_yaw' => 20.0,
            'camera_pitch' => 0.0,
            'camera_fov' => 75.0,
            'inference_ms' => null,
            'total_latency_ms' => 200,
            'status' => MlInferenceStatus::Failed,
            'failure_reason' => MlInferenceFailureReason::Timeout,
        ]);

        $this->actingAs($this->createUser(UserRole::Researcher));

        Livewire::test(OperationalReadinessStatsWidget::class)
            ->assertOk()
            ->assertSee('Versi 1')
            ->assertSee('Aktif • 1 draf')
            ->assertSee('1 aktif')
            ->assertSee('1 selesai • 2 partisipan riset')
            ->assertSee('50% sukses')
            ->assertSee('1/2 berhasil • rata-rata 150 ms');
    }

    public function test_learning_sessions_table_widget_displays_respondent_code_without_student_pii(): void
    {
        $study = ResearchStudy::create(['name' => 'Studi Privasi']);
        $node = PanoramaNode::query()->firstOrFail();
        $object = HeritageObject::query()->sole();
        $quiz = Quiz::query()->sole();

        $revision = app(ManageLearningExperienceRevision::class)
            ->createAndPublish($study->id, [$node->id], [$object->id], [$quiz->id]);

        $participant = $this->createParticipant($study, 'priv');

        $session = LearningSession::create([
            'research_participant_id' => $participant->id,
            'learning_experience_revision_id' => $revision->id,
            'write_token_hash' => hash('sha256', 'token-priv'),
        ]);
        $session->forceFill(['current_panorama_node_id' => $node->id])->save();
        $session->transitionTo(LearningSessionPhase::Exploration);

        $this->actingAs($this->createUser(UserRole::Teacher));

        Livewire::test(LearningSessionsOverviewTableWidget::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$session])
            ->assertSee($participant->respondent_code)
            ->assertSee('Eksplorasi')
            ->assertSee($node->name)
            ->assertSee('v1')
            ->assertDontSee('Student priv')
            ->assertDontSee('NIS-priv');
    }

    public function test_recent_ml_inference_runs_table_widget_displays_runs(): void
    {
        $node = PanoramaNode::query()->firstOrFail();
        $model = MlModel::create(['key' => 'geometry-detector', 'name' => 'Geometry Detector']);
        $version = MlModelVersion::create(['ml_model_id' => $model->id, 'version' => 'yolov8n-v1']);

        $study = ResearchStudy::create(['name' => 'Studi ML']);
        $participant = $this->createParticipant($study, 'ml');
        $session = LearningSession::create([
            'research_participant_id' => $participant->id,
            'write_token_hash' => hash('sha256', 'token-ml'),
        ]);

        $succeededRun = MlInferenceRun::create([
            'learning_session_id' => $session->id,
            'panorama_node_id' => $node->id,
            'ml_model_version_id' => $version->id,
            'camera_yaw' => 15.0,
            'camera_pitch' => 0.0,
            'camera_fov' => 70.0,
            'inference_ms' => 35,
            'total_latency_ms' => 95,
            'status' => MlInferenceStatus::Succeeded,
        ]);

        $failedRun = MlInferenceRun::create([
            'learning_session_id' => $session->id,
            'panorama_node_id' => $node->id,
            'ml_model_version_id' => null,
            'camera_yaw' => 30.0,
            'camera_pitch' => 5.0,
            'camera_fov' => 70.0,
            'inference_ms' => null,
            'total_latency_ms' => 5020,
            'status' => MlInferenceStatus::Failed,
            'failure_reason' => MlInferenceFailureReason::Timeout,
        ]);

        $this->actingAs($this->createUser(UserRole::SuperAdmin));

        Livewire::test(RecentMlInferenceRunsTableWidget::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$succeededRun, $failedRun])
            ->assertSee('Geometry Detector')
            ->assertSee('yolov8n-v1')
            ->assertSee('Berhasil')
            ->assertSee('Gagal')
            ->assertSee('Timeout')
            ->assertSee('95 ms')
            ->assertSee('5020 ms');
    }

    private function createParticipant(ResearchStudy $study, string $suffix): ResearchParticipant
    {
        $school = School::firstOrCreate(['name' => 'SMP GeoNusa']);
        $user = User::create([
            'email' => "student-{$suffix}-".uniqid().'@example.test',
            'password' => 'password',
        ]);
        $profile = StudentProfile::create([
            'user_id' => $user->id,
            'school_id' => $school->id,
            'name' => "Student {$suffix}",
            'student_number' => "NIS-{$suffix}",
        ]);

        return ResearchParticipant::firstOrCreate([
            'research_study_id' => $study->id,
            'student_profile_id' => $profile->id,
        ]);
    }
}
