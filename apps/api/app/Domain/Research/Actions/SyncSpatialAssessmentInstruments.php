<?php

namespace App\Domain\Research\Actions;

use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\AssessmentItem;
use App\Domain\Research\Models\AssessmentOption;
use App\Domain\Research\Models\ResearchStudy;
use App\Domain\Research\Support\SpatialAssessmentReferenceData;
use Illuminate\Support\Facades\DB;

class SyncSpatialAssessmentInstruments
{
    /**
     * Idempotently upsert the 10-item Pretest and 10-item Posttest spatial
     * intelligence instruments for the target research study.
     *
     * @return array<string, int> Item counts keyed by instrument type
     */
    public function sync(?ResearchStudy $study = null): array
    {
        $study ??= ResearchStudy::default();
        $counts = [];

        DB::transaction(function () use ($study, &$counts): void {
            foreach (SpatialAssessmentReferenceData::instruments() as [$type, $title, $items]) {
                $instrument = AssessmentInstrument::updateOrCreate(
                    [
                        'research_study_id' => $study->id,
                        'type' => $type->value,
                    ],
                    ['title' => $title],
                );

                foreach ($items as $itemIndex => $itemData) {
                    $item = AssessmentItem::updateOrCreate(
                        [
                            'assessment_instrument_id' => $instrument->id,
                            'position' => $itemIndex + 1,
                        ],
                        [
                            'prompt' => $itemData['prompt'],
                            'photo_url' => $itemData['photo_url'],
                            'photo_caption' => $itemData['photo_caption'],
                            'diagram_url' => $itemData['diagram_url'],
                            'diagram_caption' => $itemData['diagram_caption'],
                        ],
                    );

                    // Clear existing correct flags first so updating which position
                    // is correct never violates assessment_options_one_correct_per_item.
                    AssessmentOption::query()
                        ->where('assessment_item_id', $item->id)
                        ->where('is_correct', true)
                        ->update(['is_correct' => false]);

                    foreach ($itemData['options'] as $optionIndex => $optionData) {
                        AssessmentOption::updateOrCreate(
                            [
                                'assessment_item_id' => $item->id,
                                'position' => $optionIndex + 1,
                            ],
                            [
                                'text' => $optionData['text'],
                                'image_url' => $optionData['image_url'],
                                'is_correct' => $optionData['is_correct'],
                            ],
                        );
                    }

                    AssessmentOption::query()
                        ->where('assessment_item_id', $item->id)
                        ->where('position', '>', count($itemData['options']))
                        ->whereDoesntHave('answers')
                        ->delete();
                }

                AssessmentItem::query()
                    ->where('assessment_instrument_id', $instrument->id)
                    ->where('position', '>', count($items))
                    ->whereDoesntHave('answers')
                    ->delete();

                $counts[$type->value] = count($items);
            }
        });

        return $counts;
    }
}
