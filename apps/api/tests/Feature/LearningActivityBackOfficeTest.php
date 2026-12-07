<?php

namespace Tests\Feature;

use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\User;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningActivitySubmission;
use App\Filament\Resources\LearningActivitySubmissions\LearningActivitySubmissionResource;
use App\Filament\Resources\LearningActivitySubmissions\Pages\ManageLearningActivitySubmissions;
use Database\Seeders\BorobudurSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class LearningActivityBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BorobudurSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_internal_roles_can_view_activity_submissions_readonly_and_students_cannot(): void
    {
        [$student, $session] = $this->createLearningSession('bo-act', 'a', exploration: true);
        $session->transitionTo(LearningSessionPhase::Activities);

        $submission = LearningActivitySubmission::create([
            'learning_session_id' => $session->id,
            'activity_number' => 1,
            'completed_indicators' => 7,
            'total_indicators' => 8,
            'reflection' => 'Kubus selalu memiliki 6 sisi persegi.',
            'payload' => ['hasil' => ['kubus' => ['parts' => true]]],
            'submitted_at' => now(),
        ]);

        foreach ([UserRole::SuperAdmin, UserRole::Researcher, UserRole::Teacher] as $role) {
            $user = $this->createRoleUser($role);

            $this->assertTrue(Gate::forUser($user)->allows('viewAny', LearningActivitySubmission::class));
            $this->assertTrue(Gate::forUser($user)->allows('view', $submission));
            $this->assertFalse(Gate::forUser($user)->allows('create', LearningActivitySubmission::class));
            $this->assertFalse(Gate::forUser($user)->allows('update', $submission));
            $this->assertFalse(Gate::forUser($user)->allows('delete', $submission));
        }

        $this->assertFalse(Gate::forUser($student)->allows('viewAny', LearningActivitySubmission::class));
        $this->assertFalse(Gate::forUser($student)->allows('view', $submission));

        $this->actingAs($student);
        $this->get(LearningActivitySubmissionResource::getUrl('index'))->assertForbidden();

        $researcher = $this->createRoleUser(UserRole::Researcher);
        $this->actingAs($researcher);
        $this->get(LearningActivitySubmissionResource::getUrl('index'))->assertOk();

        Livewire::test(ManageLearningActivitySubmissions::class)
            ->assertCanSeeTableRecords([$submission])
            ->assertSee($session->researchParticipant->respondent_code)
            ->assertSee('Aktivitas 1 — Eksplorasi Bangun')
            ->assertSee('7 / 8')
            ->assertSee('Kubus selalu memiliki 6 sisi persegi.')
            ->assertDontSee($student->studentProfile->name);
    }

    private function createRoleUser(UserRole $role): User
    {
        return User::create([
            'email' => $role->value.'-'.uniqid().'@example.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }
}
