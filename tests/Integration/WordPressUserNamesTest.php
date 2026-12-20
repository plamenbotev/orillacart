<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\WordPressUserNames;
use OrillaCart\Shared\Users\UserNames;
use OrillaCart\Tests\Fixtures\Shared\UserNamesContract;

/** The users' names as WordPress gives them, to the same contract as the tests' (FixedUserNamesTest). */
final class WordPressUserNamesTest extends UserNamesContract
{
    use ContractUsers;

    protected function tearDown(): void
    {
        $this->deleteUsers();
    }

    protected function userNames(): UserNames
    {
        return new WordPressUserNames();
    }

    protected function user(string $name): int
    {
        return $this->makeUser($name);
    }

    protected function gone(): int
    {
        return $this->goneUser();
    }
}
