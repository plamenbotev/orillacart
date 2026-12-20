<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Http;

use OrillaCart\Platform\WordPress\Security\WordPressCsrfProtection;
use OrillaCart\Shared\Http\Security\CsrfProtection;

/**
 * Accepts exactly one token per nonce action, for whom it was made (CsrfProtectionContract): the tokens of the user
 * the request is, as a test sets them in $validTokens; another user's, or a visitor's, are not good.
 */
final class FakeCsrfProtection implements CsrfProtection
{
    /** @param array<string, string> $validTokens action => token */
    public function __construct(
        public array $validTokens = [],
        public bool $required = true,
    ) {}

    /** @var array<string, array<string, string>> the tokens of each who the request was before, by "user:n" or "visitor" */
    private array $others = [];
    private string $who = 'visitor';

    /** The request is this user's, or a visitor's: the tokens good now are theirs. */
    public function actAs(?int $user): void
    {
        $this->others[$this->who] = $this->validTokens;
        $this->who = $user === null ? 'visitor' : "user:{$user}";
        $this->validTokens = $this->others[$this->who] ?? [];
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function isTokenValid(string $token, string $action): bool
    {
        return ($this->validTokens[$action] ?? null) === $token;
    }

    public function newToken(string $action): string
    {
        return $this->validTokens[$action] ??= bin2hex(random_bytes(5));
    }

    /** @var list<string> */
    public array $origins = ['https://shop.test'];

    public function allowsOrigin(string $origin): bool
    {
        // As browsers' origins are compared on the site: lower case, without a trailing slash or the scheme's port.
        return \in_array(WordPressCsrfProtection::origin($origin), array_map(WordPressCsrfProtection::origin(...), $this->origins), true);
    }
}
