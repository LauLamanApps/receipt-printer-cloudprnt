<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * Query parameters of the client's print job download:
 * GET ?uid=<id>&type=<media type>&mac=<mac>&token=<job token>
 */
final readonly class JobRequest
{
    public function __construct(
        public string $printerMac,
        public ?string $token = null,
        public ?string $type = null,
        public ?string $uniqueId = null,
    ) {
    }
}
