<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * The JSON body a CloudPRNT client POSTs on every poll interval.
 *
 * See "Server polling (POST) - JSON request" in the Star CloudPRNT
 * Protocol Guide.
 */
final readonly class PollRequest
{
    public function __construct(
        public string $printerMac,
        public string $statusCode = '200 OK',
        public bool $printingInProgress = false,
        public ?string $status = null,
        public ?string $uniqueId = null,
        public ?string $jobToken = null,
        /** @var array<int, array<string, mixed>> */
        public array $clientAction = [],
    ) {
    }

    /** @param array<string, mixed> $data decoded JSON poll body */
    public static function fromArray(array $data): self
    {
        return new self(
            printerMac: (string) ($data['printerMAC'] ?? ''),
            statusCode: rawurldecode((string) ($data['statusCode'] ?? '200 OK')),
            printingInProgress: (bool) ($data['printingInProgress'] ?? false),
            status: isset($data['status']) ? (string) $data['status'] : null,
            uniqueId: isset($data['uniqueID']) ? (string) $data['uniqueID'] : null,
            jobToken: isset($data['jobToken']) ? (string) $data['jobToken'] : null,
            clientAction: (array) ($data['clientAction'] ?? []),
        );
    }
}
