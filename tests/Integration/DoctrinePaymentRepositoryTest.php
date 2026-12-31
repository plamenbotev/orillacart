<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentRepository;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Payment\PaymentRepositoryContract;

/** The payments in MySQL, to the same contract as the tests' (InMemoryPaymentRepositoryTest). */
final class DoctrinePaymentRepositoryTest extends PaymentRepositoryContract
{
    use ContractInMySql;

    public function testTheReferenceAndMissingFormSurviveASecondRequest(): void
    {
        $payments = $this->payments();
        $at = new \DateTimeImmutable('2026-10-17 12:00:00 UTC');
        $payment = new Payment($this->order(), 'contract', Money::of('15'), 'EUR', $at);
        $payment->refer('form-1541');
        $payment->formNotSaved();
        $this->inTransaction(static fn() => $payments->save($payment));
        $this->forget();
        $kept = $payments->findByReference('contract', 'form-1541');
        self::assertNotNull($kept);
        self::assertTrue($kept->waitsWithoutForm());
        $kept->complete('paid-1541', $at);
        self::assertFalse($kept->waitsWithoutForm());
    }

    protected function payments(): PaymentRepository
    {
        return new DoctrinePaymentRepository($this->entities());
    }
}
