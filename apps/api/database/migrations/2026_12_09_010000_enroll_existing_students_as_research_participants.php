<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $unenrolledStudentProfileIds = DB::table('student_profiles')
            ->leftJoin(
                'research_participants',
                'student_profiles.id',
                '=',
                'research_participants.student_profile_id',
            )
            ->whereNull('research_participants.id')
            ->orderBy('student_profiles.id')
            ->pluck('student_profiles.id');

        if ($unenrolledStudentProfileIds->isEmpty()) {
            return;
        }

        $now = now();
        $studyId = DB::table('research_studies')->orderBy('id')->value('id');

        if ($studyId === null) {
            $studyId = DB::table('research_studies')->insertGetId([
                'name' => 'VR GeoNusa',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($unenrolledStudentProfileIds as $studentProfileId) {
            do {
                $respondentCode = 'RSP-'.Str::upper(Str::random(6));
            } while (DB::table('research_participants')->where('respondent_code', $respondentCode)->exists());

            DB::table('research_participants')->insert([
                'research_study_id' => $studyId,
                'student_profile_id' => $studentProfileId,
                'respondent_code' => $respondentCode,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Intentionally left empty so rolling back does not delete research participant records.
    }
};
