<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;

/**
 * Database-backed CloudPRNT job queue. Jobs are served oldest-first per
 * printer and deleted once the printer confirms the print result.
 */
final readonly class DoctrinePrintJobQueue implements PrintJobQueueInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function enqueue(PrintJob $job): void
    {
        $this->entityManager->persist(DoctrinePrintJob::fromPrintJob($job));
        $this->entityManager->flush();
    }

    public function peek(string $printerMac): ?PrintJob
    {
        $entity = $this->entityManager->createQueryBuilder()
            ->select('job')
            ->from(DoctrinePrintJob::class, 'job')
            ->where('job.printerMac = :mac')
            ->setParameter('mac', $printerMac)
            ->orderBy('job.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $entity?->toPrintJob();
    }

    public function find(string $printerMac, string $token): ?PrintJob
    {
        return $this->findEntity($printerMac, $token)?->toPrintJob();
    }

    public function remove(string $printerMac, string $token): ?PrintJob
    {
        $entity = $this->findEntity($printerMac, $token);
        if ($entity === null) {
            return null;
        }

        $job = $entity->toPrintJob();

        $this->entityManager->remove($entity);
        $this->entityManager->flush();

        return $job;
    }

    private function findEntity(string $printerMac, string $token): ?DoctrinePrintJob
    {
        return $this->entityManager->getRepository(DoctrinePrintJob::class)->findOneBy([
            'printerMac' => $printerMac,
            'token' => $token,
        ]);
    }
}
