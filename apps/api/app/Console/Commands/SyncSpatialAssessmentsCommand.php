<?php

namespace App\Console\Commands;

use App\Domain\Research\Actions\SyncSpatialAssessmentInstruments;
use Illuminate\Console\Command;

class SyncSpatialAssessmentsCommand extends Command
{
    protected $signature = 'assessments:sync-spatial';

    protected $description = 'Sinkronisasi instrumen Pretest (10 soal) dan Posttest (10 soal) Kecerdasan Spasial';

    public function handle(SyncSpatialAssessmentInstruments $syncAction): int
    {
        $counts = $syncAction->sync();

        foreach ($counts as $type => $count) {
            $this->info("Synced {$type}: {$count} items.");
        }

        return self::SUCCESS;
    }
}
