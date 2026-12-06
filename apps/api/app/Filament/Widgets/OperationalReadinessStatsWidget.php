<?php

namespace App\Filament\Widgets;

use App\Domain\Heritage\Models\HeritageObject;
use App\Domain\Heritage\Models\PanoramaNode;
use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningExperienceRevision;
use App\Domain\Learning\Models\LearningSession;
use App\Domain\Learning\Models\Quiz;
use App\Domain\MachineLearning\Enums\MlInferenceStatus;
use App\Domain\MachineLearning\Models\MlInferenceRun;
use App\Domain\Research\Enums\AssessmentType;
use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\ResearchParticipant;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationalReadinessStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Ringkasan Operasional';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->role->isInternal();
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        return [
            $this->revisionStat(),
            $this->contentReadinessStat(),
            $this->learningSessionsStat(),
            $this->mlHealthStat(),
        ];
    }

    private function revisionStat(): Stat
    {
        $latestPublished = LearningExperienceRevision::query()
            ->published()
            ->latest('published_at')
            ->first();

        $draftCount = LearningExperienceRevision::query()
            ->where('status', 'draft')
            ->count();

        if ($latestPublished === null) {
            return Stat::make('Revisi Pembelajaran', 'Belum ada rilis')
                ->description("{$draftCount} draf menunggu publikasi")
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color('warning');
        }

        return Stat::make('Revisi Pembelajaran', "Versi {$latestPublished->version}")
            ->description("Aktif • {$draftCount} draf")
            ->descriptionIcon(Heroicon::OutlinedCheckCircle)
            ->color('success');
    }

    private function contentReadinessStat(): Stat
    {
        $nodeCount = PanoramaNode::query()->count();
        $isolatedNodeCount = PanoramaNode::query()
            ->whereDoesntHave('outgoingLinks')
            ->whereDoesntHave('incomingLinks')
            ->count();
        $objectCount = HeritageObject::query()->count();
        $quizCount = Quiz::query()->count();
        $instrumentTypesCount = AssessmentInstrument::query()
            ->distinct()
            ->count('type');
        $requiredInstrumentsCount = count(AssessmentType::cases());

        $isReady = $nodeCount > 0
            && $isolatedNodeCount === 0
            && $instrumentTypesCount === $requiredInstrumentsCount;

        $description = sprintf(
            '%d objek • %d kuis • %d/%d instrumen',
            $objectCount,
            $quizCount,
            $instrumentTypesCount,
            $requiredInstrumentsCount,
        );

        if ($isolatedNodeCount > 0) {
            $description .= " • {$isolatedNodeCount} node tanpa tautan";
        }

        return Stat::make('Titik Panorama', "{$nodeCount} node")
            ->description($description)
            ->descriptionIcon($isReady ? Heroicon::OutlinedMap : Heroicon::OutlinedExclamationTriangle)
            ->color($isReady ? 'success' : 'warning');
    }

    private function learningSessionsStat(): Stat
    {
        $activeCount = LearningSession::query()->active()->count();
        $completedCount = LearningSession::query()
            ->where('phase', LearningSessionPhase::Completed->value)
            ->count();
        $participantCount = ResearchParticipant::query()->count();

        return Stat::make('Sesi Pembelajaran', "{$activeCount} aktif")
            ->description("{$completedCount} selesai • {$participantCount} partisipan riset")
            ->descriptionIcon(Heroicon::OutlinedAcademicCap)
            ->color('primary');
    }

    private function mlHealthStat(): Stat
    {
        $summary = MlInferenceRun::query()
            ->selectRaw('COUNT(*) as total_runs')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as succeeded_runs', [MlInferenceStatus::Succeeded->value])
            ->selectRaw('AVG(total_latency_ms) as avg_latency_ms')
            ->first();

        $totalRuns = (int) ($summary?->total_runs ?? 0);

        if ($totalRuns === 0) {
            return Stat::make('Inferensi ML', 'Belum ada run')
                ->description('Menunggu permintaan inferensi pertama')
                ->descriptionIcon(Heroicon::OutlinedCpuChip)
                ->color('gray');
        }

        $succeededRuns = (int) ($summary?->succeeded_runs ?? 0);
        $successRate = (int) round(($succeededRuns / $totalRuns) * 100);
        $avgLatencyMs = (int) round((float) ($summary?->avg_latency_ms ?? 0));

        return Stat::make('Inferensi ML', "{$successRate}% sukses")
            ->description("{$succeededRuns}/{$totalRuns} berhasil • rata-rata {$avgLatencyMs} ms")
            ->descriptionIcon(Heroicon::OutlinedCpuChip)
            ->color($successRate >= 90 ? 'success' : 'warning');
    }
}
