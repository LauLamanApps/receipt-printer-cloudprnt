<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

final readonly class PrintJob
{
    public const MEDIA_TYPE_STAR_PRNT = 'application/vnd.star.starprnt';
    public const MEDIA_TYPE_STAR_LINE = 'application/vnd.star.line';
    public const MEDIA_TYPE_TEXT = 'text/plain';
    public const MEDIA_TYPE_PNG = 'image/png';

    public function __construct(
        public string $token,
        public string $printerMac,
        public string $payload,
        public string $mediaType = self::MEDIA_TYPE_STAR_PRNT,
    ) {
    }

    public static function create(
        string $printerMac,
        string $payload,
        string $mediaType = self::MEDIA_TYPE_STAR_PRNT
    ): self {
        return new self(bin2hex(random_bytes(16)), $printerMac, $payload, $mediaType);
    }
}
