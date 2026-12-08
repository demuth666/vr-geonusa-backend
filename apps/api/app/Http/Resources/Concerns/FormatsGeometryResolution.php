<?php

namespace App\Http\Resources\Concerns;

use App\Domain\Geometry\Models\GeometryShape;
use App\Domain\Heritage\Models\HeritageObject;
use App\Domain\Heritage\Models\PanoramaNode;

/**
 * Shared formatting for geometry shapes and node-scoped heritage approximation mappings.
 */
trait FormatsGeometryResolution
{
    /** @return array<int, list<array<string, mixed>>> */
    private function heritageMappingsByShapeForNode(PanoramaNode $node): array
    {
        $byShapeId = [];

        foreach ($node->annotations as $annotation) {
            $heritageObject = $annotation->heritageObject;

            if ($heritageObject === null) {
                continue;
            }

            foreach ($heritageObject->geometryMappings as $mapping) {
                $byShapeId[$mapping->geometry_shape_id][] = [
                    'heritage_object' => $this->formatHeritageObject($heritageObject),
                    'semantics' => $mapping->semantics,
                ];
            }
        }

        return $byShapeId;
    }

    /** @return array<string, mixed> */
    private function formatGeometryShape(GeometryShape $geometryShape): array
    {
        return [
            'id' => $geometryShape->id,
            'name' => $geometryShape->name,
            'slug' => $geometryShape->slug,
            'description' => $geometryShape->description,
            'diagram_image_url' => $geometryShape->diagramImageUrl(),
            'study_material' => $geometryShape->study_material,
        ];
    }

    /** @return array<string, mixed> */
    private function formatHeritageObject(HeritageObject $heritageObject): array
    {
        return [
            'id' => $heritageObject->id,
            'name' => $heritageObject->name,
            'slug' => $heritageObject->slug,
            'description' => $heritageObject->description,
        ];
    }
}
