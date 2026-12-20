<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Notifications\Domain\EmailTemplate;
use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's edited email templates does, MySQL's and the tests' alike (PLAN 1160): one per
 * name and language, found by both; all of them by name, then language, as the database's collation orders them;
 * an edit kept; and every change in one of the shop's transactions.
 */
abstract class EmailTemplateRepositoryContract extends TestCase
{
    /** Names no template file has. */
    protected const string PREFIX = 'emails/contract-1160/';

    abstract protected function templates(): EmailTemplateRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testATemplateIsFoundByItsNameAndLanguageAndAllAreByNameThenLanguage(): void
    {
        $this->saved('order.html.twig', 'de_DE', 'Danke.');
        $this->saved('order.html.twig', EmailTemplate::EVERY_LANGUAGE, 'Thank you.');
        $this->saved('order-shipped.html.twig', EmailTemplate::EVERY_LANGUAGE, 'On its way.');
        $this->saved('Receipt.html.twig', EmailTemplate::EVERY_LANGUAGE, 'Paid.');
        $this->saved('order.html.twig', 'bg_BG', 'Благодарим.');
        $this->forget();
        $templates = $this->templates();

        self::assertSame('Danke.', $templates->find(self::PREFIX . 'order.html.twig', 'de_DE')?->source());
        self::assertSame('Thank you.', $templates->find(self::PREFIX . 'order.html.twig')?->source(), 'every language\'s');
        self::assertNull($templates->find(self::PREFIX . 'order.html.twig', 'fr_FR'), 'no language falls back here');
        self::assertNull($templates->find(self::PREFIX . 'refund.html.twig'));
        self::assertSame([
            ['order-shipped.html.twig', ''],
            ['order.html.twig', ''],
            ['order.html.twig', 'bg_BG'],
            ['order.html.twig', 'de_DE'],
            ['Receipt.html.twig', ''],
        ], $this->own($templates->all()), 'by name, then language, as the collation orders them');
    }

    public function testAnEditIsKeptAndATemplateRemoved(): void
    {
        $templates = $this->templates();
        $this->saved('order.html.twig', 'de_DE', 'Danke.');
        $this->forget();

        $found = self::found($templates->find(self::PREFIX . 'order.html.twig', 'de_DE'));
        $found->change('Vielen Dank.', new \DateTimeImmutable('2030-02-01 10:00:00 UTC'), 7);
        $this->inTransaction(static fn() => $templates->save($found));
        $this->forget();
        $found = self::found($templates->find(self::PREFIX . 'order.html.twig', 'de_DE'));
        self::assertSame(['Vielen Dank.', '2030-02-01 10:00:00'], [$found->source(), $found->updatedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        $this->inTransaction(static fn() => $templates->remove($found));
        $this->forget();
        self::assertNull($templates->find(self::PREFIX . 'order.html.twig', 'de_DE'));
    }

    public function testANameAndLanguageAreOneTemplates(): void
    {
        $this->saved('order.html.twig', 'de_DE', 'Danke.');
        // As another request would: its own copy, not the one this one loaded.
        $this->forget();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved('order.html.twig', 'de_DE', 'Noch einmal.');
    }

    /** A template is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $templates = $this->templates();
        $this->saved('kept.html.twig', '', 'Kept.');
        $kept = self::found($templates->find(self::PREFIX . 'kept.html.twig'));
        $refused = 0;
        foreach ([static fn() => $templates->save(new EmailTemplate(self::PREFIX . 'outside.html.twig', '', 'Outside.', new \DateTimeImmutable('2030-01-01 UTC'), null)), static fn() => $templates->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertSame([['kept.html.twig', '']], $this->own($this->templates()->all()), 'nothing kept, nothing taken away');
    }

    private function saved(string $name, string $locale, string $source): void
    {
        $templates = $this->templates();
        $this->inTransaction(static fn() => $templates->save(new EmailTemplate(self::PREFIX . $name, $locale, $source, new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), null)));
    }

    /**
     * @param list<EmailTemplate> $templates
     *
     * @return list<array{string, string}> the test's own, by name without the prefix and locale, in the order given
     */
    private function own(array $templates): array
    {
        $own = array_filter($templates, static fn(EmailTemplate $template): bool => str_starts_with($template->name(), self::PREFIX));

        return array_values(array_map(static fn(EmailTemplate $template): array => [substr($template->name(), \strlen(self::PREFIX)), $template->locale()], $own));
    }

    private static function found(?EmailTemplate $found): EmailTemplate
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
