<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsGeometryResolution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GeometryShapeResource extends JsonResource
{
    use FormatsGeometryResolution;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->formatGeometryShape($this->resource);
    }
}
