<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;

final readonly class PrintJob
{
    public const MEDIA_TYPE_STAR_PRNT = 'application/vnd.star.starprnt';
    public const MEDIA_TYPE_STAR_LINE = 'application/vnd.star.line';
    public const MEDIA_TYPE_TEXT = 'text/plain';
    public const MEDIA_TYPE_PNG = 'image/png';

    public string $printerMac;

    public function __construct(
        public string $token,
        string $printerMac,
        public string $payload,
        public string $mediaType = self::MEDIA_TYPE_STAR_PRNT,
    ) {
        $this->printerMac = MacAddress::normalize($printerMac);
    }

    public static function create(
        string $printerMac,
        string $payload,
        string $mediaType = self::MEDIA_TYPE_STAR_PRNT
    ): self {
        return new self(bin2hex(random_bytes(16)), $printerMac, $payload, $mediaType);
    }

    /** A new job with the same content, to enqueue after a failed print. */
    public function retry(): self
    {
        return self::create($this->printerMac, $this->payload, $this->mediaType);
    }
}
