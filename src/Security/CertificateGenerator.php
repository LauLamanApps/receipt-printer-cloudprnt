<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Security;

/**
 * Creates a private certificate authority and https server certificates signed
 * by it, for servers that have no publicly trusted certificate.
 *
 * Upload the CA certificate (never its key) to the printer with "Use custom
 * CA-Certificate set" and install the server certificate in the web server.
 */
final class CertificateGenerator
{
    public function __construct()
    {
        if (!\extension_loaded('openssl')) {
            throw new \LogicException('Generating certificates requires the PHP openssl extension.');
        }
    }

    public function createAuthority(string $name = 'CloudPRNT CA', int $days = 3650): Certificate
    {
        return $this->issue($name, $days, [
            'basicConstraints = critical, CA:TRUE, pathlen:0',
            'keyUsage = critical, keyCertSign, cRLSign',
            'subjectKeyIdentifier = hash',
        ]);
    }

    /** @param non-empty-list<string> $hosts host names and IP addresses the printer connects to */
    public function createServerCertificate(Certificate $authority, array $hosts, int $days = 825): Certificate
    {
        $names = [];
        foreach ($hosts as $host) {
            // Also keeps line breaks out of the openssl configuration below.
            $names[] = match (true) {
                filter_var($host, \FILTER_VALIDATE_IP) !== false => 'IP:' . $host,
                filter_var($host, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME) !== false => 'DNS:' . $host,
                default => throw new \InvalidArgumentException(sprintf('"%s" is not a host name or IP address.', $host)),
            };
        }
        if ($names === []) {
            throw new \InvalidArgumentException('At least one host name or IP address is required.');
        }

        // A common name is limited to 64 characters; the alternative names are what counts.
        return $this->issue(substr($hosts[0], 0, 64), $days, [
            'basicConstraints = critical, CA:FALSE',
            'keyUsage = critical, digitalSignature, keyEncipherment',
            'extendedKeyUsage = serverAuth',
            'subjectAltName = ' . implode(', ', $names),
            'subjectKeyIdentifier = hash',
            'authorityKeyIdentifier = keyid',
        ], $authority);
    }

    /** @param list<string> $extensions */
    private function issue(string $commonName, int $days, array $extensions, ?Certificate $issuer = null): Certificate
    {
        // PHP only takes certificate extensions from a configuration file.
        $configFile = tempnam(sys_get_temp_dir(), 'cloudprnt-openssl-');
        if ($configFile === false) {
            throw new \RuntimeException('Could not create a temporary file.');
        }

        try {
            file_put_contents($configFile, implode("\n", [
                '[req]', 'distinguished_name = dn', '[dn]', '[extensions]', ...$extensions, '',
            ]));
            $options = [
                'config' => $configFile,
                'digest_alg' => 'sha256',
                'private_key_bits' => 2048,
                'private_key_type' => \OPENSSL_KEYTYPE_RSA,
                'x509_extensions' => 'extensions',
                'encrypt_key' => false,
            ];

            $key = openssl_pkey_new($options) ?: self::fail();
            $request = openssl_csr_new(['commonName' => $commonName], $key, $options) ?: self::fail();
            $signed = openssl_csr_sign(
                $request,
                $issuer?->certificate,
                $issuer?->privateKey ?? $key,
                $days,
                $options,
                random_int(1, \PHP_INT_MAX)
            ) ?: self::fail();

            if (!openssl_x509_export($signed, $certificate) || !openssl_pkey_export($key, $privateKey, null, $options)) {
                self::fail();
            }

            return new Certificate($certificate, $privateKey);
        } finally {
            unlink($configFile);
        }
    }

    private static function fail(): never
    {
        throw new \RuntimeException('OpenSSL error: ' . (openssl_error_string() ?: 'unknown'));
    }
}
