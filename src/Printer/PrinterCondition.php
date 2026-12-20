<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

/** A condition that a Star printer reports in its automatic status (ASB). */
enum PrinterCondition: string
{
    case Offline = 'offline';
    case CoverOpen = 'cover_open';
    case PaperEmpty = 'paper_empty';
    /** The roll is almost empty; the printer still prints. */
    case PaperNearEnd = 'paper_near_end';
    case HeadOverheated = 'head_overheated';
    case CutterError = 'cutter_error';
    /** A mechanical error, or a head thermistor error on some models. */
    case MechanicalError = 'mechanical_error';
    /** The printer needs to be switched off and on again, or repaired. */
    case UnrecoverableError = 'unrecoverable_error';

    /** Whether the printer stops printing while the condition lasts. */
    public function stopsPrinting(): bool
    {
        return $this !== self::PaperNearEnd;
    }
}
