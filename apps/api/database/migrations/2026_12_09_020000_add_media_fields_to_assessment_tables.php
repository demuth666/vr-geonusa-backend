<?php

use App\Domain\Research\Actions\SyncSpatialAssessmentInstruments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_items', function (Blueprint $table) {
            $table->string('photo_url')->nullable()->after('prompt');
            $table->string('photo_caption')->nullable()->after('photo_url');
            $table->string('diagram_url')->nullable()->after('photo_caption');
            $table->string('diagram_caption')->nullable()->after('diagram_url');
        });

        Schema::table('assessment_options', function (Blueprint $table) {
            $table->string('image_url')->nullable()->after('text');
        });

        if (DB::table('research_studies')->exists() && ! DB::table('assessment_attempts')->exists()) {
            app(SyncSpatialAssessmentInstruments::class)->sync();
        }
    }

    public function down(): void
    {
        Schema::table('assessment_options', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });

        Schema::table('assessment_items', function (Blueprint $table) {
            $table->dropColumn([
                'photo_url',
                'photo_caption',
                'diagram_url',
                'diagram_caption',
            ]);
        });
    }
};
