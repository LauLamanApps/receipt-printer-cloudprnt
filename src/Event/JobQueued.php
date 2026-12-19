<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;

/**
 * A job was added to the queue.
 */
final readonly class JobQueued
{
    public function __construct(
        public PrintJob $job,
    ) {
    }
}
