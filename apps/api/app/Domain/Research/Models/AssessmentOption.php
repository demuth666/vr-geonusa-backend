<?php

namespace App\Domain\Research\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentOption extends Model
{
    protected $fillable = [
        'assessment_item_id',
        'text',
        'image_url',
        'position',
        'is_correct',
    ];

    protected $hidden = [
        'is_correct',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class, 'assessment_item_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AssessmentAnswer::class, 'selected_option_id');
    }

    public function imageUrl(): ?string
    {
        return AssessmentItem::resolveMediaUrl($this->image_url);
    }
}
