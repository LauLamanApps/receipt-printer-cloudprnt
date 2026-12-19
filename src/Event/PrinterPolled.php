<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;

/**
 * Dispatched on every poll, so every few seconds per printer: keep listeners cheap.
 */
final readonly class PrinterPolled
{
    public function __construct(
        public CloudPrntPrinter $printer,
        public PollRequest $request,
    ) {
    }
}
