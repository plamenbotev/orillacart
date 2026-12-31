<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Notifications\Application\EmailDelivery;
use OrillaCart\Notifications\Application\ExtensionEmails;
use OrillaCart\Notifications\Application\LaidOutEmails;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Domain\EditedEmail;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An add-on's own email: what it starts as, what the owner makes of it, and what it may not say. */
final class OwnEmailsTest extends TestCase
{
    private TestShop $shop;
    private ExtensionEmails $emails;

    protected function setUp(): void
    {
        $this->shop = $shop = new TestShop();
        $shop->extensions->ownEmails = [self::birthday()];
        $this->emails = new ExtensionEmails(new EmailDelivery($shop->writer, $shop->mail, $shop->logger), self::createStub(HtmlCleaner::class), $shop->addOnEmailParts, $shop->emailLook, $shop->editableEmails, new GettextTranslations(), new LaidOutEmails($shop->editedEmails, $shop->contentTranslations, $shop->transactions, $shop->translationPackages), $shop->site);
    }

    public function testTheSubscriptionConditionBelongsToOneSenderOnly(): void
    {
        $only = $this->emails->forSubscribers('example_skipped', [51]);
        self::assertTrue($only->sendOwn('loyalty_birthday', 'ada@shop.example'));
        self::assertTrue($only->send('ada@shop.example', 'News', '<p>Hi</p>'));
        self::assertTrue($this->emails->sendOwn('loyalty_birthday', 'ada@shop.example'));
        [$own, $plain, $ordinary] = $this->shop->mail->emails;
        self::assertSame('example_skipped', $own->subscribers?->job);
        self::assertSame([51], $plain->subscribers?->arguments);
        self::assertNull($ordinary->subscribers);

        $this->shop->mail->accepts = false;
        self::assertFalse($only->send('ada@shop.example', 'News', '<p>Hi</p>'));
        self::assertSame([], $this->shop->logger->records, 'a missing subscription can also return false');
        self::assertFalse($this->emails->send('ada@shop.example', 'Receipt', '<p>Paid</p>'));
        self::assertContains('warning', array_column($this->shop->logger->records, 'level'));
    }

    public function testItGoesAsItStartsWithItsValuesAsText(): void
    {
        self::assertTrue($this->emails->sendOwn('loyalty_birthday', 'ada@shop.example', ['first_name' => '<b>Ada</b> {code}', 'code' => 'HB-1', 'gift' => 'https://gifts.example/a?b=1&c=2'], language: 'de_DE'));

        $email = $this->shop->mail->emails[0];
        self::assertSame('Happy birthday, <b>Ada</b> {code}', $email->subject, 'plain, and a value names no other');
        self::assertStringContainsString('Dear &lt;b&gt;Ada&lt;/b&gt; {code}', $email->html);
        self::assertStringContainsString('Your code is HB-1', $email->html);
        self::assertStringContainsString('href="https://gifts.example/a?b=1&amp;c=2"', $email->html);
        self::assertStringContainsString('lang="de-DE"', $email->html);
        self::assertSame('extension', $email->kind);
    }

    public function testATextWithoutItsValueAndAButtonWithoutItsPlaceAreLeftOut(): void
    {
        self::assertTrue($this->emails->sendOwn('loyalty_birthday', 'ada@shop.example', ['first_name' => 'Ada']));

        self::assertStringNotContainsString('Open it', $this->shop->mail->emails[0]->html);
    }

    public function testItGoesAsTheOwnerLaidItOut(): void
    {
        $this->shop->transactions->run(fn() => $this->shop->editedEmails->save(new EditedEmail(EmailMessage::ADD_ON . 'loyalty_birthday', EmailLayout::from('{first_name}!', [['type' => 'text', 'text' => 'From all of us at {site_name}: {code}']]), $this->shop->clock->now(), 7)));

        self::assertTrue($this->emails->sendOwn('loyalty_birthday', 'ada@shop.example', ['first_name' => 'Ada', 'code' => 'HB-1']));
        self::assertSame('Ada!', $this->shop->mail->emails[0]->subject);
        self::assertStringContainsString('From all of us at Lamp Shop: HB-1', $this->shop->mail->emails[0]->html);
    }

