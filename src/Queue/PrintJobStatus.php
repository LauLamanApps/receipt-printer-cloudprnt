<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

enum PrintJobStatus: string
{
    case QUEUED = 'queued';
    case DOWNLOADED = 'downloaded';
    case PRINTED = 'printed';
    case FAILED = 'failed';

    /** @return list<self> statuses of jobs the printer still has to confirm */
    public static function open(): array
    {
        return [self::QUEUED, self::DOWNLOADED];
    }
}
