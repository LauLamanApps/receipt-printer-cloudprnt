<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Transport;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use LauLamanApps\ReceiptPrinter\Domain\Contract\PrinterTransportInterface;

/**
 * A printer transport that enqueues the encoded receipt as a CloudPRNT job
 * instead of pushing it to the device. The printer downloads and prints the
 * job on its next poll.
 */
final readonly class CloudPrntQueueTransport implements PrinterTransportInterface
{
    public function __construct(
        private PrintJobQueueInterface $queue,
        private string $printerMac,
        private string $mediaType = PrintJob::MEDIA_TYPE_STAR_PRNT,
    ) {
    }

    public function write(string $data): void
    {
        $this->queue->enqueue(PrintJob::create($this->printerMac, $data, $this->mediaType));
    }
}
