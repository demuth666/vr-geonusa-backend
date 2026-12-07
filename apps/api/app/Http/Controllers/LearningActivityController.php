<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Models\User;
use App\Domain\Learning\Actions\CompleteActivities;
use App\Domain\Learning\Actions\SaveLearningActivity;
use App\Domain\Learning\Models\LearningActivitySubmission;
use App\Domain\Learning\Models\LearningSession;
use App\Http\Requests\CompleteActivitiesRequest;
use App\Http\Requests\SaveLearningActivityRequest;
use App\Http\Resources\LearningActivitySubmissionResource;
use App\Http\Resources\LearningSessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningActivityController extends Controller
{
    public function index(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $session = LearningSession::query()
            ->ownedBy($user)
            ->with(['activitySubmissions' => fn ($query) => $query->orderBy('activity_number')])
            ->findOrFail($id);

        $completedNumbers = $session->activitySubmissions
            ->pluck('activity_number')
            ->map(fn ($number): int => (int) $number)
            ->values()
            ->all();

        $allCompleted = array_diff(
            LearningActivitySubmission::REQUIRED_ACTIVITY_NUMBERS,
            $completedNumbers,
        ) === [];

        return response()->json([
            'data' => [
                'activities' => LearningActivitySubmissionResource::collection($session->activitySubmissions)
                    ->resolve($request),
                'completed_activity_numbers' => $completedNumbers,
                'required_activity_numbers' => LearningActivitySubmission::REQUIRED_ACTIVITY_NUMBERS,
                'all_completed' => $allCompleted,
            ],
        ]);
    }

    public function upsert(
        SaveLearningActivityRequest $request,
        SaveLearningActivity $saveLearningActivity,
        int $id,
        int $activityNumber,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $submission = $saveLearningActivity->handle(
            user: $user,
            sessionId: $id,
            activityNumber: $activityNumber,
            completedIndicators: (int) $validated['completed_indicators'],
            totalIndicators: (int) $validated['total_indicators'],
            reflection: $validated['reflection'] ?? null,
            payload: $validated['payload'] ?? null,
            writeToken: $request->header('X-Session-Write-Token'),
        );

        return LearningActivitySubmissionResource::make($submission)
            ->response()
            ->setStatusCode(200);
    }

    public function complete(
        CompleteActivitiesRequest $request,
        CompleteActivities $completeActivities,
        int $id,
    ): LearningSessionResource {
        /** @var User $user */
        $user = $request->user();
        $session = $completeActivities->handle(
            $user,
            $id,
            $request->header('X-Session-Write-Token'),
        );

        return LearningSessionResource::make(
            $session->load(['researchParticipant', 'currentPanoramaNode']),
        );
    }
}
