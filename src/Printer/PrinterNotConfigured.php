<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

/**
 * A printer's model or paper width is unknown, or its driver cannot serve it.
 */
final class PrinterNotConfigured extends \RuntimeException
{
}
