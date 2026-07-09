<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

interface PrintJobQueueInterface
{
    public function enqueue(PrintJob $job): void;

    /**
     * The next job for the printer, without removing it. CloudPRNT clients
     * may re-download a job, so it must stay queued until confirmed.
     */
    public function peek(string $printerMac): ?PrintJob;

    public function find(string $printerMac, string $token): ?PrintJob;

    /**
     * Remove a confirmed job and return it, or null if it was not queued.
     */
    public function remove(string $printerMac, string $token): ?PrintJob;
}
