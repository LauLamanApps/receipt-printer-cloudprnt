<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\Domain\Enum\PaperWidth;
use LauLamanApps\ReceiptPrinter\Domain\Enum\PrinterCondition;
use LauLamanApps\ReceiptPrinter\StarMicronics\Status\AsbStatus;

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

    /** e.g. "Star mC-Print2" */
    private ?string $clientType = null;

    private ?string $clientVersion = null;

    /** Accepted print job media types, separated by semicolons. */
    private ?string $mediaTypes = null;

    private ?float $paperWidthMm = null;

    private ?float $printWidthMm = null;

    private ?\DateTimeImmutable $detailsRequestedAt = null;

    private ?\DateTimeImmutable $detailsReceivedAt = null;

    /** Set by the application, wins over the reported client type. */
    private ?string $model = null;

    /** Set by the application, wins over the reported paper width. */
    private ?int $configuredPaperWidthMm = null;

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

    public function recordDetails(PrinterDetails $details, \DateTimeImmutable $receivedAt = new \DateTimeImmutable()): void
    {
        $this->clientType = $details->clientType ?? $this->clientType;
        $this->clientVersion = $details->clientVersion ?? $this->clientVersion;
        $this->mediaTypes = $details->mediaTypes === null ? $this->mediaTypes : implode(';', $details->mediaTypes);
        $this->paperWidthMm = $details->paperWidthMm ?? $this->paperWidthMm;
        $this->printWidthMm = $details->printWidthMm ?? $this->printWidthMm;
        $this->detailsReceivedAt = $receivedAt;
    }

    /**
     * Whether the printer should be asked what it is. A client that does not
     * answer is asked again after an hour, as it may not support the question.
     */
    public function needsIdentification(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return $this->detailsReceivedAt === null
            && ($this->detailsRequestedAt === null || $now->getTimestamp() - $this->detailsRequestedAt->getTimestamp() >= 3600);
    }

    public function markIdentificationRequested(\DateTimeImmutable $requestedAt = new \DateTimeImmutable()): void
    {
        $this->detailsRequestedAt = $requestedAt;
    }

    /** Ask the printer again on its next poll, e.g. after changing its paper width. */
    public function requestIdentification(): void
    {
        $this->detailsRequestedAt = null;
        $this->detailsReceivedAt = null;
    }

    /**
     * Set the model (e.g. "mC-Print2") and paper width to print with. Null
     * uses what the printer reports.
     */
    public function configure(?string $model, ?PaperWidth $paperWidth): void
    {
        $this->model = $model;
        $this->configuredPaperWidthMm = $paperWidth?->getMM();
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

    /** The automatic status of the last poll; null when the printer sent none or one that cannot be read. */
    public function getAsbStatus(): ?AsbStatus
    {
        return AsbStatus::fromString($this->rawStatus);
    }

    /** @return list<PrinterCondition> what the printer reported on its last poll, e.g. cover open or paper near end */
    public function getConditions(): array
    {
        return $this->getAsbStatus()?->conditions() ?? [];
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

    public function getClientType(): ?string
    {
        return $this->clientType;
    }

    public function getClientVersion(): ?string
    {
        return $this->clientVersion;
    }

    /** @return list<string>|null null when the printer did not report them */
    public function getMediaTypes(): ?array
    {
        return $this->mediaTypes === null ? null : explode(';', $this->mediaTypes);
    }

    /** Null when the printer did not report its media types. */
    public function accepts(string $mediaType): ?bool
    {
        return $this->mediaTypes === null ? null : \in_array(strtolower($mediaType), $this->getMediaTypes() ?? [], true);
    }

    /** The paper width the printer reported. */
    public function getPaperWidthMm(): ?float
    {
        return $this->paperWidthMm;
    }

    public function getPrintWidthMm(): ?float
    {
        return $this->printWidthMm;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getConfiguredPaperWidthMm(): ?int
    {
        return $this->configuredPaperWidthMm;
    }
}
