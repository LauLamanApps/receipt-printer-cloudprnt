<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Server;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobDownloaded;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobFailed;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobPrinted;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobQueued;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterConditionsChanged;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterDetected;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterFinishedPrinting;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterPolled;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterStartedPrinting;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterStatusChanged;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\InMemoryPrinterRepository;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterCondition;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterTracker;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobConfirmation;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\EventDispatchingPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\InMemoryPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Server\CloudPrntServer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

final class CloudPrntEventsTest extends TestCase implements EventDispatcherInterface
{
    private const MAC = '00:11:62:aa:bb:cc';

    /** @var list<object> */
    private array $events = [];

    /** @var array<class-string, callable> */
    private array $listeners = [];

    private EventDispatchingPrintJobQueue $queue;
    private InMemoryPrinterRepository $printers;
    private CloudPrntServer $server;

    protected function setUp(): void
    {
        $this->queue = new EventDispatchingPrintJobQueue(new InMemoryPrintJobQueue(), $this);
        $this->printers = new InMemoryPrinterRepository();
        $this->server = new CloudPrntServer($this->queue, new PrinterTracker($this->printers, $this));
    }

    public function dispatch(object $event): object
    {
        $this->events[] = $event;
        ($this->listeners[$event::class] ?? static fn () => null)($event);

        return $event;
    }

    /** @return list<class-string> the events since the previous call */
    private function dispatched(): array
    {
        $classes = array_map(static fn (object $event): string => $event::class, $this->events);
        $this->events = [];

        return $classes;
    }

    #[Test]
    public function itDetectsAPrinterOnlyOnItsFirstPoll(): void
    {
        $this->server->poll(new PollRequest(self::MAC));
        $this->assertSame([PrinterDetected::class, PrinterPolled::class], $this->dispatched());
        $this->assertSame(self::MAC, $this->printers->findByMac(self::MAC)?->getMac());

        $this->server->poll(new PollRequest(strtoupper(self::MAC)));
        $this->assertSame([PrinterPolled::class], $this->dispatched());
        $this->assertCount(1, $this->printers->all());
    }

    #[Test]
    public function itIgnoresPollsWithoutAValidMac(): void
    {
        $this->server->poll(new PollRequest(''));
        $this->server->poll(new PollRequest('not-a-mac'));

        $this->assertSame([], $this->dispatched());
        $this->assertSame([], $this->printers->all());
    }

    #[Test]
    public function itReportsStatusChanges(): void
    {
        $this->server->poll(new PollRequest(self::MAC));
        $this->dispatched();

        $this->server->poll(new PollRequest(self::MAC, statusCode: '410 Out of paper'));

        $event = $this->events[0];
        $this->assertInstanceOf(PrinterStatusChanged::class, $event);
        $this->assertSame('200 OK', $event->previousStatusCode);
        $this->assertSame('410 Out of paper', $event->statusCode);
        $this->assertFalse($event->printer->isReady());
    }

    #[Test]
    public function itReportsConditionChanges(): void
    {
        $ready = '29 a 2 0 0 0 0 2 0 0 0 0';
        $this->server->poll(new PollRequest(self::MAC, status: $ready));
        $this->assertSame([PrinterDetected::class, PrinterPolled::class], $this->dispatched());

        $this->server->poll(new PollRequest(self::MAC, statusCode: '420 Cover open', status: '29 a 2a 0 0 0 0 2 0 0 0 0'));
        $this->assertSame([PrinterStatusChanged::class, PrinterConditionsChanged::class, PrinterPolled::class], array_map(static fn (object $e): string => $e::class, $this->events));
        $event = $this->events[1];
        $this->assertInstanceOf(PrinterConditionsChanged::class, $event);
        $this->assertSame([], $event->previous);
        $this->assertSame([PrinterCondition::Offline, PrinterCondition::CoverOpen], $event->conditions);
        $this->assertSame([PrinterCondition::Offline, PrinterCondition::CoverOpen], $event->printer->getConditions());
        $this->dispatched();

        // The ETB counter in byte 8 changes after every job: that is no condition.
        $this->server->poll(new PollRequest(self::MAC, statusCode: '420 Cover open', status: '29 a 2a 0 0 0 0 4 0 0 0 0'));
        $this->assertSame([PrinterPolled::class], $this->dispatched());

        $this->server->poll(new PollRequest(self::MAC, status: $ready));
        $this->assertSame([PrinterStatusChanged::class, PrinterConditionsChanged::class, PrinterPolled::class], $this->dispatched());
    }

