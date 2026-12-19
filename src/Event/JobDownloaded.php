<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;

/**
 * The printer downloaded the job. Dispatched again when it re-downloads it.
 */
final readonly class JobDownloaded
{
    public function __construct(
        public PrintJob $job,
    ) {
    }
}
