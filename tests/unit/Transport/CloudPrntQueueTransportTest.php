<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Transport;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\InMemoryPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Transport\CloudPrntQueueTransport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CloudPrntQueueTransportTest extends TestCase
{
    private const MAC = '00:11:62:aa:bb:cc';

    #[Test]
    public function itEnqueuesWrittenBytesAsAPrintJob(): void
    {
        $queue = new InMemoryPrintJobQueue();
        $transport = new CloudPrntQueueTransport($queue, self::MAC);

        $transport->write("\x1B\x1D\x61\x01receipt-bytes");

        $job = $queue->peek(self::MAC);
        $this->assertSame("\x1B\x1D\x61\x01receipt-bytes", $job?->payload);
        $this->assertSame(PrintJob::MEDIA_TYPE_STAR_PRNT, $job?->mediaType);
    }

    #[Test]
    public function itUsesTheConfiguredMediaType(): void
    {
        $queue = new InMemoryPrintJobQueue();
        $transport = new CloudPrntQueueTransport($queue, self::MAC, PrintJob::MEDIA_TYPE_TEXT);

        $transport->write('plain text');

        $this->assertSame(PrintJob::MEDIA_TYPE_TEXT, $queue->peek(self::MAC)?->mediaType);
    }

    #[Test]
    public function itQueuesEveryWriteAsASeparateJob(): void
    {
        $queue = new InMemoryPrintJobQueue();
        $transport = new CloudPrntQueueTransport($queue, self::MAC);

        $transport->write('job-1');
        $transport->write('job-2');

        $this->assertSame('job-1', $queue->peek(self::MAC)?->payload);
        $queue->remove(self::MAC, (string) $queue->peek(self::MAC)?->token);
        $this->assertSame('job-2', $queue->peek(self::MAC)?->payload);
    }
}
