<?php

namespace App\Domain\Geometry\Models;

use App\Domain\Heritage\Models\Concerns\HasUniqueSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class GeometryShape extends Model
{
    use HasUniqueSlug;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'diagram_image_url',
        'study_material',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'study_material' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (GeometryShape $shape): void {
            if (is_array($shape->study_material) && ! self::hasNonEmptyLeaf($shape->study_material)) {
                $shape->study_material = null;
            }
        });
    }

    public function diagramImageUrl(): ?string
    {
        if (blank($this->diagram_image_url)) {
            return null;
        }

        if (filter_var($this->diagram_image_url, FILTER_VALIDATE_URL)) {
            return $this->diagram_image_url;
        }

        if (str_starts_with($this->diagram_image_url, 'images/')) {
            return url($this->diagram_image_url);
        }

        return Storage::disk('s3')->url($this->diagram_image_url);
    }

    private static function hasNonEmptyLeaf(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::hasNonEmptyLeaf($item)) {
                    return true;
                }
            }

            return false;
        }

        return $value !== null && $value !== '';
    }
}
