<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Queue;

/**
 * Stores one JSON file per job. Jobs are ordered by filename, which is
 * prefixed with the enqueue time, so the oldest job is served first.
 */
final readonly class FilesystemPrintJobQueue implements PrintJobQueueInterface
{
    public function __construct(
        private string $directory,
    ) {
    }

    public function enqueue(PrintJob $job): void
    {
        $dir = $this->printerDirectory($job->printerMac);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create CloudPRNT queue directory: {$dir}");
        }

        if (preg_match('/^[A-Za-z0-9_-]+$/', $job->token) !== 1) {
            throw new \InvalidArgumentException(
                'CloudPRNT job tokens may only contain letters, digits, "-" and "_".'
            );
        }

        $file = sprintf('%s/%.6F.%s.json', $dir, microtime(true), $job->token);

        $written = @file_put_contents($file, json_encode([
            'token' => $job->token,
            'printerMac' => $job->printerMac,
            'mediaType' => $job->mediaType,
            'payload' => base64_encode($job->payload),
        ], JSON_THROW_ON_ERROR), LOCK_EX);

        if ($written === false) {
            throw new \RuntimeException("Unable to write CloudPRNT job file: {$file}");
        }
    }

    public function peek(string $printerMac): ?PrintJob
    {
        $files = $this->jobFiles($printerMac);

        return $files === [] ? null : $this->read($files[0]);
    }

    public function find(string $printerMac, string $token): ?PrintJob
    {
        $file = $this->fileForToken($printerMac, $token);

        return $file === null ? null : $this->read($file);
    }

    public function markDownloaded(string $printerMac, string $token): ?PrintJob
    {
        return $this->find($printerMac, $token);
    }

    public function complete(string $printerMac, string $token, bool $success, string $resultCode): ?PrintJob
    {
        return $this->remove($printerMac, $token);
    }

    public function remove(string $printerMac, string $token): ?PrintJob
    {
        $file = $this->fileForToken($printerMac, $token);
        if ($file === null) {
            return null;
        }

        $job = $this->read($file);
        @unlink($file);

        return $job;
    }

    private function fileForToken(string $printerMac, string $token): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            return null;
        }

        foreach ($this->jobFiles($printerMac) as $file) {
            if (str_ends_with($file, ".{$token}.json")) {
                return $file;
            }
        }

        return null;
    }

    /** @return list<string> sorted, oldest first */
    private function jobFiles(string $printerMac): array
    {
        $files = glob($this->printerDirectory($printerMac) . '/*.json') ?: [];
        sort($files);

        return $files;
    }

    private function read(string $file): PrintJob
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return new PrintJob(
            token: $data['token'],
            printerMac: $data['printerMac'],
            payload: base64_decode($data['payload'], true) ?: '',
            mediaType: $data['mediaType'],
        );
    }

    private function printerDirectory(string $printerMac): string
    {
        return $this->directory . '/' . preg_replace('/[^0-9A-Za-z]/', '_', $printerMac);
    }
}
