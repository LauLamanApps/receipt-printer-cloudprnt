<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;

/**
 * A printer that was not known yet polled the server for the first time.
 */
final readonly class PrinterDetected
{
    public function __construct(
        public CloudPrntPrinter $printer,
    ) {
    }
}
