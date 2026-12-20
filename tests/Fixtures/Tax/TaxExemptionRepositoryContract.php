<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\ExemptionReason;
use OrillaCart\Tax\Domain\ExemptionStatus;
use OrillaCart\Tax\Domain\TaxExemption;
use OrillaCart\Tax\Domain\TaxExemptionRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of customers' tax exemptions does, MySQL's and the tests' alike (PLAN 1160): each customer's
 * newest first, what a review and a reminder change kept, the approved ones running out on given days and not
 * reminded yet found in the order they came, and a customer's all taken away at once, the loaded ones too.
 */
abstract class TaxExemptionRepositoryContract extends TestCase
{
    /** Customers no shop has. */
    protected const int CUSTOMER = 999_116_000;

    abstract protected function exemptions(): TaxExemptionRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testACustomersExemptionsAreNewestFirstWithWhatTheyHold(): void
    {
        $first = $this->saved(self::CUSTOMER, 'C-1', '2031-06-30');
        $second = $this->saved(self::CUSTOMER, 'C-2', null, ['US-TX', 'US']);
        $this->saved(self::CUSTOMER + 1, 'C-3', null);
        $this->forget();
        $exemptions = $this->exemptions();

        self::assertSame([$second, $first], self::ids($exemptions->ofCustomer(self::CUSTOMER)));
        self::assertSame([], $exemptions->ofCustomer(self::CUSTOMER + 2));
        $found = self::kept($exemptions->find($second));
        self::assertSame([self::CUSTOMER, ExemptionReason::Resale, 'C-2', ['US-TX', 'US'], null, 'For resale', ExemptionStatus::Approved], [$found->customerId(), $found->reason(), $found->certificate(), $found->regions(), $found->expiresOn(), $found->note(), $found->status()]);
        self::assertSame('2031-06-30', self::kept($exemptions->find($first))->expiresOn()?->format('Y-m-d'));
        self::assertNull($exemptions->find($second + 1_000_000));
    }

