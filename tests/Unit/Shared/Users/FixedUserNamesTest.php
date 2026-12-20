<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Users;

use OrillaCart\Shared\Users\UserNames;
use OrillaCart\Tests\Fixtures\Shared\FixedUserNames;
use OrillaCart\Tests\Fixtures\Shared\UserNamesContract;

/** The tests' users' names, to the same contract as WordPress's (WordPressUserNamesTest). */
final class FixedUserNamesTest extends UserNamesContract
{
    /** @var array<int, string> */
    private array $names = [];

    protected function userNames(): UserNames
    {
        return new FixedUserNames($this->names);
    }

    protected function user(string $name): int
    {
        $id = 100 + \count($this->names);
        $this->names[$id] = $name;

        return $id;
    }

    protected function gone(): int
    {
        return 99;
    }
}
