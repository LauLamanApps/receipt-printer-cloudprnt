<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobDownloaded;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobFailed;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobPrinted;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobQueued;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Adds job events to any queue.
 */
final readonly class EventDispatchingPrintJobQueue implements PrintJobQueueInterface
{
    public function __construct(
        private PrintJobQueueInterface $queue,
        private ?EventDispatcherInterface $dispatcher,
    ) {
    }

    public function enqueue(PrintJob $job): void
    {
        $this->queue->enqueue($job);
        $this->dispatcher?->dispatch(new JobQueued($job));
    }

    public function peek(string $printerMac): ?PrintJob
    {
        return $this->queue->peek($printerMac);
    }

    public function find(string $printerMac, string $token): ?PrintJob
    {
        return $this->queue->find($printerMac, $token);
    }

    public function markDownloaded(string $printerMac, string $token): ?PrintJob
    {
        $job = $this->queue->markDownloaded($printerMac, $token);
        if ($job !== null) {
            $this->dispatcher?->dispatch(new JobDownloaded($job));
        }

        return $job;
    }

    public function complete(string $printerMac, string $token, bool $success, string $resultCode): ?PrintJob
    {
        $job = $this->queue->complete($printerMac, $token, $success, $resultCode);
        if ($job !== null) {
            $this->dispatcher?->dispatch(
                $success ? new JobPrinted($job, $resultCode) : new JobFailed($job, $resultCode)
            );
        }

        return $job;
    }

    public function remove(string $printerMac, string $token): ?PrintJob
    {
        return $this->queue->remove($printerMac, $token);
    }
}
