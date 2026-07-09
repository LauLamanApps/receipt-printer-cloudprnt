<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;

/**
 * Doctrine row backing a queued CloudPRNT job. The auto-increment id
 * provides the FIFO order; the row is deleted once the printer confirms.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cloudprnt_print_job')]
#[ORM\UniqueConstraint(name: 'uniq_cloudprnt_job_token', columns: ['printer_mac', 'token'])]
#[ORM\Index(name: 'idx_cloudprnt_job_printer_mac', columns: ['printer_mac'])]
class DoctrinePrintJob
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'token', length: 64)]
    private string $token;

    #[ORM\Column(name: 'printer_mac', length: 32)]
    private string $printerMac;

    #[ORM\Column(name: 'media_type', length: 255)]
    private string $mediaType;

    /** @var string|resource */
    #[ORM\Column(name: 'payload', type: Types::BLOB)]
    private $payload;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public static function fromPrintJob(PrintJob $job): self
    {
        $entity = new self();
        $entity->token = $job->token;
        $entity->printerMac = $job->printerMac;
        $entity->mediaType = $job->mediaType;
        $entity->payload = $job->payload;
        $entity->createdAt = new \DateTimeImmutable();

        return $entity;
    }

    public function toPrintJob(): PrintJob
    {
        // Doctrine hydrates BLOB columns as streams on most platforms.
        $payload = \is_resource($this->payload)
            ? (string) stream_get_contents($this->payload)
            : $this->payload;

        return new PrintJob(
            token: $this->token,
            printerMac: $this->printerMac,
            payload: $payload,
            mediaType: $this->mediaType,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getPrinterMac(): string
    {
        return $this->printerMac;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
