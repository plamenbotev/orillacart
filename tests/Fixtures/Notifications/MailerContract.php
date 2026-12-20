<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Mailer;
use PHPUnit\Framework\TestCase;

/**
 * What the shop's way to send an email does, the site's (its outbox on WordPress's mail) and the tests' alike
 * (design 79, PLAN 1160): outside a transaction the email goes at once; inside one it waits for the transaction,
 * goes once it is kept, and never when it is rolled back; it is taken either way.
 */
abstract class MailerContract extends TestCase
{
    protected const string TO = 'ada@mail-contract.org';

    abstract protected function mailer(): Mailer;

    /** Runs the work in one of the shop's transactions, the mailer's own; it is rolled back when the work throws. */
    abstract protected function inTransaction(\Closure $work): void;

    /** @return list<string> to whom what reached the mail system went, so far */
    abstract protected function reached(): array;

    /** Sends what was queued with a kept transaction, as the shop's worker does. */
    abstract protected function sendQueued(): void;

    public function testOutsideATransactionAnEmailGoesAtOnce(): void
    {
        self::assertTrue($this->mailer()->send(self::email('At once')));

        self::assertSame([self::TO], $this->ours());
    }

    public function testInsideOneItGoesOnceTheTransactionIsKept(): void
    {
        $mailer = $this->mailer();
        $this->inTransaction(function () use ($mailer): void {
            self::assertTrue($mailer->send(self::email('Kept')), 'taken');
            self::assertSame([], $this->ours(), 'not while the transaction is open');
        });
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours());
    }

    public function testAnEmailOfATransactionRolledBackNeverGoes(): void
    {
        $mailer = $this->mailer();
        try {
            $this->inTransaction(static function () use ($mailer): void {
                self::assertTrue($mailer->send(self::email('Rolled back')), 'taken');

                throw new \DomainException('The order could not be saved.');
            });
        } catch (\DomainException) {
        }
        $this->sendQueued();

        self::assertSame([], $this->ours());
    }

    /** @return list<string> what reached the mail system for the contract's address */
    private function ours(): array
    {
        return array_values(array_filter($this->reached(), static fn(string $to): bool => $to === self::TO));
    }

    private static function email(string $subject): Email
    {
        return new Email(self::TO, $subject, '<p>Hello</p>', 'Hello', 'Shop', 'shop@mail-contract.org', kind: 'mailer_contract');
    }
}
