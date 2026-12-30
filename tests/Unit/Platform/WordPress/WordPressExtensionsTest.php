<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Version;
use OrillaCart\Payment\Application\Gateway\BankTransfer;
use OrillaCart\Payment\Application\Gateway\CashOnDelivery;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;

final class WordPressExtensionsTest extends TestCase
{
    public function testTheShopsOwnGatewaysComeFirstAndATakenOrMalformedIdIsLeftOutAndLogged(): void
    {
        $logger = new MemoryLogger();
        $extensions = LoneRegistry::with($logger, gateways: [new CashOnDelivery(), new BankTransfer(), self::gateway('bank_transfer'), self::gateway('Not An Id')]);

        self::assertSame(['cash_on_delivery', 'bank_transfer'], array_map(static fn(PaymentGateway $gateway): string => $gateway->id(), $extensions->paymentGateways()));
        self::assertSame(['error', 'error'], array_column($logger->records, 'level'));
        self::assertSame(Version::CURRENT, $extensions->version());
    }

    public function testEmailsTheOwnerMakesAreAskedForAnewEachTime(): void
    {
        $logger = new MemoryLogger();
        /** @var list<string> $ids */
        $ids = ['acme_1'];
        $extensions = LoneRegistry::with($logger, [function (Registry $registry) use (&$ids): void {
            $registry->ownEmail($this->email('acme_welcome'));
            $registry->ownEmailsFrom(function () use (&$ids): iterable {
                foreach ($ids as $id) {
                    yield $id === '' ? throw new \RuntimeException('No table') : $this->email($id);
                }
            });
        }]);
        $listed = static fn(): array => array_map(static fn(OwnEmail $email): string => $email->id(), $extensions->ownEmails());

        self::assertSame(['acme_welcome', 'acme_1'], $listed());
        $ids = ['acme_1', 'acme_2', 'acme_welcome', 'Not An Id'];
        self::assertSame(['acme_welcome', 'acme_1', 'acme_2'], $listed(), 'one made since is there, and a taken or malformed id is not');
        self::assertCount(2, $logger->records);
        $ids = ['acme_1', ''];
        self::assertSame(['acme_welcome', 'acme_1'], $listed(), 'a list that fails takes no other email with it');
        self::assertCount(3, $logger->records);
        $this->expectException(\LogicException::class);
        $extensions->ownEmailsFrom(static fn(): array => []);
    }

    private function email(string $id): OwnEmail
    {
        $email = self::createStub(OwnEmail::class);
        $email->method('id')->willReturn($id);

        return $email;
    }

    /** A rule is there to refuse: left out for its name, the shop would sell what it keeps back. */
    public function testEveryCartRuleIsAskedWhateverItsId(): void
    {
        $logger = new MemoryLogger();
        $extensions = LoneRegistry::with($logger, [static function (Registry $registry): void {
            foreach (['adults', 'adults', 'Not An Id', 'Not An Id'] as $id) {
                $registry->cartRule(new readonly class ($id) implements CartRule {
                    public function __construct(private string $id) {}

                    public function id(): string
                    {
                        return $this->id;
                    }

                    public function check(CheckedCart $cart): array
                    {
                        return [];
                    }
                });
            }
        }]);

        self::assertSame(['adults', 'adults', 'Not An Id', 'Not An Id'], array_map(static fn(CartRule $rule): string => $rule->id(), $extensions->cartRules()));
        self::assertCount(3, $logger->records);
        self::assertTrue($extensions->isTaken('cartRule', 'adults'));
        self::assertFalse($extensions->isTaken('cartRule', 'Not An Id'));
        $this->expectException(\LogicException::class);
        $extensions->isTaken('cart rule', 'adults');
    }

    public function testGatewaysAreRegisteredOnlyOnTheAction(): void
    {
        $extensions = LoneRegistry::with(new MemoryLogger());

        $this->expectException(\LogicException::class);
        $extensions->paymentGateway(self::gateway('late'));
    }

    private static function gateway(string $id): PaymentGateway
    {
        return new readonly class ($id) implements PaymentGateway {
            public function __construct(private string $id) {}

            public function id(): string
            {
                return $this->id;
            }

            public function defaultName(): string
            {
                return 'Gateway ' . $this->id;
            }

            public function settings(): array
            {
                return [];
            }

            public function notReady(Settings $settings, string $currency, int $decimals): ?string
            {
                return null;
            }

            public function start(PaymentSession $session, Settings $settings): PaymentStart
            {
                return PaymentStart::offline();
            }
        };
    }
}
