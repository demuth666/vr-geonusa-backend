<?php

namespace App\Domain\Research\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class AssessmentItem extends Model
{
    protected $fillable = [
        'assessment_instrument_id',
        'prompt',
        'photo_url',
        'photo_caption',
        'diagram_url',
        'diagram_caption',
        'position',
    ];

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(AssessmentInstrument::class, 'assessment_instrument_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(AssessmentOption::class)->orderBy('position');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AssessmentAnswer::class, 'assessment_item_id');
    }

    public function photoUrl(): ?string
    {
        return self::resolveMediaUrl($this->photo_url);
    }

    public function diagramUrl(): ?string
    {
        return self::resolveMediaUrl($this->diagram_url);
    }

    public static function resolveMediaUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        if (str_starts_with($path, 'images/')) {
            return url($path);
        }

        return Storage::disk('s3')->url($path);
    }
}
