<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Research\Models\ResearchParticipant;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\School\Models\School;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResearchParticipantTest extends TestCase
{
    use RefreshDatabase;

    public function test_research_identity_is_pseudonymous_and_survives_profile_deletion(): void
    {
        $this->seed(UserSeeder::class);

        $profile = StudentProfile::query()->firstOrFail();
        $study = ResearchStudy::default();
        $participant = $profile->researchParticipants()->sole();
        $anonymousParticipant = ResearchParticipant::create([
            'research_study_id' => $study->id,
        ]);

        $this->assertSame(ResearchStudy::DEFAULT_NAME, $study->name);
        $this->assertMatchesRegularExpression('/^RSP-[A-Z0-9]{6}$/', $participant->respondent_code);
        $this->assertNotSame($participant->respondent_code, $anonymousParticipant->respondent_code);
        $this->assertTrue($participant->researchStudy->is($study));
        $this->assertTrue($participant->studentProfile->is($profile));
        $this->assertNotContains('name', Schema::getColumnListing('research_participants'));
        $this->assertNotContains('student_number', Schema::getColumnListing('research_participants'));

        $profile->delete();

        $this->assertNull($participant->fresh()->student_profile_id);
        $this->assertDatabaseCount('research_participants', 2);
    }

    public function test_backfill_migration_enrolls_existing_unenrolled_students(): void
    {
        $school = School::create(['name' => 'SMP Existing']);
        $user = User::create([
            'email' => 'legacy-student@example.test',
            'password' => 'password',
        ]);

        $profileId = DB::table('student_profiles')->insertGetId([
            'user_id' => $user->id,
            'school_id' => $school->id,
            'name' => 'Siswa Lama',
            'student_number' => 'OLD-001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseCount('research_participants', 0);

        $migration = require database_path('migrations/2026_12_09_010000_enroll_existing_students_as_research_participants.php');
        $migration->up();

        $participant = ResearchParticipant::query()
            ->where('student_profile_id', $profileId)
            ->sole();

        $this->assertSame(ResearchStudy::DEFAULT_NAME, $participant->researchStudy->name);
        $this->assertMatchesRegularExpression('/^RSP-[A-Z0-9]{6}$/', $participant->respondent_code);

        // Running the migration again is idempotent.
        $migration->up();
        $this->assertDatabaseCount('research_participants', 1);
    }
}
