<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use OrillaCart\Shared\Http\Security\CsrfProtection;
use OrillaCart\Tests\Fixtures\Http\CsrfProtectionContract;
use OrillaCart\Tests\Fixtures\Http\FakeCsrfProtection;

/** The tests' check of forged requests, to the same contract as WordPress's (WordPressCsrfProtectionTest). */
final class FakeCsrfProtectionTest extends CsrfProtectionContract
{
    private FakeCsrfProtection $csrf;
    private int $users = 0;

    protected function setUp(): void
    {
        $this->csrf = new FakeCsrfProtection();
    }

    protected function csrf(): CsrfProtection
    {
        return $this->csrf;
    }

    protected function asVisitor(): void
    {
        $this->csrf->actAs(null);
    }

    protected function asUser(): int
    {
        $this->csrf->actAs(++$this->users);

        return $this->users;
    }

    protected function withoutCookies(): void
    {
        $this->csrf->required = false;
    }

    protected function siteOrigin(): string
    {
        return $this->csrf->origins[0];
    }
}
