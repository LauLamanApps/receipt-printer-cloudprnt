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
     * Record that the printer downloaded the job. It stays queued until it is
     * completed. Returns null if the job was not queued.
     */
    public function markDownloaded(string $printerMac, string $token): ?PrintJob;

    /**
     * Take a job out of the queue because the printer reported its result.
     * Implementations may keep it as history, but must not serve it again.
     * Returns null if the job was not queued.
     */
    public function complete(string $printerMac, string $token, bool $success, string $resultCode): ?PrintJob;

    /**
     * Cancel a queued job and return it, or null if it was not queued.
     */
    public function remove(string $printerMac, string $token): ?PrintJob;
}
