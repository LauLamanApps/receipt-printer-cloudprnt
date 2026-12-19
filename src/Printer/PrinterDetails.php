<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\ClientAction;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;

/**
 * What a printer answered to the ClientAction::IDENTIFY requests. A field is
 * null when the client did not (usably) answer that request.
 */
final readonly class PrinterDetails
{
    public function __construct(
        /** e.g. "Star mC-Print2" */
        public ?string $clientType = null,
        public ?string $clientVersion = null,
        /** @var list<string>|null lower case media types, without parameters */
        public ?array $mediaTypes = null,
        public ?float $paperWidthMm = null,
        public ?float $printWidthMm = null,
    ) {
    }

    /** Null when the poll holds no answer to any of the requests. */
    public static function fromPoll(PollRequest $poll): ?self
    {
        $results = [];
        foreach ($poll->clientAction as $action) {
            if (\is_array($action) && \is_string($action['request'] ?? null)) {
                $results[$action['request']] = $action['result'] ?? null;
            }
        }

        $page = $results[ClientAction::PAGE_INFO] ?? null;
        if (\is_string($page)) {
            $page = json_decode($page, true) ?? json_decode(rawurldecode($page), true);
        }
        $page = \is_array($page) ? $page : [];

        $details = new self(
            self::text($results[ClientAction::CLIENT_TYPE] ?? null),
            self::text($results[ClientAction::CLIENT_VERSION] ?? null),
            self::mediaTypes(self::text($results[ClientAction::ENCODINGS] ?? null)),
            self::millimetres($page['paperWidth'] ?? null),
            self::millimetres($page['printWidth'] ?? null),
        );

        return $details == new self() ? null : $details;
    }

    /** Clients percent-encode some values, like they do for the status code. */
    private static function text(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim(rawurldecode($value));

        return $value === '' ? null : $value;
    }

    /** @return list<string>|null */
    private static function mediaTypes(?string $encodings): ?array
    {
        // Parameters use the same separator ("image/vnd.star.png;mono_len=2400"),
        // so only keep the parts that look like a media type.
        $types = array_filter(
            array_map(trim(...), preg_split('/[;,]/', strtolower($encodings ?? '')) ?: []),
            static fn (string $part): bool => preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#D', $part) === 1
        );

        return $types === [] ? null : array_values(array_unique($types));
    }

    private static function millimetres(mixed $value): ?float
    {
        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }
}
