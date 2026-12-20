<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Tax\Application\Dto\TaxExemptionView;
use OrillaCart\Tax\Application\ExemptionMail;
use PHPUnit\Framework\TestCase;

/**
 * What the emails about tax exemption certificates do, the site's and the tests' alike (PLAN 1160): a certificate
 * received goes to the shop, one reviewed or running out to the customer, each once; sent inside a transaction they
 * go with the transaction kept, and never with one rolled back.
 */
abstract class ExemptionMailContract extends TestCase
{
    protected const string TO = 'hedy@mail-contract.org';

    abstract protected function mail(): ExemptionMail;

    /** Where the shop's own emails go. */
    abstract protected function shopAddress(): string;

    /** Runs the work in one of the shop's transactions; it is rolled back when the work throws. */
    abstract protected function inTransaction(\Closure $work): void;

    /** @return list<string> to whom what was sent went, so far */
    abstract protected function reached(): array;

    /** Sends what was queued with a kept transaction, as the shop's worker does. */
    abstract protected function sendQueued(): void;

    /** The shop switches these kinds of email off. */
    abstract protected function switchOff(EmailKind ...$kinds): void;

    public function testAReceivedCertificateGoesToTheShopAndTheOthersToTheCustomer(): void
    {
        $mail = $this->mail();
        $mail->received(self::exemption('pending'), 'Hedy Lamarr', self::TO);
        $this->sendQueued();
        self::assertSame([$this->shopAddress()], $this->ours(), 'to the shop');

        $mail->reviewed(self::exemption('approved'), self::TO, 'Hedy');
        $mail->expiring(self::exemption('approved'), self::TO, 'Hedy');
        $this->sendQueued();
        self::assertSame([$this->shopAddress(), self::TO, self::TO], $this->ours(), 'to the customer, once each');
    }

    public function testInsideATransactionTheyGoWithItKeptAndNeverWithItRolledBack(): void
    {
        $mail = $this->mail();
        try {
            $this->inTransaction(static function () use ($mail): void {
                $mail->reviewed(self::exemption('refused'), self::TO, 'Hedy');

                throw new \DomainException('The review could not be saved.');
            });
        } catch (\DomainException) {
        }
        $this->inTransaction(static fn() => $mail->expiring(self::exemption('approved'), self::TO, 'Hedy'));
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours(), 'the kept one alone');
    }

    /** PLAN 1201: each of these emails is the shop's to switch off, apart from the others. */
    public function testAnEmailTheShopSwitchedOffIsNotSent(): void
    {
        $this->switchOff(EmailKind::ExemptionReviewed, EmailKind::ExemptionReceived);
        $mail = $this->mail();
        $mail->received(self::exemption('pending'), 'Hedy Lamarr', self::TO);
        $mail->reviewed(self::exemption('approved'), self::TO, 'Hedy');
        $mail->expiring(self::exemption('approved'), self::TO, 'Hedy');
        $this->sendQueued();

        self::assertSame([self::TO], $this->ours(), 'the expiring one alone');
    }

    /** @return list<string> what went to the customer or the shop */
    private function ours(): array
    {
        return array_values(array_filter($this->reached(), fn(string $to): bool => \in_array($to, [self::TO, $this->shopAddress()], true)));
    }

    private static function exemption(string $status): TaxExemptionView
    {
        return new TaxExemptionView(987654, 987654, 'reseller', 'RS-CONTRACT', [], '2027-10-30', '', '2026-10-17T12:00:00+00:00', $status, $status === 'refused' ? 'Unreadable' : null);
    }
}