    public function testTheAddOnAsksWhetherItIsLaidOutAndForgetsOneThatIsGone(): void
    {
        self::assertNull($this->emails->laidOut('loyalty_birthday'));
        $name = EmailMessage::ADD_ON . 'loyalty_birthday';
        $this->shop->transactions->run(fn() => $this->shop->editedEmails->save(new EditedEmail($name, EmailLayout::from('{first_name}!', [['type' => 'text', 'text' => 'Hello']]), $this->shop->clock->now(), 7)));
        self::assertSame('{first_name}!', $this->emails->laidOut('loyalty_birthday'));
        self::assertStringEndsWith('page=orillacart-emails&email=' . $name, $this->emails->layoutUrl('loyalty_birthday'));

        // Its row is deleted first: nobody declares it any more.
        $this->shop->extensions->ownEmails = [];
        $this->emails->forgetOwn('loyalty_birthday');
        self::assertNull($this->shop->editedEmails->find($name));
        $this->emails->forgetOwn('loyalty_birthday');
    }

    /** @param array<string, string> $values */
    #[DataProvider('refused')]
    public function testWhatItDoesNotHaveIsRefused(string $id, string $to, array $values): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->emails->sendOwn($id, $to, $values);
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function refused(): iterable
    {
        yield 'an email nobody declared' => ['loyalty_other', 'ada@shop.example', []];
        yield 'no address' => ['loyalty_birthday', 'Ada', []];
        yield 'a value it does not have' => ['loyalty_birthday', 'ada@shop.example', ['last_name' => 'Lovelace']];
        yield 'a place on another site' => ['loyalty_birthday', 'ada@shop.example', ['gift' => 'https://elsewhere.example/']];
        yield 'a place that is a script' => ['loyalty_birthday', 'ada@shop.example', ['gift' => 'javascript:alert(1)']];
    }

    /**
     * @param array<string, string>       $values
     * @param list<array<string, mixed>>  $pieces
     */
    #[DataProvider('broken')]
    public function testOneThatBreaksARuleIsRefusedByATrial(array $values, array $pieces): void
    {
        $this->emails->checkOwn(self::birthday(), 'ada@shop.example', ['first_name' => 'Ada']);

        $this->expectException(\InvalidArgumentException::class);
        $this->emails->checkOwn(self::birthday($values, $pieces), 'ada@shop.example');
    }

    /** @return iterable<string, array{array<string, string>, list<array<string, mixed>>}> */
    public static function broken(): iterable
    {
        yield 'a value of the shop\'s name' => [['site_name' => 'Site'], []];
        yield 'a value named as a place' => [['gift' => 'Gift'], []];
        yield 'a name that is none' => [['First name' => 'First name'], []];
        yield 'a text that names no value' => [[], [['type' => 'text', 'text' => 'Hello {first_name}']]];
        yield 'a link to another site' => [[], [['type' => 'text', 'text' => '<a href="https://elsewhere.example/">Here</a>']]];
        yield 'a button to no place' => [[], [['type' => 'button', 'text' => 'Go', 'to' => 'order']]];
        yield 'a part of the shop\'s' => [[], [['type' => 'part', 'part' => 'order-items']]];
    }

    /** @param array<string, string> $values
     *  @param list<array<string, mixed>>|null $pieces */
    private static function birthday(array $values = ['first_name' => 'First name', 'code' => 'Coupon code'], ?array $pieces = null): OwnEmail
    {
        $email = self::createStub(OwnEmail::class);
        $email->method('id')->willReturn('loyalty_birthday');
        $email->method('title')->willReturn('Birthday wishes');
        $email->method('addOn')->willReturn('Loyalty');
        $email->method('values')->willReturn($values);
        $email->method('places')->willReturn(['gift' => 'The gift']);
        $email->method('samples')->willReturn(['first_name' => 'Ada']);
        $email->method('subject')->willReturn($pieces === null ? 'Happy birthday, {first_name}' : 'Hello');
        $email->method('pieces')->willReturn($pieces ?? [
            ['type' => 'heading', 'text' => 'Dear {first_name}'],
            ['type' => 'text', 'text' => 'Your code is {code}'],
            ['type' => 'button', 'text' => 'Open it', 'to' => 'gift'],
        ]);
        $email->method('sites')->willReturn(['gifts.example']);

        return $email;
    }
}
