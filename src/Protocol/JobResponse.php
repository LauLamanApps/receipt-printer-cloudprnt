<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * The print data returned to the client's job download GET.
 */
final readonly class JobResponse
{
    public function __construct(
        public string $payload,
        public string $mediaType,
    ) {
    }
}
