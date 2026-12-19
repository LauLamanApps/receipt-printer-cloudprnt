<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * Names of the "client actions" a server can request in a poll response. The
 * client answers in the "clientAction" field of its next poll.
 */
final class ClientAction
{
    public const CLIENT_TYPE = 'ClientType';
    public const CLIENT_VERSION = 'ClientVersion';
    public const ENCODINGS = 'Encodings';
    public const PAGE_INFO = 'PageInfo';

    /** The actions that together identify a printer. */
    public const IDENTIFY = [self::CLIENT_TYPE, self::CLIENT_VERSION, self::ENCODINGS, self::PAGE_INFO];

    /** @return list<array{request: string, options: string}> */
    public static function requests(string ...$actions): array
    {
        return array_map(
            static fn (string $action): array => ['request' => $action, 'options' => ''],
            array_values($actions)
        );
    }
}
