<?php

namespace App\Modules\Printing\Actions;

use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;
use Illuminate\Validation\ValidationException;

/** Print again (F5 D6): a failed job goes back in the queue with fresh tries. */
final class PrintAgain
{
    /** @throws ValidationException */
    public function handle(PrintJob $job): PrintJob
    {
        if ($job->status !== PrintJobStatus::Failed) {
            throw ValidationException::withMessages(['job' => 'Only a failed print can be printed again.']);
        }

        $job->forceFill(['status' => PrintJobStatus::Queued, 'last_error' => null])->save();
        PrintDocumentJob::dispatch($job->getKey());

        return $job;
    }
}
