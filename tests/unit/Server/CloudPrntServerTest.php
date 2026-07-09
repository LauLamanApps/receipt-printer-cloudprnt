<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Server;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobConfirmation;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\InMemoryPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Server\CloudPrntServer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CloudPrntServerTest extends TestCase
{
    private const MAC = '00:11:62:aa:bb:cc';

    private InMemoryPrintJobQueue $queue;
    private CloudPrntServer $server;

    protected function setUp(): void
    {
        $this->queue = new InMemoryPrintJobQueue();
        $this->server = new CloudPrntServer($this->queue);
    }

    #[Test]
    public function itAnnouncesNoJobWhenTheQueueIsEmpty(): void
    {
        $response = $this->server->poll(new PollRequest(self::MAC));

        $this->assertFalse($response->jobReady);
        $this->assertSame(['jobReady' => false], $response->toArray());
    }

    #[Test]
    public function itAnnouncesAQueuedJob(): void
    {
        $this->queue->enqueue(new PrintJob('token-1', self::MAC, "\x1B\x1D\x61\x01"));

        $response = $this->server->poll(new PollRequest(self::MAC));

        $this->assertTrue($response->jobReady);
        $this->assertSame(
            [
                'jobReady' => true,
                'mediaTypes' => [PrintJob::MEDIA_TYPE_STAR_PRNT],
                'jobToken' => 'token-1',
                'deleteMethod' => 'DELETE',
            ],
            $response->toArray()
        );
    }

    #[Test]
    public function itAnnouncesNoJobWhileThePrinterIsPrinting(): void
    {
        $this->queue->enqueue(PrintJob::create(self::MAC, 'data'));

        $response = $this->server->poll(new PollRequest(self::MAC, printingInProgress: true));

        $this->assertFalse($response->jobReady);
    }

    #[Test]
    public function itAnnouncesNoJobForAnEmptyMac(): void
    {
        $response = $this->server->poll(new PollRequest(''));

        $this->assertFalse($response->jobReady);
    }

    #[Test]
    public function itServesTheJobPayloadByToken(): void
    {
        $this->queue->enqueue(new PrintJob('token-1', self::MAC, 'payload-bytes'));

        $response = $this->server->getJob(new JobRequest(self::MAC, token: 'token-1'));

        $this->assertNotNull($response);
        $this->assertSame('payload-bytes', $response->payload);
        $this->assertSame(PrintJob::MEDIA_TYPE_STAR_PRNT, $response->mediaType);
    }

    #[Test]
    public function itServesTheOldestJobWhenNoTokenIsGiven(): void
    {
        $this->queue->enqueue(new PrintJob('token-1', self::MAC, 'first'));
        $this->queue->enqueue(new PrintJob('token-2', self::MAC, 'second'));

        $response = $this->server->getJob(new JobRequest(self::MAC));

        $this->assertSame('first', $response?->payload);
    }

    #[Test]
    public function itKeepsTheJobQueuedUntilConfirmed(): void
    {
        $this->queue->enqueue(new PrintJob('token-1', self::MAC, 'payload'));

        $this->server->getJob(new JobRequest(self::MAC, token: 'token-1'));

        // GET must have no side effects: re-downloading returns the same job
        $this->assertSame('payload', $this->server->getJob(new JobRequest(self::MAC, token: 'token-1'))?->payload);
    }

    #[Test]
    public function itReturnsNullForAnUnknownJob(): void
    {
        $this->assertNull($this->server->getJob(new JobRequest(self::MAC, token: 'nope')));
        $this->assertNull($this->server->getJob(new JobRequest(self::MAC)));
    }

    #[Test]
    public function itRemovesAJobOnConfirmation(): void
    {
        $this->queue->enqueue(new PrintJob('token-1', self::MAC, 'payload'));

        $removed = $this->server->confirmJob(new JobConfirmation(self::MAC, token: 'token-1', code: '200 OK'));

        $this->assertSame('token-1', $removed?->token);
        $this->assertNull($this->queue->peek(self::MAC));
    }

    #[Test]
    public function itConfirmsTheOldestJobWhenNoTokenIsGiven(): void
    {
        $this->queue->enqueue(new PrintJob('token-1', self::MAC, 'first'));
        $this->queue->enqueue(new PrintJob('token-2', self::MAC, 'second'));

        $this->server->confirmJob(new JobConfirmation(self::MAC));

        $this->assertSame('token-2', $this->queue->peek(self::MAC)?->token);
    }

    #[Test]
    public function itReturnsNullWhenConfirmingAnUnknownJob(): void
    {
        $this->assertNull($this->server->confirmJob(new JobConfirmation(self::MAC, token: 'nope')));
    }

    #[Test]
    public function itParsesAPollRequestFromClientJson(): void
    {
        $request = PollRequest::fromArray([
            'status' => '23 6 0 0 0 0 0 0 0 0 0',
            'printerMAC' => self::MAC,
            'statusCode' => '200%20OK',
            'printingInProgress' => true,
            'uniqueID' => 'till-1',
            'clientAction' => [['request' => 'ClientType', 'result' => 'mC-Print3']],
        ]);

        $this->assertSame(self::MAC, $request->printerMac);
        $this->assertSame('200 OK', $request->statusCode);
        $this->assertTrue($request->printingInProgress);
        $this->assertSame('till-1', $request->uniqueId);
        $this->assertCount(1, $request->clientAction);
    }

    #[Test]
    public function itDistinguishesSuccessAndFailureConfirmations(): void
    {
        $this->assertTrue((new JobConfirmation(self::MAC, code: '200 OK'))->isSuccess());
        $this->assertFalse((new JobConfirmation(self::MAC, code: '510 Print failed'))->isSuccess());
    }
}
