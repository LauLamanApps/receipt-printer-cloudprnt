<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Server;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterTracker;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobConfirmation;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobResponse;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollResponse;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;

/**
 * Framework-agnostic Star CloudPRNT server.
 *
 * The client polls with an http POST (poll), downloads print data with a
 * GET (getJob) and confirms the print result with a DELETE (confirmJob).
 * Map your framework's request/response types onto these three calls.
 */
final readonly class CloudPrntServer
{
    public function __construct(
        private PrintJobQueueInterface $queue,
        private ?PrinterTracker $printerTracker = null,
    ) {
    }

    public function poll(PollRequest $request): PollResponse
    {
        if (!MacAddress::isValid($request->printerMac)) {
            return PollResponse::noJob();
        }

        // Before looking for work, so a listener can queue a job for a newly
        // detected printer that is served in this same poll.
        $printer = $this->printerTracker?->track($request);

        // While a job is printing the client will not start a new download,
        // so only announce work when the printer is idle.
        if ($request->printingInProgress) {
            return PollResponse::noJob();
        }

        $job = $this->queue->peek(MacAddress::normalize($request->printerMac));
        if ($job === null) {
            // Jobs go first; an idle printer has time to answer questions.
            return PollResponse::noJob(
                $printer === null ? [] : $this->printerTracker->identificationRequests($printer)
            );
        }

        return PollResponse::job($job->token, $job->mediaType);
    }

    public function getJob(JobRequest $request): ?JobResponse
    {
        $printerMac = MacAddress::normalize($request->printerMac);

        $token = $request->token ?: $this->queue->peek($printerMac)?->token;
        if ($token === null) {
            return null;
        }

        $job = $this->queue->markDownloaded($printerMac, $token);
        if ($job === null) {
            return null;
        }

        return new JobResponse($job->payload, $job->mediaType);
    }

    /**
     * Complete the confirmed job and return it (null when the job was no
     * longer queued). Listen to JobFailed, or inspect
     * $confirmation->isSuccess(), to re-queue or log failed prints.
     */
    public function confirmJob(JobConfirmation $confirmation): ?PrintJob
    {
        $printerMac = MacAddress::normalize($confirmation->printerMac);

        // Clients without job token support confirm the job they last downloaded.
        $token = $confirmation->token ?: $this->queue->peek($printerMac)?->token;
        if ($token === null) {
            return null;
        }

        return $this->queue->complete($printerMac, $token, $confirmation->isSuccess(), $confirmation->code);
    }
}
