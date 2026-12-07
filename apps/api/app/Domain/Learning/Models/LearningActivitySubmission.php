<?php

namespace App\Domain\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningActivitySubmission extends Model
{
    /** @var list<int> */
    public const REQUIRED_ACTIVITY_NUMBERS = [1, 2, 3];

    protected $fillable = [
        'learning_session_id',
        'activity_number',
        'completed_indicators',
        'total_indicators',
        'reflection',
        'payload',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'activity_number' => 'integer',
            'completed_indicators' => 'integer',
            'total_indicators' => 'integer',
            'payload' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function learningSession(): BelongsTo
    {
        return $this->belongsTo(LearningSession::class);
    }

    public static function titleFor(int $activityNumber): string
    {
        return match ($activityNumber) {
            1 => 'Eksplorasi Bangun',
            2 => 'Temukan Rumus',
            3 => 'Tantangan Candi',
            default => "Aktivitas {$activityNumber}",
        };
    }
}
