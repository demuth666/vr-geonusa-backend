<?php

namespace App\Filament\Resources\ResearchParticipants;

use App\Domain\Research\Models\ResearchParticipant;
use App\Filament\Resources\ResearchParticipants\Pages\ManageResearchParticipants;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ResearchParticipantResource extends Resource
{
    protected static ?string $model = ResearchParticipant::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Penelitian';

    protected static ?string $modelLabel = 'Partisipan Penelitian';

    protected static ?string $pluralModelLabel = 'Partisipan Penelitian';

    protected static ?string $recordTitleAttribute = 'respondent_code';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('respondent_code')
                    ->label('Kode Responden')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('studentProfile.name')
                    ->label('Siswa')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageResearchParticipants::route('/'),
        ];
    }
}
