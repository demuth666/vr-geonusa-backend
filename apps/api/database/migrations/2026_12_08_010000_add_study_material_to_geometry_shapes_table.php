<?php

use App\Domain\Geometry\Support\GeometryShapeReferenceData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('geometry_shapes', function (Blueprint $table) {
            $table->string('diagram_image_url')->nullable()->after('description');
            $table->json('study_material')->nullable()->after('diagram_image_url');
        });

        $now = now();

        foreach (GeometryShapeReferenceData::all() as $slug => $attributes) {
            DB::table('geometry_shapes')
                ->where('slug', $slug)
                ->update([
                    'diagram_image_url' => $attributes['diagram_image_url'],
                    'study_material' => json_encode($attributes['study_material'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('geometry_shapes', function (Blueprint $table) {
            $table->dropColumn(['diagram_image_url', 'study_material']);
        });
    }
};
