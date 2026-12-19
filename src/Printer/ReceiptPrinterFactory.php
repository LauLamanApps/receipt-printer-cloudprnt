<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Printer;

use LauLamanApps\ReceiptPrinter\Application\Printer;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Transport\CloudPrntQueueTransport;
use LauLamanApps\ReceiptPrinter\Domain\Contract\PrinterDriverInterface;
use LauLamanApps\ReceiptPrinter\Domain\Enum\PaperWidth;
use LauLamanApps\ReceiptPrinter\StarMicronics\Driver\PrinterDriverFactory;
use LauLamanApps\ReceiptPrinter\StarMicronics\PrinterModel;
use LauLamanApps\ReceiptPrinter\StarMicronics\PrinterSettingsFactory;

/**
 * Turns a printer that polls the server into one you can print receipts to.
 *
 * The model and paper width set with CloudPrntPrinter::configure() win over
 * what the printer reported about itself.
 */
final readonly class ReceiptPrinterFactory
{
    private PrinterDriverInterface $driver;

    public function __construct(
        private PrintJobQueueInterface $queue,
        ?PrinterDriverInterface $driver = null,
        private PrinterSettingsFactory $settingsFactory = new PrinterSettingsFactory(),
    ) {
        $this->driver = $driver ?? (new PrinterDriverFactory())->create();
    }

    /** @throws PrinterNotConfigured when it is unknown how to print to this printer */
    public function create(CloudPrntPrinter $printer): Printer
    {
        $model = $this->modelOf($printer) ?? throw new PrinterNotConfigured(sprintf(
            'The model of printer %s is unknown (it reports "%s"). Set it with CloudPrntPrinter::configure().',
            $printer->getMac(),
            $printer->getClientType() ?? 'nothing'
        ));
        $paper = $this->paperOf($printer) ?? throw new PrinterNotConfigured(sprintf(
            'The paper width of printer %s is unknown (it reports "%s" mm). Set it with CloudPrntPrinter::configure().',
            $printer->getMac(),
            $printer->getPaperWidthMm() ?? 'unknown'
        ));

        if ($printer->accepts(PrintJob::MEDIA_TYPE_STAR_PRNT) === false) {
            throw new PrinterNotConfigured(sprintf(
                'Printer %s does not accept %s, the only format the driver produces. It accepts: %s.',
                $printer->getMac(),
                PrintJob::MEDIA_TYPE_STAR_PRNT,
                implode(', ', $printer->getMediaTypes() ?? [])
            ));
        }

        try {
            $settings = $this->settingsFactory->create($model, $paper);
        } catch (\RuntimeException $e) {
            throw new PrinterNotConfigured($e->getMessage(), previous: $e);
        }

        return new Printer($settings, $this->driver, new CloudPrntQueueTransport($this->queue, $printer->getMac()));
    }

    /** The configured model, else the reported one; null when neither is supported. */
    public function modelOf(CloudPrntPrinter $printer): ?PrinterModel
    {
        if ($printer->getModel() !== null) {
            return PrinterModel::tryFrom($printer->getModel());
        }

        // "Star mC-Print2" => "mC-Print2"
        return PrinterModel::tryFrom(preg_replace('/^Star\s+/i', '', $printer->getClientType() ?? ''));
    }

    /** The configured paper width, else the reported one; null when neither is supported. */
    public function paperOf(CloudPrntPrinter $printer): ?PaperWidth
    {
        $millimetres = $printer->getConfiguredPaperWidthMm() ?? $printer->getPaperWidthMm();

        foreach (PaperWidth::cases() as $paper) {
            if ($millimetres !== null && abs($millimetres - $paper->getMM()) < 1) {
                return $paper;
            }
        }

        return null;
    }
}
