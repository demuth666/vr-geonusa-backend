<?php

namespace App\Filament\Resources\AssessmentInstruments;

use App\Domain\Research\Actions\PrepareCorrectAssessmentOption;
use App\Domain\Research\Enums\AssessmentType;
use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\AssessmentItem;
use App\Domain\Research\Models\AssessmentOption;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\Research\Rules\ValidAssessmentItems;
use App\Filament\Resources\AssessmentInstruments\Pages\ManageAssessmentInstruments;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class AssessmentInstrumentResource extends Resource
{
    protected static ?string $model = AssessmentInstrument::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Penelitian';

    protected static ?string $modelLabel = 'Instrumen Penilaian';

    protected static ?string $pluralModelLabel = 'Instrumen Penilaian';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('type')
                ->label('Jenis')
                ->options([
                    AssessmentType::Pretest->value => 'Tes Awal',
                    AssessmentType::Posttest->value => 'Tes Akhir',
                    AssessmentType::SelfEfficacy->value => 'Efikasi Diri',
                ])
                ->required()
                ->unique(
                    table: AssessmentInstrument::class,
                    column: 'type',
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule, ?AssessmentInstrument $record): Unique => $rule
                        ->where('research_study_id', $record?->research_study_id ?? ResearchStudy::default()->id),
                )
                ->columnSpanFull(),
            TextInput::make('title')
                ->label('Judul')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Butir Penilaian')
                ->relationship()
                ->schema([
                    Textarea::make('prompt')
                        ->label('Pertanyaan')
                        ->required()
                        ->columnSpanFull(),
                    TextInput::make('photo_url')
                        ->label('Path / URL Foto Candi')
                        ->maxLength(255)
                        ->placeholder('images/assessments/spatial/q01-photo.jpg'),
                    TextInput::make('photo_caption')
                        ->label('Keterangan Foto')
                        ->maxLength(255),
                    TextInput::make('diagram_url')
                        ->label('Path / URL Gambar Skema')
                        ->maxLength(255)
                        ->placeholder('images/assessments/spatial/q01-diagram.png'),
                    TextInput::make('diagram_caption')
                        ->label('Keterangan Skema')
                        ->maxLength(255),
                    Repeater::make('options')
                        ->label('Pilihan Jawaban')
                        ->relationship()
                        ->schema([
                            TextInput::make('text')
                                ->label('Teks Pilihan')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('image_url')
                                ->label('Path / URL Gambar Pilihan')
                                ->maxLength(255)
                                ->placeholder('images/assessments/spatial/q01-opt-a.png'),
                            Toggle::make('is_correct')
                                ->label('Jawaban Benar'),
                        ])
                        ->orderColumn('position')
                        ->minItems(2)
                        ->required()
                        ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                            $option = AssessmentOption::query()->findOrFail($data['id']);

                            return [...$data, ...$option->only(['is_correct'])];
                        })
                        ->mutateRelationshipDataBeforeCreateUsing(
                            function (array $data, AssessmentItem $record): array {
                                app(PrepareCorrectAssessmentOption::class)->execute(
                                    $record,
                                    (bool) ($data['is_correct'] ?? false),
                                );

                                return $data;
                            },
                        )
                        ->mutateRelationshipDataBeforeSaveUsing(
                            function (array $data, AssessmentOption $record): array {
                                app(PrepareCorrectAssessmentOption::class)->execute(
                                    $record->item,
                                    (bool) ($data['is_correct'] ?? false),
                                    $record,
                                );

                                return $data;
                            },
                        )
                        ->columns(3)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->orderColumn('position')
                ->minItems(1)
                ->required()
                ->rules(fn (Get $get): array => [
                    new ValidAssessmentItems(AssessmentType::tryFrom((string) $get('type'))),
                ])
                ->collapsible()
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge(),
                TextColumn::make('items_count')
                    ->counts('items')
                    ->label('Jumlah Item'),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make()->databaseTransaction(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAssessmentInstruments::route('/'),
        ];
    }
}
