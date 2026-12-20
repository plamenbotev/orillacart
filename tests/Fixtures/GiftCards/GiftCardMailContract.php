<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\GiftCards;

use OrillaCart\GiftCards\Application\Dto\GiftCardLetter;
use OrillaCart\GiftCards\Application\GiftCardMail;
use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Domain\GiftCardCode;
use OrillaCart\GiftCards\Domain\GiftCardRecipient;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What the email that brings a gift card does, the site's and the tests' alike (PLAN 1160): it goes once to whom the
 * card is for and says so; sent inside a transaction it goes with the transaction kept, and never with one rolled
 * back, though it was taken.
 */
abstract class GiftCardMailContract extends TestCase
{
    protected const string TO = 'linus@mail-contract.org';

    abstract protected function mail(): GiftCardMail;

    /** Runs the work in one of the shop's transactions; it is rolled back when the work throws. */
    abstract protected function inTransaction(\Closure $work): void;

    /** @return list<string> to whom what was sent went, so far */
    abstract protected function reached(): array;

    /** Sends what was queued with a kept transaction, as the shop's worker does. */
    abstract protected function sendQueued(): void;

    /** The shop switches these kinds of email off. */
    abstract protected function switchOff(EmailKind ...$kinds): void;

    public function testTheCardGoesOnceToWhomItIsFor(): void
    {
        self::assertTrue($this->mail()->send(self::letter()), 'it went out');
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours());
    }

    public function testInsideATransactionItGoesWithItKeptAndNeverWithItRolledBack(): void
    {
        $mail = $this->mail();
        try {
            $this->inTransaction(static function () use ($mail): void {
                self::assertTrue($mail->send(self::letter()), 'taken');

                throw new \DomainException('The order could not be saved.');
            });
        } catch (\DomainException) {
        }
        $this->sendQueued();
        self::assertSame([], $this->ours(), 'not with the transaction rolled back');

        $this->inTransaction(static fn() => $mail->send(self::letter()));
        $this->sendQueued();
        self::assertSame([self::TO], $this->ours(), 'with the transaction kept');
    }

    private static function letter(): GiftCardLetter
    {
        $code = GiftCardCode::generate();
        $card = GiftCard::issue($code, Money::of('25.00'), 'EUR', new \DateTimeImmutable('2026-12-20 10:00:00 UTC'), new \DateTimeImmutable('2027-12-20 10:00:00 UTC'), new GiftCardRecipient('Linus', self::TO, 'Happy holidays'));

        return GiftCardLetter::ofBalance($card, $code, null, new \DateTimeZone('UTC'));
    }

    /** PLAN 1201: a card the shop does not email is not sent, and the caller is told so. */
    public function testTheCardIsNotSentWhenTheShopSwitchedItsEmailOff(): void
    {
        $this->switchOff(EmailKind::GiftCard);

        self::assertFalse($this->mail()->send(self::letter()));
        $this->sendQueued();
        self::assertSame([], $this->ours());
    }

    /** @return list<string> */
    private function ours(): array
    {
        return array_values(array_filter($this->reached(), static fn(string $to): bool => $to === self::TO));
    }
}
