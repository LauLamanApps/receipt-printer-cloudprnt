<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Security;

/**
 * A PEM encoded certificate with its private key.
 */
final readonly class Certificate
{
    public function __construct(
        public string $certificate,
        #[\SensitiveParameter] public string $privateKey,
    ) {
    }

    public function expiresAt(): \DateTimeImmutable
    {
        $data = openssl_x509_parse($this->certificate);
        if ($data === false) {
            throw new \RuntimeException('Not a valid PEM certificate.');
        }

        return new \DateTimeImmutable('@' . $data['validTo_time_t']);
    }
}
