<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;

/**
 * The printer reports it is idle, while it was printing on its previous poll.
 */
final readonly class PrinterFinishedPrinting
{
    public function __construct(
        public CloudPrntPrinter $printer,
    ) {
    }
}
