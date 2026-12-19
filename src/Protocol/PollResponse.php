<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol;

/**
 * The JSON body the server returns to a CloudPRNT poll.
 */
final readonly class PollResponse
{
    public function __construct(
        public bool $jobReady,
        /** @var list<string> */
        public array $mediaTypes = [],
        public ?string $jobToken = null,
        public string $deleteMethod = 'DELETE',
        /** @var array<int, array{request: string, options: string}> */
        public array $clientAction = [],
    ) {
    }

    /** @param array<int, array{request: string, options: string}> $clientAction */
    public static function noJob(array $clientAction = []): self
    {
        return new self(jobReady: false, clientAction: $clientAction);
    }

    public static function job(string $token, string $mediaType): self
    {
        return new self(
            jobReady: true,
            mediaTypes: [$mediaType],
            jobToken: $token,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = ['jobReady' => $this->jobReady];

        if ($this->jobReady) {
            $data['mediaTypes'] = $this->mediaTypes;
            $data['jobToken'] = $this->jobToken;
            $data['deleteMethod'] = $this->deleteMethod;
        }

        if ($this->clientAction !== []) {
            $data['clientAction'] = $this->clientAction;
        }

        return $data;
    }
}
