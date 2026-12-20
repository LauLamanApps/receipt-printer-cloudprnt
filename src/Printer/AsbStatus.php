<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

/**
 * The automatic status (ASB) that a Star printer sends in the "status" field of
 * a CloudPRNT poll, as hex bytes separated by spaces ("29 a 2 0 0 0 0 2 0 0 0 0").
 *
 * The bit layout is in the STAR Line Mode Command Specifications, 5.2.3
 * "Automatic Status": byte 1 and 2 are headers, byte 3 is the printer status,
 * byte 4 and 5 are error information, byte 6 is the paper sensor.
 */
final readonly class AsbStatus
{
    /** The bytes up to the paper sensor. */
    private const MIN_BYTES = 6;

    /** @var array<int, list<array{int, PrinterCondition}>> byte index => bit mask and condition, in report order */
    private const CONDITIONS = [
        2 => [[0x08, PrinterCondition::Offline], [0x40, PrinterCondition::Offline], [0x20, PrinterCondition::CoverOpen]],
        5 => [[0x08, PrinterCondition::PaperEmpty], [0x04, PrinterCondition::PaperNearEnd], [0x02, PrinterCondition::PaperNearEnd]],
        3 => [[0x40, PrinterCondition::HeadOverheated], [0x20, PrinterCondition::UnrecoverableError], [0x08, PrinterCondition::CutterError], [0x04, PrinterCondition::MechanicalError]],
    ];

    /** @param list<int> $bytes */
    private function __construct(
        private array $bytes,
    ) {
    }

    /** Null when the value is missing or is not an automatic status. */
    public static function fromString(?string $raw): ?self
    {
        $raw = trim((string) $raw);
        $parts = str_contains($raw, ' ') ? preg_split('/\s+/', $raw) : str_split($raw, 2);
        if (false === $parts || '' === $raw) {
            return null;
        }

        $bytes = [];
        foreach ($parts as $part) {
            if (!ctype_xdigit($part) || \strlen($part) > 2) {
                return null;
            }
            $bytes[] = (int) hexdec($part);
        }

        // Header 1 has bit 0 set and bit 4 clear; the bytes after it never have bit 0 set.
        if (\count($bytes) < self::MIN_BYTES || 0x01 !== ($bytes[0] & 0x11)) {
            return null;
        }

        return new self($bytes);
    }

    /** @return list<PrinterCondition> each condition once: printer state, paper, then errors */
    public function conditions(): array
    {
        $conditions = [];
        foreach (self::CONDITIONS as $index => $bits) {
            foreach ($bits as [$mask, $condition]) {
                if (0 !== ($this->bytes[$index] & $mask) && !\in_array($condition, $conditions, true)) {
                    $conditions[] = $condition;
                }
            }
        }

        return $conditions;
    }

    public function has(PrinterCondition $condition): bool
    {
        return \in_array($condition, $this->conditions(), true);
    }

    /**
     * The compulsion switch is the drawer sensor. Whether "closed" means that
     * the drawer is open depends on the drawer, so the raw state is given.
     */
    public function isCompulsionSwitchClosed(): bool
    {
        return 0 !== ($this->bytes[2] & 0x04);
    }

    /** @return list<int> */
    public function bytes(): array
    {
        return $this->bytes;
    }
}
