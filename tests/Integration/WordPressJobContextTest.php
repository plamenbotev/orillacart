<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\JobContext;
use OrillaCart\Jobs\Infrastructure\WordPress\WordPressJobContext;
use OrillaCart\Platform\WordPress\WordPressLanguages;
use OrillaCart\Tests\Fixtures\Jobs\JobContextContract;

/** The place jobs run in on the site, to the same contract as the tests' (PlainJobContextTest). */
final class WordPressJobContextTest extends JobContextContract
{
    private int $user = 0;

    protected function setUp(): void
    {
        $this->user = get_current_user_id();
    }

    protected function tearDown(): void
    {
        wp_set_current_user($this->user);
    }

    protected function context(): JobContext
    {
        return new WordPressJobContext(new WordPressLanguages());
    }

    /** A job runs as nobody, and the request has its user back afterwards, also when the job throws. */
    public function testAJobRunsAsNobodyAndTheUserComesBack(): void
    {
        $admin = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;
        self::assertInstanceOf(\WP_User::class, $admin);
        $id = $admin->ID;
        wp_set_current_user($id);

        self::assertSame(0, $this->context()->run(static fn(): int => get_current_user_id()));
        self::assertSame($id, get_current_user_id());

        try {
            $this->context()->run(static fn(): never => throw new \RuntimeException('The job failed.'));
        } catch (\RuntimeException) {
        }
        self::assertSame($id, get_current_user_id(), 'after a throw too');
    }
}
