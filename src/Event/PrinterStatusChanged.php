<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;

/**
 * The printer reports another status code than on its previous poll, e.g. from
 * "200 OK" to "410 Out of paper".
 */
final readonly class PrinterStatusChanged
{
    public function __construct(
        public CloudPrntPrinter $printer,
        public string $previousStatusCode,
        public string $statusCode,
    ) {
    }
}
