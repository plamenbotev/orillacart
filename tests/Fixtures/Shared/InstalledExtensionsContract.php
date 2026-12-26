<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Tests\Fixtures\Extension\ConfirmingPayGateway;
use OrillaCart\Tests\Fixtures\Extension\TestPayGateway;
use PHPUnit\Framework\TestCase;

/**
 * What every source of what the shop has through the extension API does, the add-ons' registry and the tests' alike
 * (PLAN 1160), shown on payment gateways and cart rules: the built-in gateways first, then the add-ons' in the order
 * they registered; of two with the same id the first, and none whose id is not lowercase letters, digits and
 * underscores, up to 40, starting with a letter.
 */
abstract class InstalledExtensionsContract extends TestCase
{
    /**
     * What the shop has with these built in, and an add-on that registers these gateways, then these rules.
     *
     * @param list<PaymentGateway> $builtInGateways
     * @param list<PaymentGateway> $gateways
     * @param list<CartRule>       $cartRules
     */
    abstract protected function extensions(array $builtInGateways, array $gateways, array $cartRules): InstalledExtensions;

    public function testTheBuiltInGatewaysComeFirstThenTheAddOnsInTheOrderTheyRegistered(): void
    {
        $extensions = $this->extensions([new ConfirmingPayGateway()], [new TestPayGateway()], [self::rule('contract_b'), self::rule('contract_a')]);

        self::assertSame([ConfirmingPayGateway::ID, TestPayGateway::ID], self::ids($extensions->paymentGateways(), [ConfirmingPayGateway::ID, TestPayGateway::ID]));
        self::assertSame(['contract_b', 'contract_a'], self::ids($extensions->cartRules(), ['contract_a', 'contract_b']), 'as registered, not by id');
    }

    public function testOfTwoGatewaysWithTheSameIdTheFirstIsKeptAndEveryRuleIsAsked(): void
    {
        $builtIn = new TestPayGateway();
        $first = self::rule('contract_rule');
        $extensions = $this->extensions([$builtIn], [new TestPayGateway()], [$first, self::rule('contract_other'), self::rule('contract_rule')]);

        $gateways = array_values(array_filter($extensions->paymentGateways(), static fn(PaymentGateway $gateway): bool => $gateway->id() === TestPayGateway::ID));
        self::assertCount(1, $gateways, 'an add-on cannot take the place of a gateway built in');
        self::assertSame($builtIn, $gateways[0]);
        $rules = array_values(array_filter($extensions->cartRules(), static fn(CartRule $rule): bool => str_starts_with($rule->id(), 'contract_')));
        self::assertSame(['contract_rule', 'contract_other', 'contract_rule'], array_map(static fn(CartRule $rule): string => $rule->id(), $rules));
        self::assertSame($first, $rules[0]);
    }

    /** A rule is there to refuse: left out for its id, the shop would sell what it keeps back. */
    public function testARuleWithAnIdOutsideTheShapeIsAskedAllTheSame(): void
    {
        $ids = ['Contract_caps', 'contract-dash', '1contract', '', 'contract_' . str_repeat('x', 32), 'contract ok', 'contract_' . str_repeat('x', 31)];
        $extensions = $this->extensions([], [], array_map(self::rule(...), $ids));

        self::assertSame($ids, self::ids($extensions->cartRules(), $ids));
    }

    private static function rule(string $id): CartRule
    {
        return new class ($id) implements CartRule {
            public function __construct(private readonly string $id) {}

            public function id(): string
            {
                return $this->id;
            }

            public function check(CheckedCart $cart): array
            {
                return [];
            }
        };
    }

    /**
     * @param list<PaymentGateway|CartRule> $registered
     * @param list<string>                  $own        the test's ids: a site's add-ons may register others
     *
     * @return list<string>
     */
    private static function ids(array $registered, array $own): array
    {
        return array_values(array_filter(array_map(static fn(PaymentGateway|CartRule $item): string => $item->id(), $registered), static fn(string $id): bool => \in_array($id, $own, true)));
    }
}
