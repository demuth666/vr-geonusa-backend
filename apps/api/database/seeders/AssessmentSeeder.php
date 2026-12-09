<?php

namespace Database\Seeders;

use App\Domain\Research\Actions\SyncSpatialAssessmentInstruments;
use App\Domain\Research\Enums\AssessmentType;
use App\Domain\Research\Models\AssessmentInstrument;
use App\Domain\Research\Models\AssessmentItem;
use App\Domain\Research\Models\AssessmentOption;
use App\Domain\Research\Models\ResearchStudy;
use Illuminate\Database\Seeder;

class AssessmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $study = ResearchStudy::default();

        app(SyncSpatialAssessmentInstruments::class)->sync($study);

        $selfEfficacyInstrument = AssessmentInstrument::updateOrCreate(
            [
                'research_study_id' => $study->id,
                'type' => AssessmentType::SelfEfficacy->value,
            ],
            ['title' => 'Kuesioner Efikasi Diri Geometri Borobudur'],
        );

        $selfEfficacyItems = [
            [
                'prompt' => 'Saya yakin dapat mengenali bangun ruang pada struktur Borobudur.',
                'options' => [
                    ['text' => 'Tidak yakin', 'is_correct' => false],
                    ['text' => 'Cukup yakin', 'is_correct' => false],
                    ['text' => 'Sangat yakin', 'is_correct' => false],
                ],
            ],
            [
                'prompt' => 'Saya yakin dapat menjelaskan alasan bentuk geometri yang digunakan.',
                'options' => [
                    ['text' => 'Tidak yakin', 'is_correct' => false],
                    ['text' => 'Cukup yakin', 'is_correct' => false],
                    ['text' => 'Sangat yakin', 'is_correct' => false],
                ],
            ],
        ];

        foreach ($selfEfficacyItems as $itemPosition => $itemData) {
            $item = AssessmentItem::updateOrCreate(
                [
                    'assessment_instrument_id' => $selfEfficacyInstrument->id,
                    'position' => $itemPosition + 1,
                ],
                ['prompt' => $itemData['prompt']],
            );

            foreach ($itemData['options'] as $optionPosition => $optionData) {
                AssessmentOption::updateOrCreate(
                    [
                        'assessment_item_id' => $item->id,
                        'position' => $optionPosition + 1,
                    ],
                    $optionData,
                );
            }
        }
    }
}
