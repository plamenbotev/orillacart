<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailFont;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use PHPUnit\Framework\TestCase;

/** What every keeper of the emails' look does: the usual one until saved, then every choice as it was saved. */
abstract class EmailLookRepositoryContract extends TestCase
{
    abstract protected function looks(): EmailLookRepository;

    public function testTheUsualLookUntilSavedThenEveryChoiceAsSaved(): void
    {
        $looks = $this->looks();
        self::assertEquals(new EmailLook(), $looks->load());

        $chosen = new EmailLook(12, 220, '#AA3300', '#000000', '#fafafa', '#222222', EmailFont::Georgia, 0, 'The <strong>{site_name}</strong> team');
        $looks->save($chosen);
        self::assertEquals($chosen, $looks->load(), 'every choice, none as usual');

        $looks->save(new EmailLook());
        self::assertEquals(new EmailLook(), $looks->load(), 'the later save replaces the earlier');
    }
}