    public function testAReviewAndAReminderAreKept(): void
    {
        $exemptions = $this->exemptions();
        $sent = new TaxExemption(self::CUSTOMER, ExemptionReason::Nonprofit, 'N-1', [], null, '', new \DateTimeImmutable('2030-01-01 10:00:00 UTC'));
        $sent->sentByCustomer('a-key', 'certificate.pdf', 'application/pdf');
        $this->inTransaction(static fn() => $exemptions->save($sent));
        $refused = new TaxExemption(self::CUSTOMER, ExemptionReason::Other, 'O-1', [], null, '', new \DateTimeImmutable('2030-01-01 10:00:00 UTC'));
        $refused->sentByCustomer('b-key', 'scan.png', 'image/png');
        $this->inTransaction(static fn() => $exemptions->save($refused));
        $this->forget();

        $found = self::kept($exemptions->find($sent->id()));
        self::assertSame([ExemptionStatus::Pending, ['key' => 'a-key', 'name' => 'certificate.pdf', 'type' => 'application/pdf']], [$found->status(), $found->file()]);
        $found->approve(new \DateTimeImmutable('2030-01-02 09:00:00 UTC'), ['US-NY'], new \DateTimeImmutable('2031-12-31'), true);
        $found->reminded(new \DateTimeImmutable('2031-12-01 08:00:00 UTC'));
        $other = self::kept($exemptions->find($refused->id()));
        $other->refuse('The scan cannot be read.', new \DateTimeImmutable('2030-01-02 09:30:00 UTC'));
        $this->inTransaction(static function () use ($exemptions, $found, $other): void {
            $exemptions->save($found);
            $exemptions->save($other);
        });
        $this->forget();

        $found = self::kept($exemptions->find($sent->id()));
        self::assertSame([ExemptionStatus::Approved, ['US-NY'], '2031-12-31', '2030-01-02 09:00:00', '2031-12-01 08:00:00'], [$found->status(), $found->regions(), $found->expiresOn()?->format('Y-m-d'), $found->reviewedAt()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $found->remindedAt()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        $other = self::kept($exemptions->find($refused->id()));
        self::assertSame([ExemptionStatus::Refused, 'The scan cannot be read.'], [$other->status(), $other->refusal()]);
    }

    public function testTheApprovedRunningOutAndNotRemindedAreFoundInTheOrderTheyCame(): void
    {
        $exemptions = $this->exemptions();
        $first = $this->saved(self::CUSTOMER, 'E-1', '2031-03-01');
        $last = $this->saved(self::CUSTOMER, 'E-2', '2031-03-31');
        $this->saved(self::CUSTOMER, 'E-3', '2031-04-01');
        $this->saved(self::CUSTOMER, 'E-4', null);
        $reminded = $this->saved(self::CUSTOMER, 'E-5', '2031-03-10');
        $pending = new TaxExemption(self::CUSTOMER, ExemptionReason::Resale, 'E-6', [], new \DateTimeImmutable('2031-03-15'), '', new \DateTimeImmutable('2030-01-01 10:00:00 UTC'));
        $pending->sentByCustomer('c-key', 'c.pdf', 'application/pdf');
        $this->inTransaction(static fn() => $exemptions->save($pending));
        $middle = $this->saved(self::CUSTOMER, 'E-7', '2031-03-15');
        $told = self::kept($exemptions->find($reminded));
        $told->reminded(new \DateTimeImmutable('2031-02-20 08:00:00 UTC'));
        $this->inTransaction(static fn() => $exemptions->save($told));
        $this->forget();

        $from = new \DateTimeImmutable('2031-03-01');
        $to = new \DateTimeImmutable('2031-03-31');
        self::assertSame([$first, $last, $middle], $this->own($exemptions->expiringBetween($from, $to, 50)), 'both days in, by id; neither the reminded, the waiting, the endless nor the later');
        self::assertSame([$first, $last], $this->own($exemptions->expiringBetween($from, $to, 2)), 'only as many as asked');
    }

    public function testACustomersExemptionsAreTakenAwayTogetherTheLoadedOnesToo(): void
    {
        $exemptions = $this->exemptions();
        $one = $this->saved(self::CUSTOMER, 'R-1', null);
        $two = $this->saved(self::CUSTOMER, 'R-2', null);
        $kept = $this->saved(self::CUSTOMER + 1, 'R-3', null);
        $this->forget();
        self::kept($exemptions->find($one));

        $this->inTransaction(static fn() => $exemptions->removeOfCustomer(self::CUSTOMER));

        self::assertNull($exemptions->find($one), 'not even the copy loaded before');
        self::assertNull($exemptions->find($two));
        self::assertSame([], $exemptions->ofCustomer(self::CUSTOMER));
        self::assertSame([$kept], self::ids($exemptions->ofCustomer(self::CUSTOMER + 1)), 'another customer\'s stay');

        $this->inTransaction(static fn() => $exemptions->remove(self::kept($exemptions->find($kept))));
        $this->forget();
        self::assertNull($exemptions->find($kept));
    }

    /** An exemption is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $exemptions = $this->exemptions();
        $kept = $this->saved(self::CUSTOMER, 'W-1', null);
        $found = self::kept($exemptions->find($kept));
        $refused = 0;
        foreach ([static fn() => $exemptions->save(new TaxExemption(self::CUSTOMER, ExemptionReason::Resale, 'W-2', [], null, '', new \DateTimeImmutable('2030-01-01 10:00:00 UTC'))), static fn() => $exemptions->remove($found)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertSame([$kept], self::ids($this->exemptions()->ofCustomer(self::CUSTOMER)), 'the refused save kept nothing, the refused remove took nothing away');
    }

    /**
     * An approved exemption of the customer's, as the shop enters one.
     *
     * @param list<string> $regions
     *
     * @return int its id
     */
    private function saved(int $customer, string $certificate, ?string $expiresOn, array $regions = []): int
    {
        $exemptions = $this->exemptions();
        $exemption = new TaxExemption($customer, ExemptionReason::Resale, $certificate, $regions, $expiresOn === null ? null : new \DateTimeImmutable($expiresOn), 'For resale', new \DateTimeImmutable('2030-01-01 10:00:00 UTC'));
        $this->inTransaction(static fn() => $exemptions->save($exemption));

        return $exemption->id();
    }

    /**
     * @param list<TaxExemption> $exemptions
     *
     * @return list<int>
     */
    private static function ids(array $exemptions): array
    {
        return array_map(static fn(TaxExemption $exemption): int => $exemption->id(), $exemptions);
    }

    /**
     * @param list<TaxExemption> $exemptions
     *
     * @return list<int> the ids of the test's own customer's, in the order given
     */
    private function own(array $exemptions): array
    {
        return self::ids(array_values(array_filter($exemptions, static fn(TaxExemption $exemption): bool => $exemption->customerId() === self::CUSTOMER)));
    }

    private static function kept(?TaxExemption $found): TaxExemption
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
