<?php

namespace App\Filament\Resources\ResearchParticipants\Pages;

use App\Domain\Research\Actions\ExportResearchParticipantResults;
use App\Filament\Resources\ResearchParticipants\ResearchParticipantResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageResearchParticipants extends ManageRecords
{
    protected static string $resource = ResearchParticipantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_csv')
                ->label('Ekspor CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->authorize(fn (): bool => ResearchParticipantResource::canViewAny())
                ->action(function (): StreamedResponse {
                    $participants = $this->getFilteredTableQuery()
                        ->with([
                            'studentProfile.school',
                            'latestLearningSession',
                            'learningSessions.assessmentAttempts.instrument.items',
                            'learningSessions.assessmentAttempts.answers.selectedOption',
                        ])
                        ->orderBy('respondent_code')
                        ->get();

                    return app(ExportResearchParticipantResults::class)->toStreamedResponse($participants);
                }),
        ];
    }
}
