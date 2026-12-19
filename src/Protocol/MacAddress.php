<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * Printers report their MAC in lower case with colons, while people copy it
 * from labels and network tools in any notation. Everything is compared in the
 * printer's own notation, otherwise a job is queued for a MAC nobody polls.
 */
final class MacAddress
{
    public static function normalize(string $mac): string
    {
        $mac = strtolower(str_replace('-', ':', trim($mac)));

        if (preg_match('/^[0-9a-f]{12}$/', $mac) === 1) {
            return implode(':', str_split($mac, 2));
        }

        return $mac;
    }

    public static function isValid(string $mac): bool
    {
        return preg_match('/^[0-9a-f]{2}(:[0-9a-f]{2}){5}$/D', self::normalize($mac)) === 1;
    }
}
