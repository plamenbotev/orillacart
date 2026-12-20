<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Tests\Fixtures\Http\AuthorizationContract;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;

/** The tests' answer of who the request is, to the same contract as WordPress's (WordPressAuthorizationTest). */
final class FakeAuthorizationTest extends AuthorizationContract
{
    private FakeAuthorization $authorization;
    private int $users = 0;

    protected function setUp(): void
    {
        $this->authorization = new FakeAuthorization();
    }

    protected function authorization(): Authorization
    {
        return $this->authorization;
    }

    protected function asVisitor(): void
    {
        $this->authorization->loggedIn = false;
        $this->authorization->userId = null;
    }

    protected function asUser(array $capabilities): int
    {
        $this->authorization->loggedIn = true;
        $this->authorization->capabilities = $capabilities;

        return $this->authorization->userId = ++$this->users;
    }
}
