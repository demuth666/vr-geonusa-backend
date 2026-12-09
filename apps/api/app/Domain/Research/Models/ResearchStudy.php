<?php

namespace App\Domain\Research\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResearchStudy extends Model
{
    public const DEFAULT_NAME = 'VR GeoNusa';

    protected $fillable = [
        'name',
    ];

    public static function default(): self
    {
        return static::query()->orderBy('id')->first()
            ?? static::query()->create(['name' => self::DEFAULT_NAME]);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ResearchParticipant::class);
    }

    public function assessmentInstruments(): HasMany
    {
        return $this->hasMany(AssessmentInstrument::class);
    }
}
