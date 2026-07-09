<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * Query parameters of the client's job confirmation:
 * DELETE ?code=<result>&mac=<mac>&token=<job token>&uid=<id>
 */
final readonly class JobConfirmation
{
    public function __construct(
        public string $printerMac,
        public ?string $token = null,
        public string $code = '200 OK',
        public ?string $uniqueId = null,
    ) {
    }

    /**
     * Whether the client reported the job as printed successfully.
     */
    public function isSuccess(): bool
    {
        return str_starts_with(ltrim($this->code), '2');
    }
}
