<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Server;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobConfirmation;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\JobResponse;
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
    ) {
    }

    public function poll(PollRequest $request): PollResponse
    {
        if ($request->printerMac === '') {
            return PollResponse::noJob();
        }

        // While a job is printing the client will not start a new download,
        // so only announce work when the printer is idle.
        if ($request->printingInProgress) {
            return PollResponse::noJob();
        }

        $job = $this->queue->peek($request->printerMac);
        if ($job === null) {
            return PollResponse::noJob();
        }

        return PollResponse::job($job->token, $job->mediaType);
    }

    public function getJob(JobRequest $request): ?JobResponse
    {
        $job = $this->findJob($request->printerMac, $request->token);
        if ($job === null) {
            return null;
        }

        return new JobResponse($job->payload, $job->mediaType);
    }

    /**
     * Remove the confirmed job from the queue and return it (null when the
     * job was no longer queued). Inspect $confirmation->isSuccess() if you
     * want to re-queue or log failed prints.
     */
    public function confirmJob(JobConfirmation $confirmation): ?PrintJob
    {
        if ($confirmation->token !== null) {
            return $this->queue->remove($confirmation->printerMac, $confirmation->token);
        }

        // Clients without job token support confirm the job they last downloaded.
        $job = $this->queue->peek($confirmation->printerMac);
        if ($job === null) {
            return null;
        }

        return $this->queue->remove($confirmation->printerMac, $job->token);
    }

    private function findJob(string $printerMac, ?string $token): ?PrintJob
    {
        if ($token !== null && $token !== '') {
            return $this->queue->find($printerMac, $token);
        }

        return $this->queue->peek($printerMac);
    }
}
