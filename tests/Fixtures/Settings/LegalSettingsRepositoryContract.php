<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\LegalSettings;
use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Settings\Domain\OrderButton;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's legal pages does, the site's and the tests' alike (PLAN 1160): no pages and the
 * plain order button until saved, then every choice as saved; a page it makes, a draft or published, is a page the
 * shop can link, and only a published one that asks for no password gives its title and text for an email.
 */
abstract class LegalSettingsRepositoryContract extends TestCase
{
    /** An id no site gives a page. */
    protected const int NO_PAGE = 2_000_000_160;

    abstract protected function legal(): LegalSettingsRepository;

    /** The owner gives a published page a password in its editor: its visitors no longer read it. */
    abstract protected function givePassword(int $page): void;

    public function testNoPagesUntilSavedThenEveryChoiceAsSaved(): void
    {
        $legal = $this->legal();
        self::assertEquals(new LegalSettings(), $legal->load());

        $chosen = new LegalSettings(11, 12, 13, 14, true, OrderButton::OrderAndPay, 15);
        $legal->save($chosen);
        self::assertEquals($chosen, $legal->load(), 'every choice, none at its default');

        $legal->save(new LegalSettings(withdrawal: 12));
        self::assertEquals(new LegalSettings(withdrawal: 12), $legal->load(), 'the later save replaces the earlier');
    }

    public function testAPageMadeIsOneTheShopCanLinkAndOnlyAPublishedOneGivesItsText(): void
    {
        $legal = $this->legal();
        $published = $legal->makePage('Terms of sale', '<p>Read these before you order.</p>', true);
        $draft = $legal->makePage('Right of withdrawal', '<p>You may withdraw within 14 days.</p>', false);

        self::assertNotSame($published, $draft, 'each page its own id');
        self::assertTrue($legal->isPage($published));
        self::assertTrue($legal->isPage($draft), 'a draft too, for the owner to check');
        self::assertFalse($legal->isPage(self::NO_PAGE));

        self::assertSame(['title' => 'Terms of sale', 'html' => '<p>Read these before you order.</p>'], $legal->published($published));
        self::assertNull($legal->published($draft), 'a draft is not sent');
        self::assertNull($legal->published(self::NO_PAGE));
    }

    public function testAPublishedPageThatAsksForAPasswordGivesNoText(): void
    {
        $legal = $this->legal();
        $page = $legal->makePage('Terms of sale', '<p>For the trade only.</p>', true);
        self::assertNotNull($legal->published($page));

        $this->givePassword($page);

        self::assertNull($legal->published($page), 'what its visitors cannot read is not mailed to buyers');
        self::assertTrue($legal->isPage($page), 'still a page: its fault says what is wrong with it');
    }
}
