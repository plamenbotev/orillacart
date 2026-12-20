<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Users\UserNames;
use PHPUnit\Framework\TestCase;

/**
 * What every source of users' names does, WordPress's and the tests' alike (PLAN 1160): the display name of each
 * user asked for, by id, once; a user who is gone, or never was, left out.
 */
abstract class UserNamesContract extends TestCase
{
    /** Asked after the users the test makes. */
    abstract protected function userNames(): UserNames;

    /** A user of the site with this display name. */
    abstract protected function user(string $name): int;

    /** A user who was there and is gone. */
    abstract protected function gone(): int;

    public function testTheNamesOfTheUsersAskedForByIdWithoutThoseGone(): void
    {
        $mara = $this->user('Mara Ivanova');
        $leo = $this->user('Leo');
        $this->user('Not asked');
        $gone = $this->gone();
        $names = $this->userNames();

        self::assertEquals([$mara => 'Mara Ivanova', $leo => 'Leo'], $names->names([$leo, $mara, $gone, 0, -1, $mara]), 'by id, each once, none for one gone or never there');
        self::assertSame([], $names->names([]));
        self::assertSame([], $names->names([$gone]));
    }
}
