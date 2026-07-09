<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\Doctrine\DoctrinePrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\Doctrine\DoctrinePrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\FilesystemPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\InMemoryPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PrintJobQueueTest extends TestCase
{
    private const MAC = '00:11:62:aa:bb:cc';

    private static string $tempDir;

    public static function setUpBeforeClass(): void
    {
        self::$tempDir = sys_get_temp_dir() . '/cloudprnt-queue-test-' . getmypid();
    }

    protected function tearDown(): void
    {
        if (is_dir(self::$tempDir)) {
            foreach (new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::$tempDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            ) as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir(self::$tempDir);
        }
    }

    /** @return array<string, list<callable(): PrintJobQueueInterface>> */
    public static function queueProvider(): array
    {
        return [
            'in-memory' => [fn (): PrintJobQueueInterface => new InMemoryPrintJobQueue()],
            'filesystem' => [fn (): PrintJobQueueInterface => new FilesystemPrintJobQueue(self::$tempDir)],
            'doctrine' => [fn (): PrintJobQueueInterface => new DoctrinePrintJobQueue(self::createEntityManager())],
        ];
    }

    private static function createEntityManager(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfiguration(
            [\dirname((new \ReflectionClass(DoctrinePrintJob::class))->getFileName())],
            isDevMode: true,
        );

        $connection = DriverManager::getConnection(
            ['driver' => 'pdo_sqlite', 'memory' => true],
            $config
        );

        $entityManager = new EntityManager($connection, $config);
        (new SchemaTool($entityManager))->createSchema([
            $entityManager->getClassMetadata(DoctrinePrintJob::class),
        ]);

        return $entityManager;
    }

    #[Test]
    #[DataProvider('queueProvider')]
    public function itServesJobsInFifoOrderPerPrinter(callable $createQueue): void
    {
        $queue = $createQueue();

        $queue->enqueue(new PrintJob('token-1', self::MAC, 'first'));
        usleep(1000); // the filesystem queue orders by enqueue time
        $queue->enqueue(new PrintJob('token-2', self::MAC, 'second'));
        $queue->enqueue(new PrintJob('token-3', 'ff:ff:ff:ff:ff:ff', 'other printer'));

        $this->assertSame('token-1', $queue->peek(self::MAC)?->token);

        $queue->remove(self::MAC, 'token-1');

        $this->assertSame('token-2', $queue->peek(self::MAC)?->token);
        $this->assertSame('token-3', $queue->peek('ff:ff:ff:ff:ff:ff')?->token);
    }

    #[Test]
    #[DataProvider('queueProvider')]
    public function itFindsJobsByToken(callable $createQueue): void
    {
        $queue = $createQueue();

        $queue->enqueue(new PrintJob('token-1', self::MAC, 'first'));
        usleep(1000);
        $queue->enqueue(new PrintJob('token-2', self::MAC, 'second', PrintJob::MEDIA_TYPE_TEXT));

        $found = $queue->find(self::MAC, 'token-2');

        $this->assertSame('second', $found?->payload);
        $this->assertSame(PrintJob::MEDIA_TYPE_TEXT, $found?->mediaType);
        $this->assertNull($queue->find(self::MAC, 'missing'));
        $this->assertNull($queue->find('ff:ff:ff:ff:ff:ff', 'token-1'));
    }

    #[Test]
    #[DataProvider('queueProvider')]
    public function itReturnsTheRemovedJobOnceAndNullAfterwards(callable $createQueue): void
    {
        $queue = $createQueue();

        $queue->enqueue(new PrintJob('token-1', self::MAC, 'payload'));

        $this->assertSame('payload', $queue->remove(self::MAC, 'token-1')?->payload);
        $this->assertNull($queue->remove(self::MAC, 'token-1'));
    }

    #[Test]
    public function itPersistsBinaryPayloadsOnTheFilesystem(): void
    {
        $queue = new FilesystemPrintJobQueue(self::$tempDir);
        $binary = "\x1B\x1D\x53\x01\x00\xFF\x80\x7F";

        $queue->enqueue(new PrintJob('token-1', self::MAC, $binary));

        $reloaded = new FilesystemPrintJobQueue(self::$tempDir);
        $this->assertSame($binary, $reloaded->peek(self::MAC)?->payload);
    }

    #[Test]
    public function itPersistsBinaryPayloadsInTheDatabase(): void
    {
        $entityManager = self::createEntityManager();
        $queue = new DoctrinePrintJobQueue($entityManager);
        $binary = "\x1B\x1D\x53\x01\x00\xFF\x80\x7F";

        $queue->enqueue(new PrintJob('token-1', self::MAC, $binary));

        // Drop the identity map so the payload is re-hydrated from the
        // database (as a stream on most platforms).
        $entityManager->clear();

        $this->assertSame($binary, $queue->peek(self::MAC)?->payload);
        $entityManager->clear();
        $this->assertSame($binary, $queue->find(self::MAC, 'token-1')?->payload);
    }

    #[Test]
    public function itGeneratesUniqueTokens(): void
    {
        $a = PrintJob::create(self::MAC, 'x');
        $b = PrintJob::create(self::MAC, 'x');

        $this->assertNotSame($a->token, $b->token);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $a->token);
    }
}
