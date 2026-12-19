<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Security;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Security\CertificateGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('openssl')]
final class CertificateGeneratorTest extends TestCase
{
    #[Test]
    public function itSignsServerCertificatesWithTheAuthority(): void
    {
        $generator = new CertificateGenerator();
        $authority = $generator->createAuthority();
        $server = $generator->createServerCertificate($authority, ['printers.example.com', '10.0.0.5'], 30);

        $this->assertSame(1, openssl_x509_verify($server->certificate, $authority->certificate));
        $this->assertTrue(openssl_x509_check_private_key($server->certificate, $server->privateKey));

        $data = openssl_x509_parse($server->certificate);
        $this->assertSame('DNS:printers.example.com, IP Address:10.0.0.5', $data['extensions']['subjectAltName']);
        $this->assertSame('CA:FALSE', $data['extensions']['basicConstraints']);
        $this->assertSame('CA:TRUE, pathlen:0', openssl_x509_parse($authority->certificate)['extensions']['basicConstraints']);
        $this->assertEqualsWithDelta(time() + 30 * 86400, $server->expiresAt()->getTimestamp(), 60);
    }

    /** @param list<string> $hosts */
    #[Test]
    #[DataProvider('invalidHosts')]
    public function itRejectsInvalidHosts(array $hosts): void
    {
        $generator = new CertificateGenerator();

        $this->expectException(\InvalidArgumentException::class);
        $generator->createServerCertificate($generator->createAuthority(), $hosts);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function invalidHosts(): iterable
    {
        yield 'none' => [[]];
        yield 'url' => [['https://example.com']];
        yield 'configuration injection' => [["example.com\nbasicConstraints = CA:TRUE"]];
    }
}
