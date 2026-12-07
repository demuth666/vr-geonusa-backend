<?php

namespace App\Domain\Learning\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningActivitySubmission;
use App\Domain\Learning\Models\LearningSession;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompleteActivities
{
    public function handle(User $user, int $sessionId, ?string $writeToken): LearningSession
    {
        return DB::transaction(function () use ($user, $sessionId, $writeToken) {
            $session = LearningSession::query()
                ->ownedBy($user)
                ->lockForUpdate()
                ->findOrFail($sessionId);

            if (! $session->hasValidWriteToken($writeToken)) {
                throw new AccessDeniedHttpException;
            }

            if ($session->phase !== LearningSessionPhase::Activities) {
                throw new ConflictHttpException('Activities can only be completed during the activities phase.');
            }

            $submittedNumbers = LearningActivitySubmission::query()
                ->where('learning_session_id', $session->id)
                ->pluck('activity_number')
                ->map(fn ($number): int => (int) $number)
                ->all();

            $missing = array_diff(LearningActivitySubmission::REQUIRED_ACTIVITY_NUMBERS, $submittedNumbers);

            if ($missing !== []) {
                throw new ConflictHttpException('Activities 1, 2, and 3 must all be submitted before continuing to posttest.');
            }

            $session->transitionTo(LearningSessionPhase::Posttest);

            return $session;
        });
    }
}
