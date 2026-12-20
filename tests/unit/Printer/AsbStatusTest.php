<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\AsbStatus;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterCondition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AsbStatusTest extends TestCase
{
    /** What an mC-Print2 with firmware 3.82 sent while it was ready. */
    private const READY = '29 a 2 0 0 0 0 2 0 0 0 0';

    #[Test]
    public function itReadsAReadyPrinter(): void
    {
        $status = AsbStatus::fromString(self::READY) ?? self::fail('Not parsed');

        $this->assertSame([], $status->conditions());
        $this->assertFalse($status->isCompulsionSwitchClosed());
        $this->assertSame([0x29, 0x0A, 0x02, 0, 0, 0, 0, 0x02, 0, 0, 0, 0], $status->bytes());
    }

    /** @return iterable<string, array{string, list<PrinterCondition>}> */
    public static function conditions(): iterable
    {
        yield 'mC-Print2 opened, paper taken out (statusCode "420 Cover Open")' => ['29 a 2a 0 0 8 0 2 0 0 0 0', [PrinterCondition::Offline, PrinterCondition::CoverOpen, PrinterCondition::PaperEmpty]];
        yield 'cover open and offline' => ['29 a 2a 0 0 0 0 2 0 0 0 0', [PrinterCondition::Offline, PrinterCondition::CoverOpen]];
        yield 'paper empty' => ['29 a a 0 0 8 0 2 0 0 0 0', [PrinterCondition::Offline, PrinterCondition::PaperEmpty]];
        yield 'paper near end, inner sensor' => ['29 a 2 0 0 4 0 2 0 0 0 0', [PrinterCondition::PaperNearEnd]];
        yield 'paper near end, outer sensor' => ['29 a 2 0 0 2 0 2 0 0 0 0', [PrinterCondition::PaperNearEnd]];
        yield 'errors of the fourth byte' => ['29 a 2 6c 0 0 0 2 0 0 0 0', [PrinterCondition::HeadOverheated, PrinterCondition::UnrecoverableError, PrinterCondition::CutterError, PrinterCondition::MechanicalError]];
        yield 'offline by the switch' => ['29 a 42 0 0 0 0 2 0 0 0 0', [PrinterCondition::Offline]];
        yield 'zero-padded, without spaces' => ['290A2A0000000002', [PrinterCondition::Offline, PrinterCondition::CoverOpen]];
    }

    /** @param list<PrinterCondition> $expected */
    #[Test]
    #[DataProvider('conditions')]
    public function itReadsTheConditions(string $raw, array $expected): void
    {
        $status = AsbStatus::fromString($raw) ?? self::fail('Not parsed');

        $this->assertSame($expected, $status->conditions());
        foreach ($expected as $condition) {
            $this->assertTrue($status->has($condition));
        }
    }

    #[Test]
    public function itReadsTheCompulsionSwitch(): void
    {
        $this->assertTrue(AsbStatus::fromString('29 a 6 0 0 0 0 2 0 0 0 0')?->isCompulsionSwitchClosed());
    }

    /** @return iterable<string, array{?string}> */
    public static function unreadable(): iterable
    {
        yield 'nothing' => [null];
        yield 'empty' => [''];
        yield 'too short for the sensor byte' => ['29 a 2 0 0'];
        yield 'not a header' => ['2a a 2 0 0 0 0 2 0 0 0 0'];
        yield 'not hex' => ['29 a 2 0 0 zz 0 2'];
        yield 'a byte above 0xff' => ['29 a 2 0 0 100 0 2'];
    }

    #[Test]
    #[DataProvider('unreadable')]
    public function itIgnoresWhatItCannotRead(?string $raw): void
    {
        $this->assertNull(AsbStatus::fromString($raw));
    }
}
