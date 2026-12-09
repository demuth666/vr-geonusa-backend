<?php

namespace Tests\Feature;

use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Models\StudentProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Research\Actions\ExportResearchParticipantResults;
use App\Domain\Research\Actions\ManageAssessmentAttempt;
use App\Domain\Research\Enums\AssessmentType;
use App\Domain\Research\Models\AssessmentAttempt;
use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\AssessmentItem;
use App\Domain\Research\Models\AssessmentOption;
use App\Domain\Research\Models\ResearchParticipant;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\School\Models\School;
use App\Filament\Resources\ResearchParticipants\Pages\ManageResearchParticipants;
use App\Filament\Resources\ResearchParticipants\ResearchParticipantResource;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AssessmentResultBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_assessment_results_are_unified_in_research_participants_and_separate_page_is_absent(): void
    {
        $this->actingAs($this->createUser(UserRole::SuperAdmin))
            ->get('/admin/assessment-attempts')
            ->assertNotFound();

        $this->seedInstruments();
        [$student] = $this->createLearningSession('unified-auth', 'a');

        foreach ([UserRole::SuperAdmin, UserRole::Researcher, UserRole::Teacher] as $role) {
            $user = $this->createUser($role);

            $this->assertTrue(Gate::forUser($user)->allows('viewAny', ResearchParticipant::class));

            $this->flushSession();
            $this->actingAs($user)
                ->get(ResearchParticipantResource::getUrl('index'))
                ->assertOk()
                ->assertSee(ResearchParticipantResource::getUrl('index'), escape: false);
        }

        $this->flushSession();
        $this->actingAs($student)
            ->get(ResearchParticipantResource::getUrl('index'))
            ->assertForbidden();
    }

    public function test_admin_can_view_filter_inspect_and_export_unified_respondent_assessment_results(): void
    {
        $this->seedInstruments();

        // Respondent A: completes Pretest (50), Posttest (100, delta +50), Self-Efficacy
        [$studentA, $sessionA, $tokenA] = $this->createLearningSession('resp-done', 'a');
        $participantA = $sessionA->researchParticipant;

        $this->submitAttempt($studentA, $sessionA->id, $tokenA, [true, false]);
        $sessionA->refresh();
        $sessionA->transitionTo(LearningSessionPhase::Activities);
        $sessionA->transitionTo(LearningSessionPhase::Posttest);
        $this->submitAttempt($studentA, $sessionA->id, $tokenA, [true, true]);
        $this->submitSelfEfficacyAttempt($studentA, $sessionA->id, $tokenA, [2, 1]);

        // Respondent B: starts a draft Pretest only, from a second school
        $schoolB = School::create(['name' => 'SMP Nusantara']);
        $studentB = User::create([
            'email' => 'resp-draft-b@example.test',
            'password' => 'password',
        ]);
        $profileB = StudentProfile::create([
            'user_id' => $studentB->id,
            'school_id' => $schoolB->id,
            'name' => 'Siswa Draf B',
            'student_number' => 'DRAFT-B',
        ]);
        $participantB = $profileB->researchParticipants()->sole();
        $tokenB = str_pad('b', 64, 'x');
        $sessionB = $participantB->learningSessions()->create([
            'write_token_hash' => hash('sha256', $tokenB),
        ]);
        app(ManageAssessmentAttempt::class)->start($studentB, $sessionB->id, $tokenB);

        // Respondent C: enrolled but has not started any session yet
        $studentC = User::create([
            'email' => 'resp-idle-c@example.test',
            'password' => 'password',
        ]);
        $profileC = StudentProfile::create([
            'user_id' => $studentC->id,
            'school_id' => $schoolB->id,
            'name' => 'Siswa Belum Mulai C',
            'student_number' => 'IDLE-C',
        ]);
        $participantC = $profileC->researchParticipants()->sole();

        $this->actingAs($this->createUser(UserRole::Researcher));

        Livewire::test(ManageResearchParticipants::class)
            ->assertActionExists('export_csv')
            ->assertActionDoesNotExist('create')
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete')
            ->assertCanSeeTableRecords([$participantA, $participantB, $participantC])
            ->assertSee($participantA->respondent_code)
            ->assertSee($studentA->studentProfile->name)
            ->assertSee('50 (1/2)')
            ->assertSee('100 (2/2)')
            ->assertSee('+50')
            ->assertSee('Dikirim (2/2)')
            ->assertSee('Draf (0/2)')
            ->assertSee('Belum mulai')
            ->filterTable('assessment_status', 'all_submitted')
            ->assertCanSeeTableRecords([$participantA])
            ->assertCanNotSeeTableRecords([$participantB, $participantC])
            ->filterTable('assessment_status', 'pretest_submitted')
            ->assertCanSeeTableRecords([$participantA])
            ->assertCanNotSeeTableRecords([$participantB, $participantC])
            ->resetTableFilters()
            ->filterTable('phase', 'not_started')
            ->assertCanSeeTableRecords([$participantC])
            ->assertCanNotSeeTableRecords([$participantA, $participantB])
            ->resetTableFilters()
            ->filterTable('school_id', (string) $schoolB->id)
            ->assertCanSeeTableRecords([$participantB, $participantC])
            ->assertCanNotSeeTableRecords([$participantA])
            ->resetTableFilters()
            ->searchTable($studentA->studentProfile->name)
            ->assertCanSeeTableRecords([$participantA])
            ->assertCanNotSeeTableRecords([$participantB, $participantC]);

        // View modal displays unified Pretest, Posttest, and Self-Efficacy tabs
        Livewire::test(ManageResearchParticipants::class)
            ->mountAction(TestAction::make('view')->table($participantA))
            ->assertMountedActionModalSee('50 (1 / 2 benar)')
            ->assertMountedActionModalSee('100 (2 / 2 benar)')
            ->assertMountedActionModalSee('+50')
            ->assertMountedActionModalSee('Dikirim (2 / 2 dijawab — tidak dinilai)')
            ->assertMountedActionModalSee('Soal pretest 1')
            ->assertMountedActionModalSee('Soal posttest 1')
            ->assertMountedActionModalSee('Pernyataan efikasi 1')
            ->assertMountedActionModalSee('Sangat yakin')
            ->assertMountedActionModalSee('Cukup yakin');

        // Header action exports CSV honoring active table filters
        $exportTest = Livewire::test(ManageResearchParticipants::class)
            ->filterTable('assessment_status', 'all_submitted')
            ->callAction('export_csv')
            ->assertFileDownloaded();

        $csv = $this->downloadedCsvContent($exportTest);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $rows = $this->parseCsv($csv);
        $this->assertCount(2, $rows); // header + only participantA because filter is active

        $header = $rows[0];
        $data = array_combine($header, $rows[1]);

        $this->assertSame($participantA->respondent_code, $data['kode_responden']);
        $this->assertSame($studentA->studentProfile->name, $data['nama_siswa']);
        $this->assertSame('completed', $data['fase_sesi']);
        $this->assertSame('submitted', $data['pretest_status']);
        $this->assertSame('50', $data['pretest_skor']);
        $this->assertSame('1', $data['pretest_benar']);
        $this->assertSame('2', $data['pretest_total_butir']);
        $this->assertSame('submitted', $data['posttest_status']);
        $this->assertSame('100', $data['posttest_skor']);
        $this->assertSame('2', $data['posttest_benar']);
        $this->assertSame('50', $data['selisih_skor']);
        $this->assertSame('submitted', $data['self_efficacy_status']);
        $this->assertSame('2', $data['self_efficacy_dijawab']);
        $this->assertSame('Pilihan benar pretest 1', $data['pretest_q1_jawaban']);
        $this->assertSame('1', $data['pretest_q1_benar']);
        $this->assertSame('Pilihan salah pretest 2', $data['pretest_q2_jawaban']);
        $this->assertSame('0', $data['pretest_q2_benar']);
        $this->assertSame('Pilihan benar posttest 1', $data['posttest_q1_jawaban']);
        $this->assertSame('1', $data['posttest_q1_benar']);
        $this->assertSame('Sangat yakin', $data['self_efficacy_q1_respons']);
        $this->assertSame('3', $data['self_efficacy_q1_skala']);
        $this->assertSame('Cukup yakin', $data['self_efficacy_q2_respons']);
        $this->assertSame('2', $data['self_efficacy_q2_skala']);
    }

    public function test_csv_export_neutralizes_formula_injection_while_preserving_negative_score_deltas(): void
    {
        $this->seedInstruments();
        [$student, $session, $token] = $this->createLearningSession('resp-sec', 'z');
        $student->studentProfile->update(['name' => '=SUM(1+1)']);

        // Pretest 100 -> Posttest 50 => negative delta -50
        $this->submitAttempt($student, $session->id, $token, [true, true]);
        $session->refresh();
        $session->transitionTo(LearningSessionPhase::Activities);
        $session->transitionTo(LearningSessionPhase::Posttest);
        $this->submitAttempt($student, $session->id, $token, [true, false]);

        $stream = fopen('php://temp', 'r+');
        $this->assertIsResource($stream);

        app(ExportResearchParticipantResults::class)->writeCsv(
            $stream,
            ResearchParticipant::query()->whereKey($session->research_participant_id)->get(),
        );

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        $rows = $this->parseCsv($csv);
        $data = array_combine($rows[0], $rows[1]);

        $this->assertSame("'=SUM(1+1)", $data['nama_siswa']);
        $this->assertSame('-50', $data['selisih_skor']);
    }

    private function seedInstruments(): void
    {
        $study = ResearchStudy::default();

        foreach ([
            [AssessmentType::Pretest, 'Tes Awal Geometri', 'pretest'],
            [AssessmentType::Posttest, 'Tes Akhir Geometri', 'posttest'],
        ] as [$type, $title, $prefix]) {
            $instrument = AssessmentInstrument::create([
                'research_study_id' => $study->id,
                'type' => $type->value,
                'title' => $title,
            ]);

            for ($i = 1; $i <= 2; $i++) {
                $item = AssessmentItem::create([
                    'assessment_instrument_id' => $instrument->id,
                    'prompt' => "Soal {$prefix} {$i}",
                    'position' => $i,
                ]);

                AssessmentOption::create([
                    'assessment_item_id' => $item->id,
                    'text' => "Pilihan benar {$prefix} {$i}",
                    'position' => 1,
                    'is_correct' => true,
                ]);

                AssessmentOption::create([
                    'assessment_item_id' => $item->id,
                    'text' => "Pilihan salah {$prefix} {$i}",
                    'position' => 2,
                    'is_correct' => false,
                ]);
            }
        }

        $selfEfficacy = AssessmentInstrument::create([
            'research_study_id' => $study->id,
            'type' => AssessmentType::SelfEfficacy->value,
            'title' => 'Kuesioner Efikasi Diri',
        ]);

        for ($i = 1; $i <= 2; $i++) {
            $item = AssessmentItem::create([
                'assessment_instrument_id' => $selfEfficacy->id,
                'prompt' => "Pernyataan efikasi {$i}",
                'position' => $i,
            ]);

            foreach (['Tidak yakin', 'Cukup yakin', 'Sangat yakin'] as $index => $label) {
                AssessmentOption::create([
                    'assessment_item_id' => $item->id,
                    'text' => $label,
                    'position' => $index + 1,
                    'is_correct' => false,
                ]);
            }
        }
    }

    /** @param list<bool> $answerCorrectness */
    private function submitAttempt(
        User $student,
        int $sessionId,
        string $writeToken,
        array $answerCorrectness,
    ): AssessmentAttempt {
        $manager = app(ManageAssessmentAttempt::class);
        $attempt = $manager->start($student, $sessionId, $writeToken);

        foreach ($attempt->instrument->items->values() as $index => $item) {
            $wantCorrect = $answerCorrectness[$index] ?? false;
            $option = $item->options->firstWhere('is_correct', $wantCorrect);
            $manager->saveAnswer($student, $attempt->id, $item->id, $option->id, $writeToken);
        }

        return $manager->submit($student, $attempt->id, $writeToken);
    }

    /** @param list<int> $optionIndexes */
    private function submitSelfEfficacyAttempt(
        User $student,
        int $sessionId,
        string $writeToken,
        array $optionIndexes,
    ): AssessmentAttempt {
        $manager = app(ManageAssessmentAttempt::class);
        $attempt = $manager->start($student, $sessionId, $writeToken);

        foreach ($attempt->instrument->items->values() as $index => $item) {
            $option = $item->options->values()->get($optionIndexes[$index] ?? 0);
            $manager->saveAnswer($student, $attempt->id, $item->id, $option->id, $writeToken);
        }

        return $manager->submit($student, $attempt->id, $writeToken);
    }

    private function downloadedCsvContent(Testable $component): string
    {
        $download = data_get($component->effects, 'download');
        $this->assertIsArray($download);

        return (string) base64_decode((string) ($download['content'] ?? ''), true);
    }

    /** @return list<list<string>> */
    private function parseCsv(string $csv): array
    {
        $withoutBom = ltrim($csv, "\xEF\xBB\xBF");
        $stream = fopen('php://temp', 'r+');
        $this->assertIsResource($stream);
        fwrite($stream, $withoutBom);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = array_map(fn ($value): string => (string) $value, $row);
        }

        fclose($stream);

        return $rows;
    }
}
