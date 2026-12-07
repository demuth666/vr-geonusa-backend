<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE learning_sessions DROP CONSTRAINT IF EXISTS learning_sessions_phase_check');
        DB::statement(<<<'SQL'
            ALTER TABLE learning_sessions
            ADD CONSTRAINT learning_sessions_phase_check
            CHECK (phase IN ('pretest', 'exploration', 'activities', 'posttest', 'self_efficacy', 'completed'))
            SQL);

        Schema::create('learning_activity_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_session_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('activity_number');
            $table->unsignedSmallInteger('completed_indicators')->default(0);
            $table->unsignedSmallInteger('total_indicators');
            $table->text('reflection')->nullable();
            $table->jsonb('payload')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['learning_session_id', 'activity_number']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE learning_activity_submissions
            ADD CONSTRAINT learning_activity_submissions_number_check
            CHECK (activity_number IN (1, 2, 3))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_activity_submissions');

        DB::statement('ALTER TABLE learning_sessions DROP CONSTRAINT IF EXISTS learning_sessions_phase_check');
        DB::statement(<<<'SQL'
            ALTER TABLE learning_sessions
            ADD CONSTRAINT learning_sessions_phase_check
            CHECK (phase IN ('pretest', 'exploration', 'posttest', 'self_efficacy', 'completed'))
            SQL);
    }
};
