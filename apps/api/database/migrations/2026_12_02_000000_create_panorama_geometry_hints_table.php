<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panorama_geometry_hints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('panorama_node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ml_model_version_id')->constrained('ml_model_versions')->restrictOnDelete();
            $table->foreignId('geometry_shape_id')->constrained()->restrictOnDelete();
            $table->string('class_key');
            $table->decimal('confidence', 5, 4);
            $table->decimal('yaw', 7, 3);
            $table->decimal('pitch', 6, 3);
            $table->timestamps();

            $table->index(['panorama_node_id', 'ml_model_version_id'], 'panorama_hints_node_version_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panorama_geometry_hints');
    }
};
