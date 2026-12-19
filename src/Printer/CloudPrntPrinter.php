<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;

/**
 * A printer that has polled the CloudPRNT server, with the state it reported
 * on its last poll. Storage is up to the PrinterRepositoryInterface in use.
 */
class CloudPrntPrinter
{
    private string $mac;

    /** Label given by the application; printers do not report one. */
    private ?string $name = null;

    /** The optional "uniqueID" configured in the printer. */
    private ?string $uniqueId = null;

    /** e.g. "200 OK" or "410 Out of paper" */
    private string $statusCode;

    /** Raw Star ASB status bytes. */
    private ?string $rawStatus = null;

    private bool $printingInProgress = false;

    private \DateTimeImmutable $firstSeenAt;

    private \DateTimeImmutable $lastSeenAt;

    public function __construct(PollRequest $firstPoll, \DateTimeImmutable $seenAt = new \DateTimeImmutable())
    {
        $this->mac = MacAddress::normalize($firstPoll->printerMac);
        $this->firstSeenAt = $seenAt;
        $this->recordPoll($firstPoll, $seenAt);
    }

    public function recordPoll(PollRequest $poll, \DateTimeImmutable $seenAt = new \DateTimeImmutable()): void
    {
        $this->statusCode = $poll->statusCode;
        $this->rawStatus = $poll->status;
        $this->uniqueId = $poll->uniqueId;
        $this->printingInProgress = $poll->printingInProgress;
        $this->lastSeenAt = $seenAt;
    }

    public function rename(?string $name): void
    {
        $this->name = $name;
    }

    /** Whether the printer reported a 2xx status on its last poll. */
    public function isReady(): bool
    {
        return str_starts_with(ltrim($this->statusCode), '2');
    }

    /**
     * Whether the printer has polled recently. Choose a threshold of a few
     * times the poll interval configured in the printer.
     */
    public function isOnline(int $thresholdSeconds = 60, \DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return $now->getTimestamp() - $this->lastSeenAt->getTimestamp() <= $thresholdSeconds;
    }

    public function getMac(): string
    {
        return $this->mac;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getUniqueId(): ?string
    {
        return $this->uniqueId;
    }

    public function getStatusCode(): string
    {
        return $this->statusCode;
    }

    public function getRawStatus(): ?string
    {
        return $this->rawStatus;
    }

    public function isPrintingInProgress(): bool
    {
        return $this->printingInProgress;
    }

    public function getFirstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }

    public function getLastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }
}
