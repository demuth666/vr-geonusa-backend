<?php

namespace App\Domain\MachineLearning\Models;

use App\Domain\Geometry\Models\GeometryShape;
use App\Domain\Heritage\Models\PanoramaNode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Precomputed geometry shape detection anchored at spherical `(yaw, pitch)` coordinates on a panorama node.
 */
class PanoramaGeometryHint extends Model
{
    protected $fillable = [
        'panorama_node_id',
        'ml_model_version_id',
        'geometry_shape_id',
        'class_key',
        'confidence',
        'yaw',
        'pitch',
        'width_deg',
        'height_deg',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'yaw' => 'float',
            'pitch' => 'float',
            'width_deg' => 'float',
            'height_deg' => 'float',
        ];
    }

    public function panoramaNode(): BelongsTo
    {
        return $this->belongsTo(PanoramaNode::class);
    }

    public function modelVersion(): BelongsTo
    {
        return $this->belongsTo(MlModelVersion::class, 'ml_model_version_id');
    }

    public function geometryShape(): BelongsTo
    {
        return $this->belongsTo(GeometryShape::class);
    }
}
