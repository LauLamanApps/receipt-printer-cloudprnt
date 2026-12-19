<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Security;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Security\BasicAuthenticator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BasicAuthenticatorTest extends TestCase
{
    #[Test]
    #[DataProvider('headers')]
    public function itChecksTheAuthorizationHeader(?string $header, bool $accepted): void
    {
        $this->assertSame($accepted, (new BasicAuthenticator('printer', 'se:cret'))->acceptsHeader($header));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function headers(): iterable
    {
        yield 'correct' => ['Basic ' . base64_encode('printer:se:cret'), true];
        yield 'scheme in lower case' => ['basic ' . base64_encode('printer:se:cret'), true];
        yield 'missing' => [null, false];
        yield 'wrong password' => ['Basic ' . base64_encode('printer:secret'), false];
        yield 'wrong user name' => ['Basic ' . base64_encode('other:se:cret'), false];
        yield 'no password' => ['Basic ' . base64_encode('printer'), false];
        yield 'not base64' => ['Basic ***', false];
        yield 'other scheme' => ['Bearer ' . base64_encode('printer:se:cret'), false];
    }

    #[Test]
    #[DataProvider('invalidCredentials')]
    public function itRejectsCredentialsAPrinterCannotUse(string $username, string $password): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new BasicAuthenticator($username, $password);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidCredentials(): iterable
    {
        yield 'empty user name' => ['', 'secret'];
        yield 'empty password' => ['printer', ''];
        yield 'colon in user name' => ['prin:ter', 'secret'];
        yield 'too long for the printer' => ['printer', str_repeat('x', 64)];
    }
}
