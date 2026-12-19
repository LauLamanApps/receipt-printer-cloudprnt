<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Security;

/**
 * Checks the user name and password entered in the printer's CloudPRNT
 * settings, which it sends with HTTP Basic authentication. Serve the endpoint
 * over https, otherwise they can be read on the network.
 */
final readonly class BasicAuthenticator
{
    /** Value for the WWW-Authenticate header of a 401 response. */
    public const CHALLENGE = 'Basic realm="CloudPRNT", charset="UTF-8"';

    /** The printer's settings page does not accept longer values. */
    private const MAX_LENGTH = 63;

    public function __construct(
        private string $username,
        #[\SensitiveParameter] private string $password,
    ) {
        // Also catches an empty environment variable, which must not open up the endpoint.
        if ($username === '' || $password === '') {
            throw new \InvalidArgumentException('The CloudPRNT user name and password cannot be empty.');
        }
        if (str_contains($username, ':')) {
            throw new \InvalidArgumentException('The CloudPRNT user name cannot contain a colon.');
        }
        if (\strlen($username) > self::MAX_LENGTH || \strlen($password) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'The CloudPRNT user name and password can be at most %d characters long.',
                self::MAX_LENGTH
            ));
        }
    }

    public function accepts(?string $username, #[\SensitiveParameter] ?string $password): bool
    {
        // Compare both before deciding, so timing does not tell which one is wrong.
        $usernameMatches = hash_equals($this->username, $username ?? '');
        $passwordMatches = hash_equals($this->password, $password ?? '');

        return $usernameMatches && $passwordMatches;
    }

    /** @param string|null $header value of the request's Authorization header */
    public function acceptsHeader(#[\SensitiveParameter] ?string $header): bool
    {
        if (preg_match('/^Basic\s+(\S+)\s*$/Di', $header ?? '', $match) !== 1) {
            return false;
        }
        $credentials = explode(':', (string) base64_decode($match[1], true), 2);

        return $this->accepts($credentials[0], $credentials[1] ?? null);
    }
}
