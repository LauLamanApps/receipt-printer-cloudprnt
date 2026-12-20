<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

/*
 * @deprecated since 1.4, use LauLamanApps\ReceiptPrinter\StarMicronics\Status\AsbStatus
 * of laulamanapps/receipt-printer-driver-star-micronics. This alias is removed in 2.0.
 */
class_alias(\LauLamanApps\ReceiptPrinter\StarMicronics\Status\AsbStatus::class, AsbStatus::class);

// Never runs: lets Composer find this file when it optimises the autoloader.
if (false) {
    class AsbStatus
    {
    }
}
