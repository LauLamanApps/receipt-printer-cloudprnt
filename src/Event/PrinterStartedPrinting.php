<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;

/**
 * The printer reports it is printing, while it was idle on its previous poll.
 * Short jobs can finish between two polls; use JobPrinted to follow jobs.
 */
final readonly class PrinterStartedPrinting
{
    public function __construct(
        public CloudPrntPrinter $printer,
    ) {
    }
}
