<?php

namespace App\Filament\Widgets;

use App\Domain\MachineLearning\Enums\MlInferenceFailureReason;
use App\Domain\MachineLearning\Enums\MlInferenceStatus;
use App\Domain\MachineLearning\Models\MlInferenceRun;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentMlInferenceRunsTableWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Log Inferensi Machine Learning Terbaru';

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
                MlInferenceRun::query()
                    ->with(['modelVersion.model', 'panoramaNode'])
                    ->latest('created_at')
                    ->limit(10),
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('panoramaNode.name')
                    ->label('Titik Panorama')
                    ->placeholder('-'),
                TextColumn::make('modelVersion.model.name')
                    ->label('Model')
                    ->placeholder('-'),
                TextColumn::make('modelVersion.version')
                    ->label('Versi')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (MlInferenceStatus $state): string => match ($state) {
                        MlInferenceStatus::Succeeded => 'Berhasil',
                        MlInferenceStatus::Failed => 'Gagal',
                    })
                    ->color(fn (MlInferenceStatus $state): string => match ($state) {
                        MlInferenceStatus::Succeeded => 'success',
                        MlInferenceStatus::Failed => 'danger',
                    }),
                TextColumn::make('failure_reason')
                    ->label('Alasan Gagal')
                    ->badge()
                    ->formatStateUsing(fn (?MlInferenceFailureReason $state): string => match ($state) {
                        MlInferenceFailureReason::Timeout => 'Timeout',
                        MlInferenceFailureReason::ConnectionFailed => 'Koneksi gagal',
                        MlInferenceFailureReason::UpstreamError => 'Error upstream',
                        MlInferenceFailureReason::InvalidResponse => 'Respons tidak valid',
                        null => '-',
                    })
                    ->color('danger')
                    ->placeholder('-'),
                TextColumn::make('total_latency_ms')
                    ->label('Latensi Total')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state} ms" : '-')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->since(),
            ])
            ->emptyStateHeading('Belum ada proses inferensi ML')
            ->emptyStateDescription('Log inferensi akan tercatat saat siswa menjalankan deteksi geometri.');
    }
}
