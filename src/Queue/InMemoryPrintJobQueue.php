<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

final class InMemoryPrintJobQueue implements PrintJobQueueInterface
{
    /** @var array<string, list<PrintJob>> jobs per printer MAC, oldest first */
    private array $jobs = [];

    public function enqueue(PrintJob $job): void
    {
        $this->jobs[$job->printerMac][] = $job;
    }

    public function peek(string $printerMac): ?PrintJob
    {
        return $this->jobs[$printerMac][0] ?? null;
    }

    public function find(string $printerMac, string $token): ?PrintJob
    {
        foreach ($this->jobs[$printerMac] ?? [] as $job) {
            if ($job->token === $token) {
                return $job;
            }
        }

        return null;
    }

    public function markDownloaded(string $printerMac, string $token): ?PrintJob
    {
        return $this->find($printerMac, $token);
    }

    public function complete(string $printerMac, string $token, bool $success, string $resultCode): ?PrintJob
    {
        return $this->remove($printerMac, $token);
    }

    public function remove(string $printerMac, string $token): ?PrintJob
    {
        foreach ($this->jobs[$printerMac] ?? [] as $index => $job) {
            if ($job->token === $token) {
                unset($this->jobs[$printerMac][$index]);
                $this->jobs[$printerMac] = array_values($this->jobs[$printerMac]);

                return $job;
            }
        }

        return null;
    }
}
