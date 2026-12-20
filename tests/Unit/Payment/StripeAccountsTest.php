<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Payment\Application\PaymentAccount;
use OrillaCart\Payment\Application\Stripe\StripeGateway;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\FakeStripeApi;
use OrillaCart\Tests\Fixtures\Payment\InMemoryStripeAccounts;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * PLAN 1125: a Stripe payment keeps the account it was made in, not only test or live: moving the shop to another
 * live Stripe account is noticed, and the old account's sessions are left alone rather than read as gone. Stripe
 * is asked once per secret key which account it is of (GET /v1/account), outside any transaction, and the answer
 * kept by a digest of the key, never the key. The account is never guessed: not from the key's shape (Stripe does
 * not document it), and not as the mode alone when Stripe cannot be asked.
 */
final class StripeAccountsTest extends TestCase
{
    private const string FIRST = 'sk_live_first';
    private const string ROLLED = 'sk_live_rolled';
    private const string OTHER = 'sk_live_other';

    private FakeStripeApi $api;
    private InMemoryStripeAccounts $accounts;
    private ImmediateTransactions $transactions;
    private StripeGateway $gateway;

    protected function setUp(): void
    {
        $this->api = new FakeStripeApi();
        $this->api->accounts = [self::FIRST => 'acct_1First', self::ROLLED => 'acct_1First', self::OTHER => 'acct_1Other', 'rk_test_first' => 'acct_1First'];
        $this->accounts = new InMemoryStripeAccounts();
        $this->transactions = new ImmediateTransactions();
        $this->gateway = new StripeGateway($this->api, new MockClock(), $this->accounts, $this->transactions);
    }

    public function testStripeIsAskedOncePerKeyAndTheAnswerKeptByADigest(): void
    {
        self::assertSame('live:acct_1First', $this->gateway->account(self::settings(self::FIRST)));
        self::assertSame('live:acct_1First', $this->gateway->account(self::settings(self::FIRST)));
        self::assertSame('test:acct_1First', $this->gateway->account(new Settings(['secret_key' => 'rk_test_first', 'sandbox' => true])));

        self::assertSame(['/v1/account', '/v1/account'], array_column($this->api->requests, 'path'), 'once for each key');
        self::assertNotContains(self::FIRST, array_keys($this->accounts->accounts), 'never the key itself');
        self::assertNotContains(self::FIRST, $this->accounts->accounts);
    }

    public function testMovingToAnotherLiveAccountIsNoticed(): void
    {
        $payment = $this->payment(PaymentAccount::of($this->gateway, self::settings(self::FIRST)));

        self::assertTrue(PaymentAccount::left($payment, $this->gateway, self::settings(self::OTHER)), 'another live account');
        self::assertFalse(PaymentAccount::left($payment, $this->gateway, self::settings(self::ROLLED)), 'a key rolled in the same account');
    }

    public function testAnAccountStripeCannotBeAskedAboutIsRefusedNotGuessed(): void
    {
        $this->api->reachable = false;
        try {
            PaymentAccount::of($this->gateway, self::settings(self::FIRST));
            self::fail('not the mode alone');
        } catch (PaymentProviderUnavailable $e) {
            self::assertStringContainsString('Stripe could not be reached', $e->getMessage() . $e->detail);
        }

        $this->api->reachable = true;
        $this->transactions->run(function (): void {
            try {
                $this->gateway->account(self::settings(self::FIRST));
                self::fail('Stripe is not asked inside a transaction');
            } catch (ProviderUnavailable $e) {
                self::assertStringContainsString('test the Stripe settings', $e->getMessage());
            }
        });

        $this->gateway->account(self::settings(self::FIRST));
        self::assertSame('live:acct_1First', $this->transactions->run(fn(): string => $this->gateway->account(self::settings(self::FIRST))), 'known once asked');
    }

    private function payment(?string $account): Payment
    {
        return new Payment(1, 'stripe', Money::of('10'), 'EUR', new \DateTimeImmutable('2026-12-01'), $account);
    }

    private static function settings(string $key): Settings
    {
        return new Settings(['secret_key' => $key, 'webhook_secret' => 'whsec_1']);
    }
}
