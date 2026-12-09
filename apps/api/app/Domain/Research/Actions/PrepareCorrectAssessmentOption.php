<?php

namespace App\Domain\Research\Actions;

use App\Domain\Research\Models\AssessmentItem;
use App\Domain\Research\Models\AssessmentOption;

class PrepareCorrectAssessmentOption
{
    public function execute(
        AssessmentItem $item,
        bool $willBeCorrect,
        ?AssessmentOption $currentOption = null,
    ): void {
        if (! $willBeCorrect || $currentOption?->is_correct) {
            return;
        }

        $item->options()
            ->when(
                $currentOption,
                fn ($query) => $query->whereKeyNot($currentOption->id),
            )
            ->update(['is_correct' => false]);
    }
}