    #[Test]
    public function itReportsTheConditionsOfANewPrinter(): void
    {
        $this->server->poll(new PollRequest(self::MAC, status: '29 a 2 0 0 4 0 2 0 0 0 0'));

        $this->assertSame([PrinterDetected::class, PrinterConditionsChanged::class, PrinterPolled::class], $this->dispatched());
    }

    #[Test]
    public function itReportsPrintingTransitions(): void
    {
        $this->server->poll(new PollRequest(self::MAC));
        $this->dispatched();

        $this->server->poll(new PollRequest(self::MAC, printingInProgress: true));
        $this->assertSame([PrinterStartedPrinting::class, PrinterPolled::class], $this->dispatched());

        $this->server->poll(new PollRequest(self::MAC, printingInProgress: true));
        $this->assertSame([PrinterPolled::class], $this->dispatched());

        $this->server->poll(new PollRequest(self::MAC));
        $this->assertSame([PrinterFinishedPrinting::class, PrinterPolled::class], $this->dispatched());
    }

    #[Test]
    public function itReportsTheLifeOfAPrintedJob(): void
    {
        $job = PrintJob::create(self::MAC, 'payload');

        $this->queue->enqueue($job);
        $this->server->getJob(new JobRequest(self::MAC, $job->token));
        $this->server->confirmJob(new JobConfirmation(self::MAC, $job->token, '200 OK'));
        $this->server->confirmJob(new JobConfirmation(self::MAC, $job->token, '200 OK')); // repeated by the printer

        $this->assertSame([JobQueued::class, JobDownloaded::class, JobPrinted::class], $this->dispatched());
    }

    #[Test]
    public function itLetsAListenerRetryAFailedJob(): void
    {
        $this->listeners[JobFailed::class] = fn (JobFailed $event) => $this->queue->enqueue($event->job->retry());
        $job = PrintJob::create(self::MAC, 'payload');
        $this->queue->enqueue($job);

        $this->server->confirmJob(new JobConfirmation(self::MAC, $job->token, '520 Download timed out'));

        $this->assertSame([JobQueued::class, JobFailed::class, JobQueued::class], $this->dispatched());
        $retry = $this->queue->peek(self::MAC);
        $this->assertSame('payload', $retry?->payload);
        $this->assertNotSame($job->token, $retry?->token);
    }

    #[Test]
    public function itServesAJobQueuedWhileDetectingThePrinter(): void
    {
        $this->listeners[PrinterDetected::class] = fn (PrinterDetected $event) => $this->queue->enqueue(
            PrintJob::create($event->printer->getMac(), 'welcome')
        );

        $this->assertTrue($this->server->poll(new PollRequest(self::MAC))->jobReady);
    }

    #[Test]
    public function itMatchesJobsToPrintersRegardlessOfMacNotation(): void
    {
        $this->queue->enqueue(PrintJob::create('00-11-62-AA-BB-CC', 'dashes'));
        $this->queue->enqueue(PrintJob::create('001162AABBCC', 'bare'));

        $first = $this->server->poll(new PollRequest(self::MAC));
        $this->server->confirmJob(new JobConfirmation(self::MAC, $first->jobToken));

        $this->assertSame('bare', $this->queue->peek(self::MAC)?->payload);
    }
}
