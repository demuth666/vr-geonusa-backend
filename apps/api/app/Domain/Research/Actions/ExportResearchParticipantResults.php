<?php

namespace App\Domain\Research\Actions;

use App\Domain\Research\Enums\AssessmentType;
use App\Domain\Research\Models\AssessmentAnswer;
use App\Domain\Research\Models\AssessmentAttempt;
use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\ResearchParticipant;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportResearchParticipantResults
{
    /** @param Collection<int, ResearchParticipant> $participants */
    public function toStreamedResponse(Collection $participants, ?string $filename = null): StreamedResponse
    {
        $filename ??= 'hasil-penilaian-responden-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($participants): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            // UTF-8 BOM so Microsoft Excel renders Indonesian text cleanly.
            fwrite($output, "\xEF\xBB\xBF");

            $this->writeCsv($output, $participants);

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  resource  $stream
     * @param  Collection<int, ResearchParticipant>  $participants
     */
    public function writeCsv($stream, Collection $participants): void
    {
        $participants->loadMissing([
            'studentProfile.school',
            'latestLearningSession',
            'learningSessions.assessmentAttempts.instrument.items',
            'learningSessions.assessmentAttempts.answers.selectedOption',
        ]);

        $studyIds = $participants->pluck('research_study_id')->filter()->unique()->values();
        $instruments = AssessmentInstrument::query()
            ->when($studyIds->isNotEmpty(), fn ($query) => $query->whereIn('research_study_id', $studyIds))
            ->with('items')
            ->get();

        $itemPositionsByType = [
            AssessmentType::Pretest->value => $this->positionsForType($instruments, AssessmentType::Pretest),
            AssessmentType::Posttest->value => $this->positionsForType($instruments, AssessmentType::Posttest),
            AssessmentType::SelfEfficacy->value => $this->positionsForType($instruments, AssessmentType::SelfEfficacy),
        ];

        fputcsv($stream, $this->headers($itemPositionsByType));

        foreach ($participants as $participant) {
            fputcsv($stream, $this->row($participant, $itemPositionsByType));
        }
    }

    /**
     * @param  Collection<int, AssessmentInstrument>  $instruments
     * @return list<int>
     */
    private function positionsForType(Collection $instruments, AssessmentType $type): array
    {
        return $instruments
            ->filter(fn (AssessmentInstrument $instrument): bool => $instrument->type === $type)
            ->flatMap(fn (AssessmentInstrument $instrument) => $instrument->items->pluck('position'))
            ->map(fn ($position): int => (int) $position)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, list<int>>  $itemPositionsByType
     * @return list<string>
     */
    private function headers(array $itemPositionsByType): array
    {
        $headers = [
            'kode_responden',
            'nama_siswa',
            'nomor_siswa',
            'sekolah',
            'fase_sesi',
            'pretest_status',
            'pretest_skor',
            'pretest_benar',
            'pretest_total_butir',
            'pretest_dikirim_pada',
            'posttest_status',
            'posttest_skor',
            'posttest_benar',
            'posttest_total_butir',
            'posttest_dikirim_pada',
            'selisih_skor',
            'self_efficacy_status',
            'self_efficacy_dijawab',
            'self_efficacy_total_butir',
            'self_efficacy_dikirim_pada',
        ];

        foreach ($itemPositionsByType[AssessmentType::Pretest->value] as $position) {
            $headers[] = "pretest_q{$position}_jawaban";
            $headers[] = "pretest_q{$position}_benar";
        }

        foreach ($itemPositionsByType[AssessmentType::Posttest->value] as $position) {
            $headers[] = "posttest_q{$position}_jawaban";
            $headers[] = "posttest_q{$position}_benar";
        }

        foreach ($itemPositionsByType[AssessmentType::SelfEfficacy->value] as $position) {
            $headers[] = "self_efficacy_q{$position}_respons";
            $headers[] = "self_efficacy_q{$position}_skala";
        }

        return $headers;
    }

    /**
     * @param  array<string, list<int>>  $itemPositionsByType
     * @return list<string>
     */
    private function row(ResearchParticipant $participant, array $itemPositionsByType): array
    {
        $pretest = $participant->latestAttemptFor(AssessmentType::Pretest);
        $posttest = $participant->latestAttemptFor(AssessmentType::Posttest);
        $selfEfficacy = $participant->latestAttemptFor(AssessmentType::SelfEfficacy);

        $scoreDelta = ($pretest?->status === 'submitted'
            && $posttest?->status === 'submitted'
            && $pretest->score !== null
            && $posttest->score !== null)
            ? $posttest->score - $pretest->score
            : null;

        $row = [
            $this->sanitizeCell($participant->respondent_code),
            $this->sanitizeCell($participant->studentProfile?->name),
            $this->sanitizeCell($participant->studentProfile?->student_number),
            $this->sanitizeCell($participant->studentProfile?->school?->name),
            $this->sanitizeCell($participant->latestLearningSession?->phase?->value ?? 'belum_mulai'),
            $this->sanitizeCell($pretest?->status ?? 'belum_mulai'),
            $this->sanitizeCell($pretest?->status === 'submitted' ? $pretest->score : null),
            $this->sanitizeCell($this->correctCount($pretest)),
            $this->sanitizeCell($this->itemCount($pretest)),
            $this->sanitizeCell($pretest?->submitted_at?->format('Y-m-d H:i:s')),
            $this->sanitizeCell($posttest?->status ?? 'belum_mulai'),
            $this->sanitizeCell($posttest?->status === 'submitted' ? $posttest->score : null),
            $this->sanitizeCell($this->correctCount($posttest)),
            $this->sanitizeCell($this->itemCount($posttest)),
            $this->sanitizeCell($posttest?->submitted_at?->format('Y-m-d H:i:s')),
            $this->sanitizeCell($scoreDelta),
            $this->sanitizeCell($selfEfficacy?->status ?? 'belum_mulai'),
            $this->sanitizeCell($selfEfficacy !== null ? $selfEfficacy->answers->count() : null),
            $this->sanitizeCell($this->itemCount($selfEfficacy)),
            $this->sanitizeCell($selfEfficacy?->submitted_at?->format('Y-m-d H:i:s')),
        ];

        $this->appendScoredItemColumns($row, $pretest, $itemPositionsByType[AssessmentType::Pretest->value]);
        $this->appendScoredItemColumns($row, $posttest, $itemPositionsByType[AssessmentType::Posttest->value]);
        $this->appendSelfEfficacyItemColumns($row, $selfEfficacy, $itemPositionsByType[AssessmentType::SelfEfficacy->value]);

        return $row;
    }

    private function correctCount(?AssessmentAttempt $attempt): ?int
    {
        if ($attempt === null || $attempt->status !== 'submitted') {
            return null;
        }

        return $attempt->answers->where('is_correct', true)->count();
    }

    private function itemCount(?AssessmentAttempt $attempt): ?int
    {
        if ($attempt === null) {
            return null;
        }

        return $attempt->instrument?->items->count();
    }

    /**
     * @param  list<string>  $row
     * @param  list<int>  $positions
     */
    private function appendScoredItemColumns(array &$row, ?AssessmentAttempt $attempt, array $positions): void
    {
        $answersByPosition = $this->answersByItemPosition($attempt);
        $isSubmitted = $attempt?->status === 'submitted';

        foreach ($positions as $position) {
            $answer = $answersByPosition[$position] ?? null;
            $row[] = $this->sanitizeCell($answer?->selectedOption?->text);
            $row[] = ($isSubmitted && $answer !== null)
                ? ($answer->is_correct === true ? '1' : '0')
                : '';
        }
    }

    /**
     * @param  list<string>  $row
     * @param  list<int>  $positions
     */
    private function appendSelfEfficacyItemColumns(array &$row, ?AssessmentAttempt $attempt, array $positions): void
    {
        $answersByPosition = $this->answersByItemPosition($attempt);

        foreach ($positions as $position) {
            $answer = $answersByPosition[$position] ?? null;
            $row[] = $this->sanitizeCell($answer?->selectedOption?->text);
            $row[] = $this->sanitizeCell($answer?->selectedOption?->position);
        }
    }

    /** @return array<int, AssessmentAnswer> */
    private function answersByItemPosition(?AssessmentAttempt $attempt): array
    {
        if ($attempt === null) {
            return [];
        }

        $itemPositions = $attempt->instrument?->items
            ->pluck('position', 'id')
            ->all() ?? [];

        $mapped = [];

        foreach ($attempt->answers as $answer) {
            $position = $itemPositions[$answer->assessment_item_id] ?? null;

            if ($position !== null) {
                $mapped[(int) $position] = $answer;
            }
        }

        return $mapped;
    }

    private function sanitizeCell(string|int|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
