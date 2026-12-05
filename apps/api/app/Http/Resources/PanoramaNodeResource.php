<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsGeometryResolution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PanoramaNodeResource extends JsonResource
{
    use FormatsGeometryResolution;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $heritageMappingsByShapeId = $this->heritageMappingsByShapeForNode($this->resource);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'panorama_url' => $this->panoramaUrl(),
            'area' => [
                'id' => $this->heritageArea->id,
                'name' => $this->heritageArea->name,
                'slug' => $this->heritageArea->slug,
                'heritage_site' => [
                    'id' => $this->heritageArea->heritageSite->id,
                    'name' => $this->heritageArea->heritageSite->name,
                    'slug' => $this->heritageArea->heritageSite->slug,
                ],
            ],
            'links' => $this->outgoingLinks->map(fn ($link) => [
                'id' => $link->id,
                'label' => $link->label,
                'yaw' => $link->yaw,
                'pitch' => $link->pitch,
                'target' => [
                    'id' => $link->targetNode->id,
                    'name' => $link->targetNode->name,
                    'slug' => $link->targetNode->slug,
                    'panorama_url' => $link->targetNode->panoramaUrl(),
                ],
            ])->values()->all(),
            'annotations' => $this->annotations->map(fn ($annotation) => [
                'id' => $annotation->id,
                'heritage_object' => [
                    'id' => $annotation->heritageObject->id,
                    'name' => $annotation->heritageObject->name,
                    'slug' => $annotation->heritageObject->slug,
                ],
            ])->values()->all(),
            'geometry_hints' => $this->geometryHints
                ->filter(fn ($hint) => $hint->geometryShape !== null)
                ->map(fn ($hint) => [
                    'id' => $hint->id,
                    'class' => $hint->class_key,
                    'confidence' => $hint->confidence,
                    'yaw' => $hint->yaw,
                    'pitch' => $hint->pitch,
                    'width_deg' => $hint->width_deg,
                    'height_deg' => $hint->height_deg,
                    'geometry_shape' => $this->formatGeometryShape($hint->geometryShape),
                    'heritage_mappings' => $heritageMappingsByShapeId[$hint->geometry_shape_id] ?? [],
                ])->values()->all(),
        ];
    }
}
