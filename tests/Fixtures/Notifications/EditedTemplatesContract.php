<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailTemplate;
use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Shared\View\EditedTemplates;
use PHPUnit\Framework\TestCase;

/**
 * What every source of the shop's edited templates does as the templates' loader asks it, MySQL's and the tests'
 * alike (PLAN 1160): an email template's source in the reader's language before the one for every language, nothing
 * for what is not an email template, and what the shop changes or resets seen at once.
 */
abstract class EditedTemplatesContract extends TestCase
{
    /** Names no template file has. */
    protected const string PREFIX = 'emails/contract-1160/';
    /** A name outside the emails, which the shop does not edit. */
    protected const string NOT_AN_EMAIL = 'contract-1160/page.html.twig';

    /** The same store as templates(). */
    abstract protected function editedTemplates(): EditedTemplates;

    abstract protected function templates(): EmailTemplateRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testTheReadersLanguageComesBeforeEveryLanguage(): void
    {
        $this->saved(self::PREFIX . 'order.html.twig', 'de_DE', 'Danke.');
        $this->saved(self::PREFIX . 'order.html.twig', EmailTemplate::EVERY_LANGUAGE, 'Thank you.');
        $this->saved(self::PREFIX . 'receipt.html.twig', 'de_DE', 'Bezahlt.');
        $edited = $this->editedTemplates();

        self::assertSame('Danke.', $edited->edited(self::PREFIX . 'order.html.twig', 'de_DE'));
        self::assertSame('Thank you.', $edited->edited(self::PREFIX . 'order.html.twig', 'bg_BG'), 'another language: the one for every language');
        self::assertSame('Bezahlt.', $edited->edited(self::PREFIX . 'receipt.html.twig', 'de_DE'));
        self::assertNull($edited->edited(self::PREFIX . 'receipt.html.twig', 'bg_BG'), 'none for every language: the files give it');
        self::assertNull($edited->edited(self::PREFIX . 'shipped.html.twig', 'de_DE'), 'none edited');
    }

    public function testOnlyEmailTemplatesAreEdited(): void
    {
        $this->saved(self::NOT_AN_EMAIL, EmailTemplate::EVERY_LANGUAGE, 'Not the shop\'s to give.');

        self::assertNull($this->editedTemplates()->edited(self::NOT_AN_EMAIL, 'de_DE'), 'a storefront template comes from the files');
    }

    public function testAChangeOrAResetIsSeenAtOnce(): void
    {
        $template = $this->saved(self::PREFIX . 'order.html.twig', EmailTemplate::EVERY_LANGUAGE, 'Thank you.');
        $edited = $this->editedTemplates();
        self::assertSame('Thank you.', $edited->edited(self::PREFIX . 'order.html.twig', 'de_DE'));

        $templates = $this->templates();
        $template->change('Thanks!', new \DateTimeImmutable('2026-12-20 10:00:00 UTC'), null);
        $this->inTransaction(static fn() => $templates->save($template));
        self::assertSame('Thanks!', $edited->edited(self::PREFIX . 'order.html.twig', 'de_DE'), 'a change');

        $this->inTransaction(static fn() => $templates->remove($template));
        self::assertNull($edited->edited(self::PREFIX . 'order.html.twig', 'de_DE'), 'reset to the file');
    }

    private function saved(string $name, string $locale, string $source): EmailTemplate
    {
        $templates = $this->templates();
        $template = new EmailTemplate($name, $locale, $source, new \DateTimeImmutable('2026-12-20 09:00:00 UTC'), null);
        $this->inTransaction(static fn() => $templates->save($template));

        return $template;
    }
}
