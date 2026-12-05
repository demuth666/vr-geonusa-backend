<?php

namespace App\Domain\Heritage\Models;

use App\Domain\Heritage\Models\Concerns\HasUniqueSlug;
use App\Domain\MachineLearning\Models\PanoramaGeometryHint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PanoramaNode extends Model
{
    use HasUniqueSlug;

    protected $fillable = [
        'heritage_area_id',
        'name',
        'slug',
        'panorama_url',
    ];

    protected static function booted(): void
    {
        static::updated(function (PanoramaNode $node): void {
            if ($node->wasChanged('panorama_url')) {
                $node->deletePanoramaAfterCommit($node->getRawOriginal('panorama_url'));
            }
        });

        static::deleted(fn (PanoramaNode $node) => $node->deletePanoramaAfterCommit(
            $node->getRawOriginal('panorama_url'),
        ));
    }

    public function heritageArea(): BelongsTo
    {
        return $this->belongsTo(HeritageArea::class);
    }

    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(PanoramaLink::class, 'source_node_id')->orderBy('id');
    }

    public function incomingLinks(): HasMany
    {
        return $this->hasMany(PanoramaLink::class, 'target_node_id')->orderBy('id');
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(PanoramaObjectAnnotation::class)->orderBy('id');
    }

    public function geometryHints(): HasMany
    {
        return $this->hasMany(PanoramaGeometryHint::class)
            ->orderByDesc('confidence')
            ->orderBy('id');
    }

    public function panoramaUrl(?string $baseUrl = null): string
    {
        if (filter_var($this->panorama_url, FILTER_VALIDATE_URL)) {
            return $this->panorama_url;
        }

        $url = $baseUrl !== null
            ? rtrim($baseUrl, '/').'/'.ltrim($this->panorama_url, '/')
            : Storage::disk('s3')->url($this->panorama_url);

        return $this->encodeUrlPathSegments($url);
    }

    private function encodeUrlPathSegments(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['path'])) {
            return $url;
        }

        $encodedPath = implode('/', array_map(
            static fn (string $segment): string => rawurlencode(rawurldecode($segment)),
            explode('/', $parts['path']),
        ));

        $schemeEnd = isset($parts['scheme']) ? strlen($parts['scheme']) + 3 : 0;
        $pathOffset = strpos($url, $parts['path'], $schemeEnd);

        return $pathOffset === false
            ? $url
            : substr_replace($url, $encodedPath, $pathOffset, strlen($parts['path']));
    }

    private function deletePanoramaAfterCommit(?string $path): void
    {
        if (blank($path) || filter_var($path, FILTER_VALIDATE_URL)) {
            return;
        }

        DB::afterCommit(fn () => Storage::disk('s3')->delete($path));
    }

    protected function slugScopeColumns(): array
    {
        return ['heritage_area_id'];
    }
}
