<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\User;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningActivitySubmission;
use App\Domain\Learning\Models\LearningSession;
use Database\Seeders\BorobudurSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LearningActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BorobudurSeeder::class);
    }

    public function test_activity_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/learning-sessions/1/activities')->assertUnauthorized();
        $this->putJson('/api/v1/learning-sessions/1/activities/1')->assertUnauthorized();
        $this->postJson('/api/v1/learning-sessions/1/activities/complete')->assertUnauthorized();
    }

    public function test_saving_and_completing_activities_enforce_ownership_token_phase_and_validation(): void
    {
        [$explorationUser, $explorationSession, $explorationToken] = $this->createLearningSession('act-exp', 'a', exploration: true);
        Sanctum::actingAs($explorationUser);

        $this->saveActivity($explorationSession, 1, $explorationToken)->assertConflict();
        $this->completeActivities($explorationSession, $explorationToken)->assertConflict();

        [$user, $session, $writeToken] = $this->activitiesSession('guards');
        Sanctum::actingAs($user);

        // Invalid activity numbers are rejected.
        $this->saveActivity($session, 0, $writeToken)->assertNotFound();
        $this->saveActivity($session, 4, $writeToken)->assertNotFound();

        // Invalid write token is rejected on mutations, but reads only check ownership.
        $this->saveActivity($session, 1, 'invalid-token')->assertForbidden();
        $this->completeActivities($session, 'invalid-token')->assertForbidden();
        $this->getJson("/api/v1/learning-sessions/{$session->id}/activities")
            ->assertOk()
            ->assertJsonPath('data.activities', [])
            ->assertJsonPath('data.completed_activity_numbers', [])
            ->assertJsonPath('data.required_activity_numbers', [1, 2, 3])
            ->assertJsonPath('data.all_completed', false);

        // Validation guards: cannot pass phase, completed cannot exceed total.
        $this->putJson(
            "/api/v1/learning-sessions/{$session->id}/activities/1",
            [
                'phase' => 'posttest',
                'completed_indicators' => 4,
                'total_indicators' => 8,
            ],
            ['X-Session-Write-Token' => $writeToken],
        )->assertUnprocessable();

        $this->putJson(
            "/api/v1/learning-sessions/{$session->id}/activities/1",
            [
                'completed_indicators' => 9,
                'total_indicators' => 8,
            ],
            ['X-Session-Write-Token' => $writeToken],
        )->assertUnprocessable();

        $this->postJson(
            "/api/v1/learning-sessions/{$session->id}/activities/complete",
            ['phase' => 'posttest'],
            ['X-Session-Write-Token' => $writeToken],
        )->assertUnprocessable();

        // Another student cannot read, save, or complete this session's activities.
        [$otherUser] = $this->activitiesSession('other');
        Sanctum::actingAs($otherUser);

        $this->getJson("/api/v1/learning-sessions/{$session->id}/activities")->assertNotFound();
        $this->saveActivity($session, 1, $writeToken)->assertNotFound();
        $this->completeActivities($session, $writeToken)->assertNotFound();
    }

    public function test_student_must_submit_activities_1_2_and_3_before_advancing_to_posttest(): void
    {
        [$user, $session, $writeToken] = $this->activitiesSession('flow');
        Sanctum::actingAs($user);

        // Cannot complete with 0 submissions.
        $this->completeActivities($session, $writeToken)->assertConflict();

        // Submit Activity 1.
        $this->saveActivity($session, 1, $writeToken, [
            'completed_indicators' => 5,
            'total_indicators' => 8,
            'reflection' => 'Rotasi hanya mengubah sudut pandang, bukan jumlah sisi.',
            'payload' => ['hasil' => ['kubus' => ['parts' => true]]],
        ])
            ->assertOk()
            ->assertJsonPath('data.activity_number', 1)
            ->assertJsonPath('data.completed_indicators', 5)
            ->assertJsonPath('data.total_indicators', 8)
            ->assertJsonPath('data.reflection', 'Rotasi hanya mengubah sudut pandang, bukan jumlah sisi.');

        // Still blocked with only Activity 1.
        $this->completeActivities($session, $writeToken)->assertConflict();

        // Submit Activity 2 (even with 0 indicators solved, submission itself counts).
        $this->saveActivity($session, 2, $writeToken, [
            'completed_indicators' => 0,
            'total_indicators' => 12,
            'reflection' => null,
            'payload' => ['selesai' => []],
        ])->assertOk();

        // Still blocked without Activity 3.
        $this->completeActivities($session, $writeToken)->assertConflict();

        // Re-submit Activity 1 (student goes back and updates score & reflection).
        $this->saveActivity($session, 1, $writeToken, [
            'completed_indicators' => 8,
            'total_indicators' => 8,
            'reflection' => 'Jumlah sisi kubus tetap 6 dari sudut mana pun.',
            'payload' => ['hasil' => ['kubus' => ['parts' => true, 'application' => true]]],
        ])
            ->assertOk()
            ->assertJsonPath('data.completed_indicators', 8)
            ->assertJsonPath('data.reflection', 'Jumlah sisi kubus tetap 6 dari sudut mana pun.');

        $this->assertDatabaseCount('learning_activity_submissions', 2);

        // Submit Activity 3.
        $this->saveActivity($session, 3, $writeToken, [
            'completed_indicators' => 10,
            'total_indicators' => 10,
            'reflection' => 'Bidang yang saling menempel tidak terlihat dari luar.',
            'payload' => ['hasil' => ['borobudur' => ['volume' => true]]],
        ])->assertOk();

        $this->getJson("/api/v1/learning-sessions/{$session->id}/activities")
            ->assertOk()
            ->assertJsonPath('data.completed_activity_numbers', [1, 2, 3])
            ->assertJsonPath('data.all_completed', true)
            ->assertJsonCount(3, 'data.activities');

        // Completing activities now advances session to posttest.
        $this->completeActivities($session, $writeToken)
            ->assertOk()
            ->assertJsonPath('data.phase', 'posttest');

        $this->assertSame(LearningSessionPhase::Posttest, $session->fresh()->phase);

        // Further activity mutations or completion after leaving activities phase are rejected.
        $this->saveActivity($session, 1, $writeToken)->assertConflict();
        $this->completeActivities($session, $writeToken)->assertConflict();

        // Completed session result summarizes the 3 completed spatial activities.
        $session->refresh();
        $session->transitionTo(LearningSessionPhase::SelfEfficacy);
        $session->transitionTo(LearningSessionPhase::Completed);

        $this->getJson("/api/v1/learning-sessions/{$session->id}/result")
            ->assertOk()
            ->assertJsonPath('data.activity_summary.spatial_activities_completed', 3);

        $this->assertSame(3, LearningActivitySubmission::query()->where('learning_session_id', $session->id)->count());
    }

    /** @return array{User, LearningSession, string} */
    private function activitiesSession(string $suffix): array
    {
        [$user, $session, $writeToken] = $this->createLearningSession('activities', $suffix, exploration: true);
        $session->transitionTo(LearningSessionPhase::Activities);

        return [$user, $session, $writeToken];
    }

    /** @param array<string, mixed>|null $payload */
    private function saveActivity(
        LearningSession $session,
        int $activityNumber,
        string $writeToken,
        ?array $payload = null,
    ): TestResponse {
        return $this->putJson(
            "/api/v1/learning-sessions/{$session->id}/activities/{$activityNumber}",
            $payload ?? [
                'completed_indicators' => 4,
                'total_indicators' => 8,
                'reflection' => 'Catatan pengamatan',
                'payload' => ['attempts' => 2],
            ],
            ['X-Session-Write-Token' => $writeToken],
        );
    }

    private function completeActivities(LearningSession $session, string $writeToken): TestResponse
    {
        return $this->postJson(
            "/api/v1/learning-sessions/{$session->id}/activities/complete",
            [],
            ['X-Session-Write-Token' => $writeToken],
        );
    }
}
