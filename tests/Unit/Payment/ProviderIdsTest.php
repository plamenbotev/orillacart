<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Domain\NotifiedEvent;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\ProviderId;
use OrillaCart\Shared\Domain\RuleViolation;
use PHPUnit\Framework\TestCase;

/**
 * A provider's id longer than the shop keeps is refused before anything changes (PLAN 1145). The database cut it
 * without a word, and the payment it named was never found again: its order stayed unpaid.
 */
final class ProviderIdsTest extends TestCase
{
    public function testAnIdAsLongAsItsColumnIsKept(): void
    {
        $payment = $this->payment();
        $payment->refer(str_repeat('r', ProviderId::LENGTH));
        $payment->complete(str_repeat('t', ProviderId::LENGTH), new \DateTimeImmutable());

        self::assertSame([ProviderId::LENGTH, ProviderId::LENGTH], [mb_strlen((string) $payment->reference()), mb_strlen((string) $payment->transactionId())]);
        self::assertSame(str_repeat('ж', ProviderId::LENGTH), ProviderId::kept(str_repeat('ж', ProviderId::LENGTH)), 'characters, as the column counts them, not bytes');
    }

    public function testALongerReferenceIsRefusedSayingWhatHappened(): void
    {
        try {
            $this->payment()->refer(str_repeat('r', ProviderId::LENGTH + 1));
            self::fail('A reference the database would cut was kept.');
        } catch (RuleViolation $e) {
            self::assertSame('orillacart_provider_id_too_long', $e->errorCode);
            self::assertSame('The payment provider gave an id of 101 characters, and the shop keeps at most 100. Nothing was recorded: ask whoever made the payment method to keep its ids shorter.', $e->getMessage());
        }
    }

    public function testALongerTransactionIsRefusedAndThePaymentIsLeftAsItWas(): void
    {
        $payment = $this->payment();
        foreach ([
            'completed' => static fn() => $payment->complete(str_repeat('t', 101), new \DateTimeImmutable()),
            'failed' => static fn() => $payment->fail(str_repeat('t', 101), new \DateTimeImmutable()),
            'held' => static fn() => $payment->hold(str_repeat('t', 101)),
        ] as $what => $settle) {
            try {
                $settle();
                self::fail("{$what}: a transaction the database would cut was kept.");
            } catch (RuleViolation) {
                self::assertSame([PaymentStatus::Pending, null], [$payment->status(), $payment->transactionId()], $what);
            }
        }
    }

    public function testARefundsAndANotificationsIdAreHeldToTheSameLength(): void
    {
        $refund = new Refund(1, 1, 'paypal', RefundMethod::Provider, Money::of('3'), 'EUR', [], false, false, '', null, new \DateTimeImmutable());
        try {
            $refund->complete(str_repeat('r', 101), new \DateTimeImmutable());
            self::fail('A refund\'s id the database would cut was kept.');
        } catch (RuleViolation) {
            self::assertTrue($refund->isOpen(), 'refused before it changed');
        }

        $this->expectException(RuleViolation::class);
        new NotifiedEvent('paypal', str_repeat('e', 101), new \DateTimeImmutable());
    }

    private function payment(): Payment
    {
        return new Payment(1, 'paypal', Money::of('10'), 'EUR', new \DateTimeImmutable());
    }
}
