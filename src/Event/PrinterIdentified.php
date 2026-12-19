<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;

/**
 * A printer told the server its type, accepted media types or paper width.
 */
final readonly class PrinterIdentified
{
    public function __construct(
        public CloudPrntPrinter $printer,
    ) {
    }
}
