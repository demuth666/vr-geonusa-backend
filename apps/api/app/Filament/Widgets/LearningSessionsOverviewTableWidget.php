<?php

namespace App\Filament\Widgets;

use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Learning\Models\LearningSession;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LearningSessionsOverviewTableWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected static ?string $heading = 'Aktivitas Sesi Pembelajaran Terbaru';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->role->isInternal();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                LearningSession::query()
                    ->with(['researchParticipant', 'currentPanoramaNode', 'learningExperienceRevision'])
                    ->latest('updated_at')
                    ->limit(10),
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('researchParticipant.respondent_code')
                    ->label('Kode Responden')
                    ->placeholder('-'),
                TextColumn::make('phase')
                    ->label('Fase')
                    ->badge()
                    ->formatStateUsing(fn (LearningSessionPhase $state): string => match ($state) {
                        LearningSessionPhase::Pretest => 'Pretest',
                        LearningSessionPhase::Exploration => 'Eksplorasi',
                        LearningSessionPhase::Activities => 'Aktivitas',
                        LearningSessionPhase::Posttest => 'Posttest',
                        LearningSessionPhase::SelfEfficacy => 'Self-Efficacy',
                        LearningSessionPhase::Completed => 'Selesai',
                    })
                    ->color(fn (LearningSessionPhase $state): string => match ($state) {
                        LearningSessionPhase::Pretest, LearningSessionPhase::Posttest => 'info',
                        LearningSessionPhase::Exploration, LearningSessionPhase::Activities => 'warning',
                        LearningSessionPhase::SelfEfficacy => 'primary',
                        LearningSessionPhase::Completed => 'success',
                    }),
                TextColumn::make('currentPanoramaNode.name')
                    ->label('Titik Panorama Terakhir')
                    ->placeholder('Belum masuk eksplorasi'),
                TextColumn::make('learningExperienceRevision.version')
                    ->label('Revisi')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? "v{$state}" : '-')
                    ->placeholder('-'),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->since(),
            ])
            ->emptyStateHeading('Belum ada sesi pembelajaran')
            ->emptyStateDescription('Sesi akan muncul setelah partisipan memulai pembelajaran.');
    }
}
