<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterConditionsChanged;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterDetected;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterFinishedPrinting;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterIdentified;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterPolled;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterStartedPrinting;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterStatusChanged;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\ClientAction;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Stores what a printer reports on each poll and turns differences with the
 * previous poll into events. State is saved before any event is dispatched.
 */
final readonly class PrinterTracker
{
    public function __construct(
        private PrinterRepositoryInterface $printers,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    public function track(PollRequest $poll): CloudPrntPrinter
    {
        $printer = $this->printers->findByMac($poll->printerMac);
        $events = [];

        if ($printer === null) {
            $printer = new CloudPrntPrinter($poll);
            $wasPrinting = false;
            $previousConditions = [];
            $events[] = new PrinterDetected($printer);
        } else {
            $previousStatus = $printer->getStatusCode();
            $wasPrinting = $printer->isPrintingInProgress();
            $previousConditions = $printer->getConditions();
            $printer->recordPoll($poll);

            if ($previousStatus !== $printer->getStatusCode()) {
                $events[] = new PrinterStatusChanged($printer, $previousStatus, $printer->getStatusCode());
            }
        }

        if ($previousConditions !== $printer->getConditions()) {
            $events[] = new PrinterConditionsChanged($printer, $previousConditions, $printer->getConditions());
        }

        if (!$wasPrinting && $printer->isPrintingInProgress()) {
            $events[] = new PrinterStartedPrinting($printer);
        } elseif ($wasPrinting && !$printer->isPrintingInProgress()) {
            $events[] = new PrinterFinishedPrinting($printer);
        }

        $details = PrinterDetails::fromPoll($poll);
        if ($details !== null) {
            $printer->recordDetails($details);
            $events[] = new PrinterIdentified($printer);
        }

        $events[] = new PrinterPolled($printer, $poll);

        $this->printers->save($printer);

        foreach ($events as $event) {
            $this->dispatcher?->dispatch($event);
        }

        return $printer;
    }

    /**
     * The client actions to send along with a poll response, to find out what
     * kind of printer this is.
     *
     * @return list<array{request: string, options: string}>
     */
    public function identificationRequests(CloudPrntPrinter $printer): array
    {
        if (!$printer->needsIdentification()) {
            return [];
        }

        $printer->markIdentificationRequested();
        $this->printers->save($printer);

        return ClientAction::requests(...ClientAction::IDENTIFY);
    }
}
