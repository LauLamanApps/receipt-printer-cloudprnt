<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\InMemoryPrinterRepository;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterNotConfigured;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterTracker;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\ReceiptPrinterFactory;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\InMemoryPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Server\CloudPrntServer;
use LauLamanApps\ReceiptPrinter\Domain\Enum\PaperWidth;
use LauLamanApps\ReceiptPrinter\Domain\ReceiptBuilder;
use LauLamanApps\ReceiptPrinter\StarMicronics\PrinterModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PrinterIdentificationTest extends TestCase
{
    private const MAC = '00:11:62:aa:bb:cc';

    private InMemoryPrintJobQueue $queue;
    private InMemoryPrinterRepository $printers;
    private CloudPrntServer $server;

    protected function setUp(): void
    {
        $this->queue = new InMemoryPrintJobQueue();
        $this->printers = new InMemoryPrinterRepository();
        $this->server = new CloudPrntServer($this->queue, new PrinterTracker($this->printers));
    }

    /**
     * @param array<string, mixed> $answers
     *
     * @return list<string> the requests in the response
     */
    private function poll(array $answers = []): array
    {
        $clientAction = [];
        foreach ($answers as $request => $result) {
            $clientAction[] = ['request' => $request, 'result' => $result];
        }
        $response = $this->server->poll(PollRequest::fromArray(
            ['printerMAC' => self::MAC, 'clientAction' => $clientAction ?: null]
        ))->toArray();

        return array_column($response['clientAction'] ?? [], 'request');
    }

    private function printer(): CloudPrntPrinter
    {
        return $this->printers->findByMac(self::MAC) ?? self::fail('No printer');
    }

    #[Test]
    public function itAsksAnIdlePrinterOnceWhatItIs(): void
    {
        $this->assertSame(['ClientType', 'ClientVersion', 'Encodings', 'PageInfo'], $this->poll());
        $this->assertSame([], $this->poll(), 'not repeated while waiting for the answer');
        $this->assertTrue($this->printer()->needsIdentification(new \DateTimeImmutable('+61 minutes')));

        $this->assertSame([], $this->poll([
            'ClientType' => 'Star%20mC-Print2',
            'ClientVersion' => '1.2',
            'Encodings' => 'application/vnd.star.starprnt; image/vnd.star.png;mono_len=2400; text/plain',
            'PageInfo' => ['paperWidth' => '58', 'printWidth' => '48'],
        ]));

        $printer = $this->printer();
        $this->assertSame('Star mC-Print2', $printer->getClientType());
        $this->assertSame('1.2', $printer->getClientVersion());
        $this->assertSame(['application/vnd.star.starprnt', 'image/vnd.star.png', 'text/plain'], $printer->getMediaTypes());
        $this->assertSame(58.0, $printer->getPaperWidthMm());
        $this->assertSame(48.0, $printer->getPrintWidthMm());
        $this->assertFalse($printer->needsIdentification(new \DateTimeImmutable('+1 year')));

        $printer->requestIdentification();
        $this->assertNotSame([], $this->poll(), 'asks again on request');
    }

    #[Test]
    public function aWaitingJobIsServedBeforeAskingAnything(): void
    {
        $this->queue->enqueue(PrintJob::create(self::MAC, 'data'));

        $this->assertSame([], $this->poll());
        $this->assertTrue($this->printer()->needsIdentification());
    }

    #[Test]
    public function itIgnoresMalformedAnswers(): void
    {
        $this->poll(['ClientType' => ['x'], 'Encodings' => '', 'PageInfo' => 'not json', 'SetID' => 'ok']);

        $this->assertNull($this->printer()->getClientType());
        $this->assertNull($this->printer()->accepts('text/plain'));
        $this->assertNull($this->printer()->getPaperWidthMm());
    }

    #[Test]
    public function itPrintsToAnIdentifiedPrinter(): void
    {
        $this->poll([
            'ClientType' => 'Star mC-Print3',
            'Encodings' => 'application/vnd.star.starprnt',
            'PageInfo' => '{"paperWidth": "80"}',
        ]);
        $factory = new ReceiptPrinterFactory($this->queue);

        $this->assertSame(PrinterModel::MC_PRINT3, $factory->modelOf($this->printer()));
        $this->assertSame(PaperWidth::LARGE, $factory->paperOf($this->printer()));

        $factory->create($this->printer())->print(ReceiptBuilder::create()->text('Hello')->build());
        $this->assertStringContainsString('Hello', $this->queue->peek(self::MAC)?->payload ?? '');
    }

    #[Test]
    public function configuredValuesWinOverReportedOnes(): void
    {
        $this->poll(['ClientType' => 'Star mC-Print3', 'PageInfo' => ['paperWidth' => '80']]);
        $this->printer()->configure('mC-Print2', PaperWidth::SMALL);
        $factory = new ReceiptPrinterFactory($this->queue);

        $this->assertSame(PrinterModel::MC_PRINT2, $factory->modelOf($this->printer()));
        $this->assertSame(PaperWidth::SMALL, $factory->paperOf($this->printer()));
    }

    /** @param array<string, mixed> $answers */
    #[Test]
    #[DataProvider('unusablePrinters')]
    public function itExplainsWhyItCannotPrint(array $answers, string $message): void
    {
        $this->poll($answers);

        $this->expectException(PrinterNotConfigured::class);
        $this->expectExceptionMessage($message);
        (new ReceiptPrinterFactory($this->queue))->create($this->printer());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function unusablePrinters(): iterable
    {
        yield 'never identified' => [[], 'The model of printer 00:11:62:aa:bb:cc is unknown'];
        yield 'interface card' => [['ClientType' => 'Star Intelligent Interface HE01x/HE02x'], 'The model'];
        yield 'unknown paper' => [['ClientType' => 'Star mC-Print2'], 'The paper width'];
        yield 'paper the model does not take' => [
            ['ClientType' => 'Star mC-Print2', 'PageInfo' => ['paperWidth' => '80']],
            'not supported by printer model',
        ];
        yield 'no StarPRNT' => [
            ['ClientType' => 'Star mC-Print2', 'PageInfo' => ['paperWidth' => '58'], 'Encodings' => 'application/vnd.star.line'],
            'does not accept application/vnd.star.starprnt',
        ];
    }
}
