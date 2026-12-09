<?php

namespace Tests\Feature;

use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningSession;
use App\Domain\Research\Models\AssessmentAnswer;
use App\Domain\Research\Models\AssessmentAttempt;
use Database\Seeders\AssessmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AssessmentSeeder::class);
    }

    public function test_assessment_endpoints_require_authentication(): void
    {
        $this->postJson('/api/v1/learning-sessions/1/assessment-attempts')->assertUnauthorized();
        $this->getJson('/api/v1/assessment-attempts/1')->assertUnauthorized();
        $this->putJson('/api/v1/assessment-attempts/1/answers/1')->assertUnauthorized();
        $this->postJson('/api/v1/assessment-attempts/1/submit')->assertUnauthorized();
    }

    public function test_student_starts_and_reads_owned_pretest_without_answer_leaks(): void
    {
        [$user, $session, $writeToken] = $this->createLearningSession('assessment', 'a');
        Sanctum::actingAs($user);

        $this->postJson(
            "/api/v1/learning-sessions/{$session->id}/assessment-attempts",
            [],
            ['X-Session-Write-Token' => 'invalid'],
        )->assertForbidden();

        $created = $this->startAttempt($session, $writeToken)
            ->assertCreated()
            ->assertJsonPath('data.type', 'pretest')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.items.0.selected_option_id', null)
            ->assertJsonCount(10, 'data.items');

        $this->assertStringEndsWith('/images/assessments/spatial/q01-photo.jpg', (string) $created->json('data.items.0.photo_url'));
        $this->assertStringEndsWith('/images/assessments/spatial/q01-diagram.png', (string) $created->json('data.items.0.diagram_url'));
        $this->assertStringEndsWith('/images/assessments/spatial/q01-opt-a.png', (string) $created->json('data.items.0.options.0.image_url'));

        $this->assertStringNotContainsString('is_correct', $created->getContent());
        $this->assertStringNotContainsString('score', $created->getContent());

        $attemptId = $created->json('data.id');

        // A refreshed client must resume the draft instead of receiving a 409.
        $this->startAttempt($session, $writeToken)
            ->assertOk()
            ->assertJsonPath('data.id', $attemptId)
            ->assertJsonPath('data.status', 'draft');

        $this->getJson("/api/v1/assessment-attempts/{$attemptId}")
            ->assertOk()
            ->assertJsonPath('data.id', $attemptId);

        [$otherUser] = $this->createLearningSession('assessment', 'b');
        Sanctum::actingAs($otherUser);

        $this->getJson("/api/v1/assessment-attempts/{$attemptId}")->assertNotFound();
        $this->postJson(
            "/api/v1/learning-sessions/{$session->id}/assessment-attempts",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )->assertNotFound();
    }

    public function test_pretest_is_scored_by_server_then_locked_and_advances_session(): void
    {
        [$user, $session, $writeToken] = $this->createLearningSession('assessment', 'a');
        Sanctum::actingAs($user);

        $attemptId = $this->startAttempt($session, $writeToken)->json('data.id');
        $items = AssessmentAttempt::query()
            ->with('instrument.items.options')
            ->findOrFail($attemptId)
            ->instrument
            ->items;
        $expectedCorrect = [];

        foreach ($items as $index => $item) {
            $shouldBeCorrect = $index < 5;
            $option = $item->options->firstWhere('is_correct', $shouldBeCorrect);
            $expectedCorrect[] = $shouldBeCorrect;

            $response = $this->putJson(
                "/api/v1/assessment-attempts/{$attemptId}/answers/{$item->id}",
                ['selected_option_id' => $option->id],
                ['X-Session-Write-Token' => $writeToken],
            )->assertOk();

            if ($index === 0) {
                $response->assertJsonPath('data.items.0.selected_option_id', $option->id);
            }
        }

        $firstCorrectOption = $items[0]->options->firstWhere('is_correct', true);

        $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            ['score' => 100],
            ['X-Session-Write-Token' => $writeToken],
        )
            ->assertUnprocessable()
            ->assertJsonPath('error.details.fields.score.0', 'The score field is prohibited.');

        $submitted = $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.type', 'pretest');

        $this->assertStringNotContainsString('is_correct', $submitted->getContent());
        $this->assertStringNotContainsString('score', $submitted->getContent());
        $this->assertSame(50, AssessmentAttempt::query()->findOrFail($attemptId)->score);
        $this->assertSame(
            $expectedCorrect,
            AssessmentAnswer::query()->orderBy('assessment_item_id')->pluck('is_correct')->all(),
        );
        $this->assertSame(LearningSessionPhase::Exploration, $session->fresh()->phase);

        $this->putJson(
            "/api/v1/assessment-attempts/{$attemptId}/answers/{$items[0]->id}",
            ['selected_option_id' => $firstCorrectOption->id],
            ['X-Session-Write-Token' => $writeToken],
        )->assertConflict();

        $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )->assertConflict();
    }

    public function test_attempt_rejects_invalid_options_missing_answers_and_wrong_phase(): void
    {
        [$user, $session, $writeToken] = $this->createLearningSession('assessment', 'a');
        Sanctum::actingAs($user);

        $attemptId = $this->startAttempt($session, $writeToken)->json('data.id');
        $items = AssessmentAttempt::query()
            ->with('instrument.items.options')
            ->findOrFail($attemptId)
            ->instrument
            ->items;

        $this->putJson(
            "/api/v1/assessment-attempts/{$attemptId}/answers/{$items[0]->id}",
            ['selected_option_id' => $items[0]->options->first()->id],
            ['X-Session-Write-Token' => 'invalid'],
        )->assertForbidden();

        $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => 'invalid'],
        )->assertForbidden();

        $this->putJson(
            "/api/v1/assessment-attempts/{$attemptId}/answers/{$items[0]->id}",
            ['selected_option_id' => $items[1]->options->first()->id],
            ['X-Session-Write-Token' => $writeToken],
        )
            ->assertUnprocessable()
            ->assertJsonPath(
                'error.details.fields.selected_option_id.0',
                'The selected option does not belong to this item.',
            );

        $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )->assertConflict();

        $this->assertSame(LearningSessionPhase::Pretest, $session->fresh()->phase);
        $this->assertSame('draft', AssessmentAttempt::query()->findOrFail($attemptId)->status);

        [$otherUser, $otherSession, $otherToken] = $this->createLearningSession('assessment', 'b');
        $otherSession->transitionTo(LearningSessionPhase::Exploration);
        Sanctum::actingAs($otherUser);

        $this->startAttempt($otherSession, $otherToken)->assertConflict();
    }

    public function test_development_assessment_seeder_is_idempotent(): void
    {
        $this->seed(AssessmentSeeder::class);
        $this->seed(AssessmentSeeder::class);

        $this->assertDatabaseCount('assessment_instruments', 3);
        $this->assertDatabaseCount('assessment_items', 22);
        $this->assertDatabaseCount('assessment_options', 86);
    }

    public function test_spatial_pretest_and_posttest_have_ten_disjoint_items_with_valid_media_assets(): void
    {
        $this->artisan('assessments:sync-spatial')->assertSuccessful();

        $pretest = \App\Domain\Research\Models\AssessmentInstrument::query()
            ->where('type', 'pretest')
            ->with('items.options')
            ->sole();
        $posttest = \App\Domain\Research\Models\AssessmentInstrument::query()
            ->where('type', 'posttest')
            ->with('items.options')
            ->sole();

        $this->assertCount(10, $pretest->items);
        $this->assertCount(10, $posttest->items);

        $pretestPrompts = $pretest->items->pluck('prompt')->all();
        $posttestPrompts = $posttest->items->pluck('prompt')->all();
        $this->assertSame([], array_values(array_intersect($pretestPrompts, $posttestPrompts)));

        foreach ([$pretest, $posttest] as $instrument) {
            foreach ($instrument->items as $item) {
                $this->assertCount(4, $item->options);
                $this->assertSame(1, $item->options->where('is_correct', true)->count());
                $this->assertNotNull($item->photo_url);
                $this->assertNotNull($item->diagram_url);
                $this->assertFileExists(public_path($item->photo_url));
                $this->assertFileExists(public_path($item->diagram_url));

                foreach ($item->options as $option) {
                    if ($option->image_url !== null) {
                        $this->assertFileExists(public_path($option->image_url));
                    }
                }
            }
        }
    }

    public function test_posttest_is_phase_gated_scored_locked_and_advances_to_self_efficacy(): void
    {
        [$user, $session, $writeToken] = $this->createLearningSession('posttest', 'a');
        $session->transitionTo(LearningSessionPhase::Exploration);
        Sanctum::actingAs($user);

        $this->startAttempt($session, $writeToken)->assertConflict();

        $session->transitionTo(LearningSessionPhase::Activities);
        $this->startAttempt($session, $writeToken)->assertConflict();

        $session->transitionTo(LearningSessionPhase::Posttest);

        $this->startAttempt($session, 'invalid')->assertForbidden();

        [$otherUser] = $this->createLearningSession('posttest', 'b');
        Sanctum::actingAs($otherUser);
        $this->startAttempt($session, $writeToken)->assertNotFound();

        Sanctum::actingAs($user);
        $created = $this->startAttempt($session, $writeToken)
            ->assertCreated()
            ->assertJsonPath('data.type', 'posttest')
            ->assertJsonPath('data.status', 'draft');
        $this->assertStringNotContainsString('is_correct', $created->getContent());
        $this->assertStringNotContainsString('score', $created->getContent());

        $attemptId = $created->json('data.id');
        $items = AssessmentAttempt::query()
            ->with('instrument.items.options')
            ->findOrFail($attemptId)
            ->instrument
            ->items;

        foreach ($items as $index => $item) {
            $option = $item->options->firstWhere('is_correct', $index < 5);

            $this->putJson(
                "/api/v1/assessment-attempts/{$attemptId}/answers/{$item->id}",
                ['selected_option_id' => $option->id],
                ['X-Session-Write-Token' => $writeToken],
            )->assertOk();
        }

        $submitted = $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )
            ->assertOk()
            ->assertJsonPath('data.type', 'posttest')
            ->assertJsonPath('data.status', 'submitted');

        $this->assertStringNotContainsString('is_correct', $submitted->getContent());
        $this->assertStringNotContainsString('score', $submitted->getContent());
        $this->assertSame(50, AssessmentAttempt::query()->findOrFail($attemptId)->score);
        $this->assertSame(LearningSessionPhase::SelfEfficacy, $session->fresh()->phase);

        $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )->assertConflict();
        $this->assertSame(LearningSessionPhase::SelfEfficacy, $session->fresh()->phase);
    }

    public function test_self_efficacy_is_owner_token_and_phase_gated_then_locks_without_a_score_and_completes(): void
    {
        [$user, $session, $writeToken] = $this->createLearningSession('self-efficacy', 'a');
        $session->transitionTo(LearningSessionPhase::Exploration);
        $session->transitionTo(LearningSessionPhase::Activities);
        $session->transitionTo(LearningSessionPhase::Posttest);
        Sanctum::actingAs($user);

        $posttestAttemptId = $this->startAttempt($session, $writeToken)
            ->assertCreated()
            ->assertJsonPath('data.type', 'posttest')
            ->json('data.id');
        $posttestItems = AssessmentAttempt::query()
            ->with('instrument.items.options')
            ->findOrFail($posttestAttemptId)
            ->instrument
            ->items;

        foreach ($posttestItems as $item) {
            $this->putJson(
                "/api/v1/assessment-attempts/{$posttestAttemptId}/answers/{$item->id}",
                ['selected_option_id' => $item->options->first()->id],
                ['X-Session-Write-Token' => $writeToken],
            )->assertOk();
        }

        $this->postJson(
            "/api/v1/assessment-attempts/{$posttestAttemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )->assertOk();
        $this->assertSame(LearningSessionPhase::SelfEfficacy, $session->fresh()->phase);

        $this->startAttempt($session, 'invalid')->assertForbidden();

        [$otherUser] = $this->createLearningSession('self-efficacy', 'b');
        Sanctum::actingAs($otherUser);
        $this->startAttempt($session, $writeToken)->assertNotFound();

        Sanctum::actingAs($user);
        $attemptId = $this->startAttempt($session, $writeToken)
            ->assertCreated()
            ->assertJsonPath('data.type', 'self_efficacy')
            ->json('data.id');
        $items = AssessmentAttempt::query()
            ->with('instrument.items.options')
            ->findOrFail($attemptId)
            ->instrument
            ->items;
        $this->assertFalse($items->flatMap->options->contains('is_correct', true));

        foreach ($items as $item) {
            $this->putJson(
                "/api/v1/assessment-attempts/{$attemptId}/answers/{$item->id}",
                ['selected_option_id' => $item->options->first()->id],
                ['X-Session-Write-Token' => $writeToken],
            )->assertOk();
        }

        $submitted = $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.type', 'self_efficacy');

        $this->assertStringNotContainsString('is_correct', $submitted->getContent());
        $this->assertStringNotContainsString('score', $submitted->getContent());
        $this->assertNull(AssessmentAttempt::query()->findOrFail($attemptId)->score);
        $this->assertSame([null, null], AssessmentAnswer::query()
            ->where('assessment_attempt_id', $attemptId)
            ->orderBy('assessment_item_id')
            ->pluck('is_correct')
            ->all());
        $this->assertSame(LearningSessionPhase::Completed, $session->fresh()->phase);

        $this->postJson(
            "/api/v1/assessment-attempts/{$attemptId}/submit",
            [],
            ['X-Session-Write-Token' => $writeToken],
        )->assertConflict();
        $this->assertSame(LearningSessionPhase::Completed, $session->fresh()->phase);
    }

    private function startAttempt(LearningSession $session, string $writeToken)
    {
        return $this->postJson(
            "/api/v1/learning-sessions/{$session->id}/assessment-attempts",
            [],
            ['X-Session-Write-Token' => $writeToken],
        );
    }
}
