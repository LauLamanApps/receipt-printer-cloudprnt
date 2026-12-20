<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\AsbStatus as DeprecatedAsbStatus;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterCondition as DeprecatedPrinterCondition;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\Domain\Enum\PrinterCondition;
use LauLamanApps\ReceiptPrinter\StarMicronics\Status\AsbStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The classes of 1.3 moved to receipt-printer and the Star driver in 1.4; code that names them keeps working. */
final class DeprecatedStatusClassesTest extends TestCase
{
    #[Test]
    public function theOldNamesAreTheMovedClasses(): void
    {
        $printer = new CloudPrntPrinter(new PollRequest('00:11:62:aa:bb:cc', status: '29 a 2a 0 0 8 0 2 0 0 0 0'));

        $this->assertInstanceOf(DeprecatedAsbStatus::class, $printer->getAsbStatus());
        $this->assertSame(AsbStatus::class, (new \ReflectionClass(DeprecatedAsbStatus::class))->getName());
        $this->assertSame(DeprecatedPrinterCondition::CoverOpen, PrinterCondition::CoverOpen);
        $this->assertSame([PrinterCondition::Offline, PrinterCondition::CoverOpen, PrinterCondition::PaperEmpty], $printer->getConditions());
    }
}
