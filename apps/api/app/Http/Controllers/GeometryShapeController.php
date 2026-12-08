<?php

namespace App\Http\Controllers;

use App\Domain\Geometry\Models\GeometryShape;
use App\Http\Resources\GeometryShapeResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GeometryShapeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return GeometryShapeResource::collection(
            GeometryShape::query()->orderBy('id')->get(),
        );
    }

    public function show(string $slug): GeometryShapeResource
    {
        return GeometryShapeResource::make(
            GeometryShape::query()->where('slug', $slug)->firstOrFail(),
        );
    }
}
