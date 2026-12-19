<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;

/**
 * The printer reported that the job could not be printed. The job is not served
 * again; enqueue $job->retry() to print it after all.
 */
final readonly class JobFailed
{
    public function __construct(
        public PrintJob $job,
        public string $resultCode,
    ) {
    }
}
