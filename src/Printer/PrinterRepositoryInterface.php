<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

interface PrinterRepositoryInterface
{
    public function findByMac(string $mac): ?CloudPrntPrinter;

    /** @return list<CloudPrntPrinter> */
    public function all(): array;

    public function save(CloudPrntPrinter $printer): void;
}
