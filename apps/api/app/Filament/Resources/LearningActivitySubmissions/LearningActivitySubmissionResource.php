<?php

namespace App\Filament\Resources\LearningActivitySubmissions;

use App\Domain\Learning\Models\LearningActivitySubmission;
use App\Filament\Resources\LearningActivitySubmissions\Pages\ManageLearningActivitySubmissions;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LearningActivitySubmissionResource extends Resource
{
    protected static ?string $model = LearningActivitySubmission::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Penelitian';

    protected static ?string $modelLabel = 'Hasil Aktivitas Spasial';

    protected static ?string $pluralModelLabel = 'Hasil Aktivitas Spasial';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('learningSession.researchParticipant.respondent_code')
                ->label('Kode Responden')
                ->placeholder('-'),
            TextEntry::make('activity_number')
                ->label('Aktivitas')
                ->formatStateUsing(fn (int $state): string => sprintf(
                    'Aktivitas %d — %s',
                    $state,
                    LearningActivitySubmission::titleFor($state),
                )),
            TextEntry::make('score_summary')
                ->label('Capaian Indikator')
                ->state(fn (LearningActivitySubmission $record): string => sprintf(
                    '%d / %d indikator',
                    $record->completed_indicators,
                    $record->total_indicators,
                )),
            TextEntry::make('submitted_at')
                ->label('Dikirim')
                ->dateTime(),
            TextEntry::make('reflection')
                ->label('Refleksi Siswa')
                ->placeholder('Tidak ada refleksi')
                ->columnSpanFull(),
            TextEntry::make('payload')
                ->label('Detail Hasil & Riwayat Upaya (JSON)')
                ->state(fn (LearningActivitySubmission $record): string => $record->payload
                    ? (string) json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                    : '-')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['learningSession.researchParticipant']))
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                TextColumn::make('learningSession.researchParticipant.respondent_code')
                    ->label('Kode Responden')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('activity_number')
                    ->label('Aktivitas')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => sprintf(
                        'Aktivitas %d — %s',
                        $state,
                        LearningActivitySubmission::titleFor($state),
                    ))
                    ->color(fn (int $state): string => match ($state) {
                        1 => 'info',
                        2 => 'warning',
                        3 => 'success',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('completed_indicators')
                    ->label('Capaian')
                    ->formatStateUsing(fn (int $state, LearningActivitySubmission $record): string => sprintf(
                        '%d / %d',
                        $state,
                        $record->total_indicators,
                    ))
                    ->sortable(),
                TextColumn::make('reflection')
                    ->label('Refleksi')
                    ->limit(80)
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('submitted_at')
                    ->label('Dikirim')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('activity_number')
                    ->label('Aktivitas')
                    ->options([
                        1 => 'Aktivitas 1 — Eksplorasi Bangun',
                        2 => 'Aktivitas 2 — Temukan Rumus',
                        3 => 'Aktivitas 3 — Tantangan Candi',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLearningActivitySubmissions::route('/'),
        ];
    }
}
