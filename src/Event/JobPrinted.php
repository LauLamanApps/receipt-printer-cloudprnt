<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;

/**
 * The printer confirmed that the job was printed.
 */
final readonly class JobPrinted
{
    public function __construct(
        public PrintJob $job,
        public string $resultCode,
    ) {
    }
}
