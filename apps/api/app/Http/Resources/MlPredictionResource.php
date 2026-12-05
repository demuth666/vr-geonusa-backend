<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsGeometryResolution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MlPredictionResource extends JsonResource
{
    use FormatsGeometryResolution;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $geometryShapesByClassKey = $this->modelVersion->classMappings
            ->keyBy('class_key')
            ->map(fn ($classMapping) => $classMapping->geometryShape);

        $heritageMappingsByShapeId = $this->heritageMappingsByShapeForNode($this->panoramaNode);

        return [
            'model_version' => $this->modelVersion->version,
            'inference_ms' => $this->inference_ms,
            'total_latency_ms' => $this->total_latency_ms,
            'detections' => $this->detections->map(function ($detection) use ($geometryShapesByClassKey, $heritageMappingsByShapeId) {
                $geometryShape = $geometryShapesByClassKey->get($detection->class_key);

                return [
                    'class' => $detection->class_key,
                    'confidence' => $detection->confidence,
                    'bounding_box' => $detection->bounding_box,
                    'geometry_shape' => $geometryShape ? $this->formatGeometryShape($geometryShape) : null,
                    'heritage_mappings' => $geometryShape
                        ? ($heritageMappingsByShapeId[$geometryShape->id] ?? [])
                        : [],
                ];
            })->all(),
        ];
    }
}
