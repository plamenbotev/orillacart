<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\Dto\UpdateEmailLook;
use OrillaCart\Notifications\Application\EmailLookService;
use OrillaCart\Notifications\Application\EmailLookTranslations;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * The words at the foot of every email, in the site's other languages: kept and read by the rule the site's own are,
 * whoever wrote them.
 */
final class EmailLookServiceTest extends TestCase
{
    private TestShop $shop;

    private EmailLookService $look;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->contentLanguages->languages = [new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch')];
        $this->look = new EmailLookService($this->shop->emailLook, $this->shop->site, $this->shop->contentTranslations, $this->shop->transactions, $this->shop->translationPackages);
    }

    public function testTheFootInAnotherLanguageIsKeptCleanedAsTheSitesOwnIs(): void
    {
        $dirty = 'Danke <iframe srcdoc="x"></iframe><a href="javascript:x()" onclick="x()">hier</a> <strong>sehr</strong>';
        $saved = $this->look->update(new UpdateEmailLook(foot: 'Thanks <script>x</script><strong>a lot</strong>', footTranslations: ['de_DE' => $dirty]));

        self::assertSame('Thanks <strong>a lot</strong>', $saved->foot);
        $german = $saved->footTranslations['de_DE'] ?? '';
        self::assertStringStartsWith('Danke', $german);
        self::assertStringContainsString('<strong>sehr</strong>', $german);
        foreach (['<iframe', 'srcdoc', 'javascript:', 'onclick'] as $not) {
            self::assertStringNotContainsString($not, $german);
        }
        self::assertSame($german, $this->stored()['de_DE'] ?? null, 'saved as it is read');
    }

    public function testWordsWrittenPastTheEditorAreReadCleanedToo(): void
    {
        $this->look->update(new UpdateEmailLook(foot: 'Thanks', footTranslations: ['de_DE' => 'Danke']));
        // As a translation plugin writes them.
        $this->shop->transactions->run(fn() => $this->shop->contentTranslations->write(EmailLookTranslations::TYPE, EmailLookTranslations::ID, [EmailLookTranslations::FOOT => ['de_DE' => 'Danke <iframe srcdoc="x"></iframe>']]));

        self::assertSame('Danke', trim($this->look->current()->footTranslations['de_DE'] ?? ''));
    }

    public function testAFootThatNamesWhatTheSitesMayNotIsRefusedInEveryLanguage(): void
    {
        $this->expectException(EmailRuleViolation::class);
        $this->look->update(new UpdateEmailLook(foot: 'Thanks', footTranslations: ['de_DE' => 'Danke {order_number}']));
    }

    /** @return array<string, string> */
    private function stored(): array
    {
        return $this->shop->contentTranslations->of(EmailLookTranslations::TYPE, [EmailLookTranslations::ID])[EmailLookTranslations::ID][EmailLookTranslations::FOOT] ?? [];
    }
}
