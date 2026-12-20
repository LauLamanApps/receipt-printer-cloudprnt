<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

/*
 * @deprecated since 1.4, use LauLamanApps\ReceiptPrinter\Domain\Enum\PrinterCondition
 * of laulamanapps/receipt-printer. This alias is removed in 2.0.
 */
class_alias(\LauLamanApps\ReceiptPrinter\Domain\Enum\PrinterCondition::class, PrinterCondition::class);

// Never runs: lets Composer find this file when it optimises the autoloader.
if (false) {
    enum PrinterCondition
    {
    }
}
