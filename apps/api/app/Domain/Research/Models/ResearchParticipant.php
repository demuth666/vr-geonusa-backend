<?php

namespace App\Domain\Research\Models;

use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Learning\Models\LearningSession;
use App\Domain\Research\Enums\AssessmentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class ResearchParticipant extends Model
{
    protected $fillable = [
        'research_study_id',
        'student_profile_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $participant): void {
            // ponytail: the unique index rejects simultaneous collisions; add insert retry for bulk enrollment.
            do {
                $participant->respondent_code = 'RSP-'.Str::upper(Str::random(6));
            } while (self::query()->where('respondent_code', $participant->respondent_code)->exists());
        });
    }

    public function researchStudy(): BelongsTo
    {
        return $this->belongsTo(ResearchStudy::class);
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function learningSessions(): HasMany
    {
        return $this->hasMany(LearningSession::class);
    }

    public function latestLearningSession(): HasOne
    {
        return $this->hasOne(LearningSession::class)->latestOfMany();
    }

    public function latestAttemptFor(AssessmentType $type): ?AssessmentAttempt
    {
        $attempts = $this->learningSessions
            ->flatMap(fn (LearningSession $session) => $session->assessmentAttempts)
            ->filter(fn (AssessmentAttempt $attempt): bool => $attempt->instrument?->type === $type);

        $submitted = $attempts
            ->where('status', 'submitted')
            ->sortByDesc(fn (AssessmentAttempt $attempt): array => [
                $attempt->submitted_at?->getTimestamp() ?? 0,
                $attempt->id,
            ])
            ->first();

        if ($submitted !== null) {
            return $submitted;
        }

        return $attempts
            ->sortByDesc(fn (AssessmentAttempt $attempt): array => [
                $attempt->updated_at?->getTimestamp() ?? 0,
                $attempt->id,
            ])
            ->first();
    }
}
