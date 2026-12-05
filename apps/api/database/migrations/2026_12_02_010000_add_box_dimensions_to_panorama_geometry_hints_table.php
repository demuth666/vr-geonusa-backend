<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panorama_geometry_hints', function (Blueprint $table) {
            $table->decimal('width_deg', 6, 3)->nullable()->after('pitch');
            $table->decimal('height_deg', 6, 3)->nullable()->after('width_deg');
        });
    }

    public function down(): void
    {
        Schema::table('panorama_geometry_hints', function (Blueprint $table) {
            $table->dropColumn(['width_deg', 'height_deg']);
        });
    }
};
