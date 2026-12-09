<?php

namespace App\Domain\Identity\Models;

use App\Domain\Research\Models\ResearchParticipant;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\School\Models\Classroom;
use App\Domain\School\Models\School;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentProfile extends Model
{
    protected $fillable = [
        'user_id',
        'school_id',
        'name',
        'student_number',
    ];

    protected static function booted(): void
    {
        static::created(function (self $profile): void {
            ResearchParticipant::firstOrCreate([
                'research_study_id' => ResearchStudy::default()->id,
                'student_profile_id' => $profile->id,
            ]);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'classroom_members')->withTimestamps();
    }

    public function researchParticipants(): HasMany
    {
        return $this->hasMany(ResearchParticipant::class);
    }
}
