<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Customers\Application\Dto\CustomerRecord;
use OrillaCart\Notifications\Application\AccountEmails;
use OrillaCart\Notifications\Application\CustomerLanguage;
use OrillaCart\Notifications\Application\EmailDelivery;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class AccountEmailsTest extends TestCase
{
    private TestShop $shop;
    private AccountEmails $emails;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->emails = new AccountEmails(new EmailDelivery($this->shop->writer, $this->shop->mail, $this->shop->logger), $this->shop->emailSettings, $this->shop->languages, new CustomerLanguage($this->shop->accounts, $this->shop->orders), $this->shop->accountMail);
    }

    public function testANewAccountIsWelcomedWithTheWayToIt(): void
    {
        $this->emails->welcome(7, 'ada@example.com', 'Ada', 'https://shop.test/account/');

        self::assertSame(['ada@example.com: [Lamp Shop] Your account is ready'], $this->shop->mail->summary());
        self::assertStringContainsString('Welcome, Ada', $this->shop->mail->emails[0]->html);
        self::assertStringContainsString('href="https://shop.test/account/"', $this->shop->mail->emails[0]->html);
        self::assertSame('account_welcome', $this->shop->mail->emails[0]->kind);
        self::assertStringNotContainsString('Set your password', $this->shop->mail->emails[0]->html, 'they just chose one');
    }

    public function testWhatTheStaffSendIsInTheCustomersLanguageAndSaysWhereToSetAPassword(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $record = $this->shop->accounts->accounts[$ada];
        $this->shop->accounts->accounts[$ada] = new CustomerRecord($ada, $record->email, $record->firstName, $record->lastName, $record->registeredAt, locale: 'de_DE');
        $this->shop->languages->locale = 'bg_BG';

        self::assertTrue($this->emails->welcomeByStaff($ada, 'ada@example.com', 'Ada'));
        $this->emails->confirm('eve@example.com', 'Eve', 'https://shop.test/account/', new \DateTimeImmutable('+1 day'), invited: true);
        $this->emails->confirm('eve@example.com', 'Eve', 'https://shop.test/account/', new \DateTimeImmutable('+1 day'));

        self::assertSame(['de_DE', null, 'bg_BG'], $this->shop->languages->switched, 'their own, the site\'s, and for a visitor the page\'s');
        self::assertStringContainsString('Set your password', $this->shop->mail->emails[0]->html);
    }

    public function testTheShopTurnsTheWelcomeOff(): void
    {
        $this->shop->emailSettings->save(new EmailSettings(disabled: [EmailKind::AccountWelcome]));

        $this->emails->welcome(7, 'ada@example.com', 'Ada', 'https://shop.test/account/');

        self::assertSame([], $this->shop->mail->summary());
    }
}
