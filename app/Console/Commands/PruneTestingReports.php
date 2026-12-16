<?php

namespace App\Console\Commands;

use App\Reports\ReportPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes Testing PDF reports left in storage for their download (TestingReportController
 * stores them on S3 behind a 5-minute signed link). Anything older than an hour has long been
 * fetched or abandoned. Runs hourly; harmless when the folder is empty or absent.
 */
class PruneTestingReports extends Command
{
    protected $signature = 'testing:prune-reports';

    protected $description = 'Delete Testing PDF reports stored more than an hour ago';

    public function handle(): int
    {
        $disk = Storage::disk(config('filesystems.default'));
        $cutoff = now()->subHour()->getTimestamp();
        $deleted = 0;

        foreach ($disk->files(ReportPdf::STORAGE_DIRECTORY) as $path) {
            if ($disk->lastModified($path) <= $cutoff) {
                $disk->delete($path);
                $deleted++;
            }
        }

        $this->info(trans_choice(':count report deleted.|:count reports deleted.', $deleted));

        return self::SUCCESS;
    }
}
