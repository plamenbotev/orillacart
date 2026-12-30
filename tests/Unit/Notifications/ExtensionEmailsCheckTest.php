<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\EmailDelivery;
use OrillaCart\Notifications\Application\ExtensionEmails;
use OrillaCart\Notifications\Application\LaidOutEmails;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An add-on may ask whether the shop would take an email before it writes one: told as sending it would be. */
final class ExtensionEmailsCheckTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, 3?: ?string, 4?: ?string}> */
    public static function refused(): iterable
    {
        yield 'no address' => ['not-an-address', 'Hi', ''];
        yield 'no subject' => ['ada@shop.example', " \n", ''];
        yield 'too long a body' => ['ada@shop.example', 'Hi', str_repeat('x', ExtensionEmails::MAX_BODY + 1)];
        yield 'no address to reply to' => ['ada@shop.example', 'Hi', '', 'Ada'];
        // The name finds files.
        yield 'no language' => ['ada@shop.example', 'Hi', '', null, '../de_DE'];
        yield 'a language and a line' => ['ada@shop.example', 'Hi', '', null, "de_DE\n"];
    }

    #[DataProvider('refused')]
    public function testOneTheShopWouldRefuseIsRefused(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::emails()->check($to, $subject, $html, $replyTo, $language);
    }

    public function testOneItWouldSendIsNot(): void
    {
        $this->expectNotToPerformAssertions();
        self::emails()->check(' ada@shop.example ', "Hi\n there", '<p>Hi</p>', 'desk@shop.example', 'de_DE_formal');
    }

    public function testOneGoesInItsReadersLanguageAndOtherwiseInTheSites(): void
    {
        $shop = new TestShop();
        $cleaner = self::createStub(HtmlCleaner::class);
        $cleaner->method('clean')->willReturnArgument(0);
        $emails = new ExtensionEmails(new EmailDelivery($shop->writer, $shop->mail, $shop->logger), $cleaner, $shop->addOnEmailParts, $shop->emailLook, $shop->editableEmails, new GettextTranslations(), new LaidOutEmails($shop->editedEmails, $shop->contentTranslations, $shop->transactions, $shop->translationPackages), $shop->site);

        self::assertTrue($emails->send('ada@shop.example', 'Danke', '<p>Danke</p>', language: 'de_DE'));
        self::assertTrue($emails->send('bob@shop.example', 'Thanks', '<p>Thanks</p>'));

        self::assertSame($shop->writer->shopAddress(), $emails->shopAddress());
        self::assertSame(['de_DE', null], $shop->languages->switched);
        self::assertStringContainsString('lang="de-DE"', $shop->mail->emails[0]->html);
        self::assertStringNotContainsString('lang="de-DE"', $shop->mail->emails[1]->html);
    }

    /** Checking writes and sends nothing, so it needs none of what sending does. */
    private static function emails(): ExtensionEmails
    {
        return new \ReflectionClass(ExtensionEmails::class)->newInstanceWithoutConstructor();
    }
}
