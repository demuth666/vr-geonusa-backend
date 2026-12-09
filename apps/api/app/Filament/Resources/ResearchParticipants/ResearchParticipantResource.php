<?php

namespace App\Filament\Resources\ResearchParticipants;

use App\Domain\Learning\Enums\LearningSessionPhase;
use App\Domain\Research\Enums\AssessmentType;
use App\Domain\Research\Models\AssessmentAttempt;
use App\Domain\Research\Models\AssessmentItem;
use App\Domain\Research\Models\ResearchParticipant;
use App\Domain\School\Models\School;
use App\Filament\Resources\ResearchParticipants\Pages\ManageResearchParticipants;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ResearchParticipantResource extends Resource
{
    protected static ?string $model = ResearchParticipant::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Penelitian';

    protected static ?string $modelLabel = 'Partisipan Penelitian';

    protected static ?string $pluralModelLabel = 'Partisipan Penelitian';

    protected static ?string $recordTitleAttribute = 'respondent_code';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'studentProfile.school',
                'latestLearningSession',
                'learningSessions.assessmentAttempts' => fn ($query) => $query
                    ->with(['instrument' => fn ($instrumentQuery) => $instrumentQuery->withCount('items')])
                    ->withCount([
                        'answers',
                        'answers as correct_answers_count' => fn (Builder $answerQuery): Builder => $answerQuery->where('is_correct', true),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('respondent_code')
                ->label('Kode Responden')
                ->placeholder('-'),
            TextEntry::make('studentProfile.name')
                ->label('Siswa')
                ->placeholder('—'),
            TextEntry::make('studentProfile.student_number')
                ->label('Nomor Siswa')
                ->placeholder('—'),
            TextEntry::make('studentProfile.school.name')
                ->label('Sekolah')
                ->placeholder('—'),
            TextEntry::make('latest_phase')
                ->label('Fase Sesi')
                ->badge()
                ->state(fn (ResearchParticipant $record): string => self::phaseLabel($record->latestLearningSession?->phase))
                ->color(fn (ResearchParticipant $record): string => self::phaseColor($record->latestLearningSession?->phase)),
            TextEntry::make('score_delta_detail')
                ->label('Selisih Skor (Posttest - Pretest)')
                ->badge()
                ->state(fn (ResearchParticipant $record): string => self::formatScoreDelta($record))
                ->color(fn (ResearchParticipant $record): string => self::scoreDeltaColor($record)),
            TextEntry::make('pretest_detail')
                ->label('Pretest')
                ->state(fn (ResearchParticipant $record): string => self::formatDetailedScoredAttempt(
                    $record->latestAttemptFor(AssessmentType::Pretest),
                )),
            TextEntry::make('posttest_detail')
                ->label('Posttest')
                ->state(fn (ResearchParticipant $record): string => self::formatDetailedScoredAttempt(
                    $record->latestAttemptFor(AssessmentType::Posttest),
                )),
            TextEntry::make('self_efficacy_detail')
                ->label('Self-Efficacy')
                ->state(fn (ResearchParticipant $record): string => self::formatDetailedSelfEfficacyAttempt(
                    $record->latestAttemptFor(AssessmentType::SelfEfficacy),
                ))
                ->columnSpanFull(),
            Tabs::make('Rincian Penilaian')
                ->columnSpanFull()
                ->tabs([
                    Tab::make('Pretest')
                        ->schema([
                            self::scoredAnswerRepeater('pretest_answer_details', AssessmentType::Pretest),
                        ]),
                    Tab::make('Posttest')
                        ->schema([
                            self::scoredAnswerRepeater('posttest_answer_details', AssessmentType::Posttest),
                        ]),
                    Tab::make('Self-Efficacy')
                        ->schema([
                            RepeatableEntry::make('self_efficacy_answer_details')
                                ->hiddenLabel()
                                ->state(fn (ResearchParticipant $record): array => self::answerDetails(
                                    $record->latestAttemptFor(AssessmentType::SelfEfficacy),
                                    isSelfEfficacy: true,
                                ))
                                ->placeholder('Belum mengisi Self-Efficacy')
                                ->table([
                                    TableColumn::make('No'),
                                    TableColumn::make('Pernyataan'),
                                    TableColumn::make('Respons Siswa'),
                                ])
                                ->schema([
                                    TextEntry::make('position'),
                                    TextEntry::make('prompt'),
                                    TextEntry::make('selected_option'),
                                ]),
                        ]),
                ]),
        ]);
    }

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
                TextColumn::make('studentProfile.school.name')
                    ->label('Sekolah')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('latest_phase')
                    ->label('Fase Sesi')
                    ->badge()
                    ->state(fn (ResearchParticipant $record): string => self::phaseLabel($record->latestLearningSession?->phase))
                    ->color(fn (ResearchParticipant $record): string => self::phaseColor($record->latestLearningSession?->phase)),
                TextColumn::make('pretest_summary')
                    ->label('Pretest')
                    ->badge()
                    ->state(fn (ResearchParticipant $record): string => self::formatScoredSummary(
                        $record->latestAttemptFor(AssessmentType::Pretest),
                    ))
                    ->color(fn (ResearchParticipant $record): string => self::attemptStatusColor(
                        $record->latestAttemptFor(AssessmentType::Pretest),
                    )),
                TextColumn::make('posttest_summary')
                    ->label('Posttest')
                    ->badge()
                    ->state(fn (ResearchParticipant $record): string => self::formatScoredSummary(
                        $record->latestAttemptFor(AssessmentType::Posttest),
                    ))
                    ->color(fn (ResearchParticipant $record): string => self::attemptStatusColor(
                        $record->latestAttemptFor(AssessmentType::Posttest),
                    )),
                TextColumn::make('score_delta')
                    ->label('Selisih')
                    ->badge()
                    ->state(fn (ResearchParticipant $record): string => self::formatScoreDelta($record))
                    ->color(fn (ResearchParticipant $record): string => self::scoreDeltaColor($record)),
                TextColumn::make('self_efficacy_summary')
                    ->label('Self-Efficacy')
                    ->badge()
                    ->state(fn (ResearchParticipant $record): string => self::formatSelfEfficacySummary(
                        $record->latestAttemptFor(AssessmentType::SelfEfficacy),
                    ))
                    ->color(fn (ResearchParticipant $record): string => self::attemptStatusColor(
                        $record->latestAttemptFor(AssessmentType::SelfEfficacy),
                    )),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('school_id')
                    ->label('Sekolah')
                    ->options(fn (): array => School::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas(
                            'studentProfile',
                            fn (Builder $profileQuery): Builder => $profileQuery->where('school_id', $data['value']),
                        )
                        : $query),
                SelectFilter::make('phase')
                    ->label('Fase Sesi')
                    ->options([
                        'not_started' => 'Belum mulai',
                        LearningSessionPhase::Pretest->value => 'Pretest',
                        LearningSessionPhase::Exploration->value => 'Eksplorasi',
                        LearningSessionPhase::Activities->value => 'Aktivitas',
                        LearningSessionPhase::Posttest->value => 'Posttest',
                        LearningSessionPhase::SelfEfficacy->value => 'Self-Efficacy',
                        LearningSessionPhase::Completed->value => 'Selesai',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        if ($value === 'not_started') {
                            return $query->whereDoesntHave('learningSessions');
                        }

                        return $query->whereHas(
                            'latestLearningSession',
                            fn (Builder $sessionQuery): Builder => $sessionQuery->where('phase', $value),
                        );
                    }),
                SelectFilter::make('assessment_status')
                    ->label('Kelengkapan Penilaian')
                    ->options([
                        'pretest_submitted' => 'Pretest Dikirim',
                        'posttest_submitted' => 'Posttest Dikirim',
                        'self_efficacy_submitted' => 'Self-Efficacy Dikirim',
                        'all_submitted' => 'Semua Penilaian Lengkap',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        $hasSubmitted = fn (Builder $builder, AssessmentType $type): Builder => $builder->whereHas(
                            'learningSessions.assessmentAttempts',
                            fn (Builder $attemptQuery): Builder => $attemptQuery
                                ->where('status', 'submitted')
                                ->whereHas(
                                    'instrument',
                                    fn (Builder $instrumentQuery): Builder => $instrumentQuery->where('type', $type->value),
                                ),
                        );

                        return match ($value) {
                            'pretest_submitted' => $hasSubmitted($query, AssessmentType::Pretest),
                            'posttest_submitted' => $hasSubmitted($query, AssessmentType::Posttest),
                            'self_efficacy_submitted' => $hasSubmitted($query, AssessmentType::SelfEfficacy),
                            'all_submitted' => $hasSubmitted(
                                $hasSubmitted(
                                    $hasSubmitted($query, AssessmentType::Pretest),
                                    AssessmentType::Posttest,
                                ),
                                AssessmentType::SelfEfficacy,
                            ),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->modalWidth(Width::FiveExtraLarge),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageResearchParticipants::route('/'),
        ];
    }

    private static function scoredAnswerRepeater(string $name, AssessmentType $type): RepeatableEntry
    {
        $emptyLabel = $type === AssessmentType::Pretest
            ? 'Belum mengerjakan Pretest'
            : 'Belum mengerjakan Posttest';

        return RepeatableEntry::make($name)
            ->hiddenLabel()
            ->state(fn (ResearchParticipant $record): array => self::answerDetails(
                $record->latestAttemptFor($type),
                isSelfEfficacy: false,
            ))
            ->placeholder($emptyLabel)
            ->table([
                TableColumn::make('No'),
                TableColumn::make('Pertanyaan'),
                TableColumn::make('Jawaban Siswa'),
                TableColumn::make('Hasil'),
                TableColumn::make('Kunci Jawaban'),
            ])
            ->schema([
                TextEntry::make('position'),
                TextEntry::make('prompt'),
                TextEntry::make('selected_option'),
                TextEntry::make('result')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Benar' => 'success',
                        'Salah' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('correct_option'),
            ]);
    }

    private static function phaseLabel(?LearningSessionPhase $phase): string
    {
        return match ($phase) {
            LearningSessionPhase::Pretest => 'Pretest',
            LearningSessionPhase::Exploration => 'Eksplorasi',
            LearningSessionPhase::Activities => 'Aktivitas',
            LearningSessionPhase::Posttest => 'Posttest',
            LearningSessionPhase::SelfEfficacy => 'Self-Efficacy',
            LearningSessionPhase::Completed => 'Selesai',
            null => 'Belum mulai',
        };
    }

    private static function phaseColor(?LearningSessionPhase $phase): string
    {
        return match ($phase) {
            LearningSessionPhase::Pretest, LearningSessionPhase::Posttest => 'info',
            LearningSessionPhase::Exploration, LearningSessionPhase::Activities => 'warning',
            LearningSessionPhase::SelfEfficacy => 'primary',
            LearningSessionPhase::Completed => 'success',
            null => 'gray',
        };
    }

    private static function attemptStatusColor(?AssessmentAttempt $attempt): string
    {
        if ($attempt === null) {
            return 'gray';
        }

        return match ($attempt->status) {
            'submitted' => 'success',
            'draft' => 'warning',
            default => 'gray',
        };
    }

    private static function formatScoredSummary(?AssessmentAttempt $attempt): string
    {
        if ($attempt === null) {
            return '—';
        }

        $totalItems = (int) ($attempt->instrument?->items_count ?? 0);

        if ($attempt->status === 'submitted' && $attempt->score !== null) {
            return sprintf('%d (%d/%d)', $attempt->score, (int) ($attempt->correct_answers_count ?? 0), $totalItems);
        }

        return sprintf('Draf (%d/%d)', (int) ($attempt->answers_count ?? 0), $totalItems);
    }

    private static function formatSelfEfficacySummary(?AssessmentAttempt $attempt): string
    {
        if ($attempt === null) {
            return '—';
        }

        $totalItems = (int) ($attempt->instrument?->items_count ?? 0);
        $answered = (int) ($attempt->answers_count ?? 0);

        return $attempt->status === 'submitted'
            ? sprintf('Dikirim (%d/%d)', $answered, $totalItems)
            : sprintf('Draf (%d/%d)', $answered, $totalItems);
    }

    private static function scoreDelta(ResearchParticipant $record): ?int
    {
        $pretest = $record->latestAttemptFor(AssessmentType::Pretest);
        $posttest = $record->latestAttemptFor(AssessmentType::Posttest);

        if (
            $pretest?->status !== 'submitted'
            || $posttest?->status !== 'submitted'
            || $pretest->score === null
            || $posttest->score === null
        ) {
            return null;
        }

        return $posttest->score - $pretest->score;
    }

    private static function formatScoreDelta(ResearchParticipant $record): string
    {
        $delta = self::scoreDelta($record);

        if ($delta === null) {
            return '—';
        }

        return $delta > 0 ? "+{$delta}" : (string) $delta;
    }

    private static function scoreDeltaColor(ResearchParticipant $record): string
    {
        $delta = self::scoreDelta($record);

        return match (true) {
            $delta === null => 'gray',
            $delta > 0 => 'success',
            $delta < 0 => 'danger',
            default => 'gray',
        };
    }

    private static function formatDetailedScoredAttempt(?AssessmentAttempt $attempt): string
    {
        if ($attempt === null) {
            return 'Belum mulai';
        }

        $totalItems = (int) ($attempt->instrument?->items_count ?? $attempt->instrument?->items()->count() ?? 0);

        if ($attempt->status === 'submitted' && $attempt->score !== null) {
            $correctCount = (int) ($attempt->correct_answers_count ?? $attempt->answers()->where('is_correct', true)->count());

            return sprintf('%d (%d / %d benar)', $attempt->score, $correctCount, $totalItems);
        }

        $answered = (int) ($attempt->answers_count ?? $attempt->answers()->count());

        return sprintf('Draf (%d / %d dijawab)', $answered, $totalItems);
    }

    private static function formatDetailedSelfEfficacyAttempt(?AssessmentAttempt $attempt): string
    {
        if ($attempt === null) {
            return 'Belum mulai';
        }

        $totalItems = (int) ($attempt->instrument?->items_count ?? $attempt->instrument?->items()->count() ?? 0);
        $answered = (int) ($attempt->answers_count ?? $attempt->answers()->count());

        if ($attempt->status === 'submitted') {
            return sprintf('Dikirim (%d / %d dijawab — tidak dinilai)', $answered, $totalItems);
        }

        return sprintf('Draf (%d / %d dijawab)', $answered, $totalItems);
    }

    /** @return list<array<string, mixed>> */
    private static function answerDetails(?AssessmentAttempt $attempt, bool $isSelfEfficacy): array
    {
        if ($attempt === null) {
            return [];
        }

        $attempt->loadMissing([
            'instrument.items.options',
            'answers.selectedOption',
        ]);

        $answersByItem = $attempt->answers->keyBy('assessment_item_id');
        $isSubmitted = $attempt->status === 'submitted';

        return ($attempt->instrument?->items ?? collect())
            ->map(function (AssessmentItem $item) use ($answersByItem, $isSelfEfficacy, $isSubmitted): array {
                $answer = $answersByItem->get($item->id);
                $correctOption = $isSelfEfficacy
                    ? null
                    : $item->options->firstWhere('is_correct', true);

                $result = match (true) {
                    ! $isSubmitted => 'Belum dinilai',
                    $answer === null => 'Belum dijawab',
                    $answer->is_correct === true => 'Benar',
                    default => 'Salah',
                };

                return [
                    'position' => $item->position,
                    'prompt' => $item->prompt,
                    'selected_option' => $answer?->selectedOption?->text ?? 'Belum dijawab',
                    'result' => $result,
                    'correct_option' => $correctOption?->text ?? '—',
                ];
            })
            ->values()
            ->all();
    }
}
