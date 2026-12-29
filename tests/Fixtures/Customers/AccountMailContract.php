<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Notifications\Domain\EmailKind;
use PHPUnit\Framework\TestCase;

/**
 * What the emails of signing up do, the site's and the tests' alike (PLAN 1160): each goes to the one address it is
 * for, once; sent inside a transaction it goes with the transaction kept, and never with one rolled back.
 */
abstract class AccountMailContract extends TestCase
{
    protected const string TO = 'grace@mail-contract.org';

    abstract protected function mail(): AccountMail;

    /** Runs the work in one of the shop's transactions; it is rolled back when the work throws. */
    abstract protected function inTransaction(\Closure $work): void;

    /** @return list<string> to whom what was sent went, so far */
    abstract protected function reached(): array;

    /** Sends what was queued with a kept transaction, as the shop's worker does. */
    abstract protected function sendQueued(): void;

    /** The shop switches these kinds of email off. */
    abstract protected function switchOff(EmailKind ...$kinds): void;

    public function testEachEmailGoesOnceToTheAddressItIsFor(): void
    {
        $mail = $this->mail();
        $mail->confirm(self::TO, 'Grace', 'https://shop.example.org/account/?orillacart_account=abc', new \DateTimeImmutable('+1 day'));
        $mail->confirm(self::TO, 'Grace', 'https://shop.example.org/account/?orillacart_account=abc', new \DateTimeImmutable('+1 day'), invited: true);
        $mail->exists(self::TO, 'https://shop.example.org/wp-login.php', 'https://shop.example.org/wp-login.php?action=lostpassword');
        $mail->welcome(7, self::TO, 'Grace', 'https://shop.example.org/account/');
        $this->sendQueued();

        self::assertSame([self::TO, self::TO, self::TO, self::TO], $this->ours());
    }

    public function testInsideATransactionTheyGoWithItKeptAndNeverWithItRolledBack(): void
    {
        $mail = $this->mail();
        $this->inTransaction(static fn() => $mail->exists(self::TO, 'https://shop.example.org/wp-login.php', 'https://shop.example.org/wp-login.php?action=lostpassword'));
        try {
            $this->inTransaction(static function () use ($mail): void {
                $mail->welcome(7, self::TO, 'Grace', 'https://shop.example.org/account/');

                throw new \DomainException('The account could not be saved.');
            });
        } catch (\DomainException) {
        }
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours(), 'the kept one alone');
    }

    public function testTheStaffHearThatTheirWelcomeWent(): void
    {
        self::assertTrue($this->mail()->welcomeByStaff(7, self::TO, 'Grace'));
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours());
    }

    /** PLAN 1201: the welcome is the shop's to switch off; the emails that make the account are not. */
    public function testTheWelcomeTheShopSwitchedOffIsNotSent(): void
    {
        $this->switchOff(EmailKind::AccountWelcome);
        $mail = $this->mail();
        $mail->welcome(7, self::TO, 'Grace', 'https://shop.example.org/account/');
        self::assertFalse($mail->welcomeByStaff(7, self::TO, 'Grace'), 'whoever asked is told');
        $mail->confirm(self::TO, 'Grace', 'https://shop.example.org/account/?orillacart_account=abc', new \DateTimeImmutable('+1 day'));
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours(), 'the confirming email alone');
    }

    /** @return list<string> */
    private function ours(): array
    {
        return array_values(array_filter($this->reached(), static fn(string $to): bool => $to === self::TO));
    }
}
