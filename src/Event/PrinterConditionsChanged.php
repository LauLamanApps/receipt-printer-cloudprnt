<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Event;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterCondition;

/**
 * The printer reports other conditions in its automatic status than on its
 * previous poll, e.g. the cover was opened or the paper is almost used up.
 */
final readonly class PrinterConditionsChanged
{
    /**
     * @param list<PrinterCondition> $previous
     * @param list<PrinterCondition> $conditions
     */
    public function __construct(
        public CloudPrntPrinter $printer,
        public array $previous,
        public array $conditions,
    ) {
    }
}
