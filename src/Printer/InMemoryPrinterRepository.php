<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;

final class InMemoryPrinterRepository implements PrinterRepositoryInterface
{
    /** @var array<string, CloudPrntPrinter> */
    private array $printers = [];

    public function findByMac(string $mac): ?CloudPrntPrinter
    {
        return $this->printers[MacAddress::normalize($mac)] ?? null;
    }

    public function all(): array
    {
        return array_values($this->printers);
    }

    public function save(CloudPrntPrinter $printer): void
    {
        $this->printers[$printer->getMac()] = $printer;
    }
}
