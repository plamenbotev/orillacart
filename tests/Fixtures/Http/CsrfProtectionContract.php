<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Http;

use OrillaCart\Shared\Http\Security\CsrfProtection;
use PHPUnit\Framework\TestCase;

/**
 * What tells a request the user meant from one another site forged, WordPress's nonces and the tests' fake alike
 * (PLAN 1160): a token is good for its action and for whom it was made, nothing else is, a cookie request needs one
 * and a request that came with a key does not, and a browser's origin is the site's own whatever its letter case.
 * A fake that accepted more would hide a forged request the shop lets through.
 */
abstract class CsrfProtectionContract extends TestCase
{
    abstract protected function csrf(): CsrfProtection;

    /** The request is a visitor's. */
    abstract protected function asVisitor(): void;

    /** The request is a signed-in user's, a new one each time; answers the id. */
    abstract protected function asUser(): int;

    /** The request authenticated without the browser's cookies (an application password, an API key). */
    abstract protected function withoutCookies(): void;

    /** The site's own origin, as a browser on its pages sends it: "https://shop.example". */
    abstract protected function siteOrigin(): string;

    public function testATokenIsGoodForItsActionAndForWhomItWasMadeOnly(): void
    {
        $this->asUser();
        $csrf = $this->csrf();
        $token = $csrf->newToken('orillacart_rest');

        self::assertTrue($csrf->isTokenValid($token, 'orillacart_rest'));
        self::assertFalse($csrf->isTokenValid($token, 'orillacart_other'), 'another action');
        self::assertFalse($csrf->isTokenValid($token . '0', 'orillacart_rest'), 'changed');
        self::assertFalse($csrf->isTokenValid('', 'orillacart_rest'), 'none');

        $this->asUser();
        self::assertFalse($csrf->isTokenValid($token, 'orillacart_rest'), 'another user');
        $this->asVisitor();
        self::assertFalse($csrf->isTokenValid($token, 'orillacart_rest'), 'a visitor');
    }

    public function testAVisitorsTokenIsNotGoodOnceSignedIn(): void
    {
        $this->asVisitor();
        $csrf = $this->csrf();
        $token = $csrf->newToken('orillacart_rest');
        self::assertTrue($csrf->isTokenValid($token, 'orillacart_rest'));

        $this->asUser();
        self::assertFalse($csrf->isTokenValid($token, 'orillacart_rest'));
    }

    public function testACookieRequestNeedsATokenAndOneWithoutCookiesDoesNot(): void
    {
        $this->asUser();
        self::assertTrue($this->csrf()->isRequired());

        $this->withoutCookies();
        self::assertFalse($this->csrf()->isRequired());
    }

    public function testTheSitesOwnOriginIsAllowedAsBrowsersWriteItAndNoOther(): void
    {
        $csrf = $this->csrf();
        $own = $this->siteOrigin();
        $host = (string) parse_url($own, \PHP_URL_HOST);

        self::assertTrue($csrf->allowsOrigin($own));
        self::assertTrue($csrf->allowsOrigin(strtoupper($own)), 'whatever its letter case');
        self::assertTrue($csrf->allowsOrigin($own . '/'), 'with a slash after it');
        foreach (['https://evil.test', $own . '.evil.test', 'https://evil.test/' . $own, 'https://' . $host . ':1', 'null', ''] as $other) {
            self::assertFalse($csrf->allowsOrigin($other), $other);
        }
    }
}
