<?php

namespace App\Domain\Learning\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningActivitySubmission;
use App\Domain\Learning\Models\LearningSession;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SaveLearningActivity
{
    /** @param array<string, mixed>|null $payload */
    public function handle(
        User $user,
        int $sessionId,
        int $activityNumber,
        int $completedIndicators,
        int $totalIndicators,
        ?string $reflection,
        ?array $payload,
        ?string $writeToken,
    ): LearningActivitySubmission {
        if (! in_array($activityNumber, LearningActivitySubmission::REQUIRED_ACTIVITY_NUMBERS, true)) {
            throw new NotFoundHttpException('Activity not found.');
        }

        return DB::transaction(function () use (
            $user,
            $sessionId,
            $activityNumber,
            $completedIndicators,
            $totalIndicators,
            $reflection,
            $payload,
            $writeToken,
        ) {
            $session = LearningSession::query()
                ->ownedBy($user)
                ->lockForUpdate()
                ->findOrFail($sessionId);

            if (! $session->hasValidWriteToken($writeToken)) {
                throw new AccessDeniedHttpException;
            }

            if ($session->phase !== LearningSessionPhase::Activities) {
                throw new ConflictHttpException('Activities can only be submitted during the activities phase.');
            }

            return LearningActivitySubmission::updateOrCreate(
                [
                    'learning_session_id' => $session->id,
                    'activity_number' => $activityNumber,
                ],
                [
                    'completed_indicators' => $completedIndicators,
                    'total_indicators' => $totalIndicators,
                    'reflection' => $reflection,
                    'payload' => $payload,
                    'submitted_at' => now(),
                ],
            );
        });
    }
}
