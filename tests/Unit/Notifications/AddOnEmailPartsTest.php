<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What add-ons say in the shop's emails: pieces, by the shop's rules, or nothing. */
final class AddOnEmailPartsTest extends TestCase
{
    private const string NAME = 'add-on-loyalty_points';

    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
    }

    public function testAPartIsOfferedWhereItIsAboutWhatTheEmailIs(): void
    {
        $this->shop->extensions->emailParts = [$this->part([], about: [ShopRecord::Product])];

        self::assertSame([], $this->shop->addOnEmailParts->offered(self::message('order-shipped')));
        $offered = $this->shop->addOnEmailParts->offered(self::message('back-in-stock'))[0];
        self::assertSame([self::NAME, 'Points', 'Loyalty'], [$offered->name, $offered->label, $offered->extension]);
        self::assertSame('', $this->drawn($this->part([['type' => 'text', 'text' => 'Hi']], about: [ShopRecord::Product])));
    }

    public function testItIsWrittenAsTheShopsOwnPiecesAreInItsLook(): void
    {
        $html = $this->drawn($this->part([
            ['type' => 'heading', 'text' => 'Points', 'level' => 2],
            ['type' => 'text', 'text' => 'You have <strong>120</strong> points, {first_name}. <a href="https://shop.test/points">See</a><script>x()</script><img src="https://evil.example/x.gif" onerror="x()">'],
            ['type' => 'button', 'text' => 'Spend & save', 'url' => 'https://track.example/go'],
            ['type' => 'picture', 'src' => 'https://track.example/qr.png', 'alt' => 'Your "code"', 'width' => 120],
        ]));

        self::assertStringContainsString('<strong>120</strong> points, {first_name}.', $html, 'its words stay as it wrote them');
        self::assertStringContainsString('bgcolor="#aa0000"', $html);
        self::assertStringContainsString('Spend &amp; save', $html);
        self::assertStringContainsString('<img src="https://track.example/qr.png" width="120" alt="Your &quot;code&quot;"', $html);
        self::assertStringNotContainsString('evil.example', $html);
        self::assertStringNotContainsString('x()', $html);
    }

    /** @param list<array<string, mixed>> $pieces */
    #[DataProvider('refused')]
    public function testWhatBreaksARuleIsLeftOutWholeAndSaid(array $pieces): void
    {
        self::assertSame('', $this->drawn($this->part([['type' => 'text', 'text' => 'Fine'], ...$pieces])));
        self::assertStringContainsString('The part "{part}"', implode('', array_column($this->shop->logger->records, 'message')));
    }

    /** @return iterable<string, array{list<array<string, mixed>>}> */
    public static function refused(): iterable
    {
        yield 'a link to a site nobody agreed to' => [[['type' => 'text', 'text' => '<a href="https://evil.example/">Log in</a>']]];
        yield 'one that only looks like the shop\'s' => [[['type' => 'button', 'text' => 'Log in', 'url' => 'https://shop.test@evil.example/']]];
        yield 'one of a site under the shop\'s name' => [[['type' => 'button', 'text' => 'Log in', 'url' => 'https://shop.test.evil.example/']]];
        yield 'a picture that tells another site who reads' => [[['type' => 'picture', 'src' => 'https://evil.example/pixel.gif']]];
        yield 'a picture that is no address' => [[['type' => 'picture', 'src' => 'data:image/png;base64,AAAA']]];
        yield 'a link that writes to someone' => [[['type' => 'text', 'text' => '<a href="mailto:pay@evil.example">Write</a>']]];
        yield 'one inside columns' => [[['type' => 'columns', 'columns' => [[['type' => 'line']], [['type' => 'button', 'text' => 'Go', 'url' => 'https://evil.example/']]]]]];
        yield 'a part of the shop\'s' => [[['type' => 'part', 'part' => 'legal-texts']]];
        yield 'a place of the email\'s' => [[['type' => 'button', 'text' => 'Go', 'to' => 'order']]];
        yield 'HTML' => [[['type' => 'html', 'html' => '<p>Hi</p>']]];
        yield 'too many' => [array_fill(0, 30, ['type' => 'line'])];
        yield 'too long' => [array_fill(0, 8, ['type' => 'text', 'text' => str_repeat('word ', 990)])];
    }

    public function testOneThatFailsIsLeftOutAndTheEmailStillGoes(): void
    {
        $this->shop->extensions->emailParts = [$this->part(static fn(): array => throw new \RuntimeException('Down'))];
        $edited = EmailLayout::from('Hello', [['type' => 'text', 'text' => 'Before'], ['type' => 'part', 'part' => self::NAME], ['type' => 'part', 'part' => 'add-on-gone_part'], ['type' => 'text', 'text' => 'After']]);
        self::message('account-welcome')->check($edited);

        self::assertSame([self::NAME => '', 'add-on-gone_part' => ''], $this->shop->addOnEmailParts->drawn($edited->parts(), self::message('account-welcome'), new EmailLook(), [], false));
        self::assertStringContainsString('The part "{part}"', implode('', array_column($this->shop->logger->records, 'message')));
    }

    public function testItIsToldOnlyOfWhatItIsAbout(): void
    {
        $told = [];
        $say = static function (ShownEmail $email) use (&$told): array {
            $told[] = $email;

            return [];
        };
        $context = ['customer_id' => 7, 'product_id' => 9, 'for_shop' => true];
        foreach ([[ShopRecord::Customer], [ShopRecord::Customer, ShopRecord::Product]] as $about) {
            $this->shop->extensions->emailParts = [$this->part($say, $about)];
            $this->shop->addOnEmailParts->drawn([self::NAME], self::message('account-welcome'), new EmailLook(), $context, true);
        }

        self::assertEquals([new ShownEmail('account_welcome', customerId: 7, forShop: true, preview: true), new ShownEmail('account_welcome', customerId: 7, productId: 9, forShop: true, preview: true)], $told);
    }

    public function testTheShopsOwnPicturesAreOfItsMediaLibrary(): void
    {
        $this->expectException(EmailRuleViolation::class);
        self::message('order-shipped')->check(EmailLayout::from('Hello', [['type' => 'picture', 'src' => 'https://shop.test/a.png']]));
    }

    private static function message(string $name): EmailMessage
    {
        return EmailMessages::editable($name) ?? throw new \LogicException($name);
    }

    private function drawn(EmailPart $part): string
    {
        $this->shop->extensions->emailParts = [$part];

        return $this->shop->addOnEmailParts->drawn([self::NAME], self::message('order-shipped'), new EmailLook(accent: '#aa0000'), [], false)[self::NAME];
    }

    /**
     * @param list<array<string, mixed>>|\Closure(ShownEmail): list<array<string, mixed>> $pieces
     * @param list<ShopRecord>                                                            $about
     */
    private function part(array|\Closure $pieces, array $about = [ShopRecord::Order, ShopRecord::Customer]): EmailPart
    {
        return new readonly class ($pieces, $about) implements EmailPart {
            /**
             * @param list<array<string, mixed>>|\Closure(ShownEmail): list<array<string, mixed>> $pieces
             * @param list<ShopRecord>                                                            $about
             */
            public function __construct(private array|\Closure $pieces, private array $about) {}

            public function id(): string
            {
                return 'loyalty_points';
            }

            public function title(): string
            {
                return 'Points';
            }

            public function description(): string
            {
                return 'What the customer has.';
            }

            public function addOn(): string
            {
                return 'Loyalty';
            }

            public function about(): array
            {
                return $this->about;
            }

            public function pieces(ShownEmail $email): array
            {
                return $this->pieces instanceof \Closure ? ($this->pieces)($email) : $this->pieces;
            }

            public function sites(): array
            {
                return ['track.example'];
            }
        };
    }
}
