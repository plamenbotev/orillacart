<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Payment\Domain\PaymentMethod;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Domain\PaymentMethodTexts;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's payment methods does, MySQL's and the tests' alike (PLAN 1160): the methods come
 * by position, then by gateway, as a change moves them; one is found by its gateway; and a gateway has one method.
 */
abstract class PaymentMethodRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    abstract protected function methods(): PaymentMethodRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testTheMethodsComeByPositionThenGatewayAndOneIsFoundByItsGateway(): void
    {
        $methods = $this->methods();
        self::assertNull($methods->findByGateway('contract_1160_none'));

        $this->saved(new PaymentMethod('contract_1160_c', 'C', position: 900_001));
        $b = $this->saved(new PaymentMethod('contract_1160_b', 'B', position: 900_002));
        $this->saved(new PaymentMethod('contract_1160_a', 'A', position: 900_002));

        self::assertSame(['contract_1160_c', 'contract_1160_a', 'contract_1160_b'], $this->mine());
        $found = $methods->findByGateway('contract_1160_b');
        self::assertSame('B', $found?->name());
        self::assertNotNull($b->id(), 'an id once saved');

        $b->change('B moved', false, 900_000, [], new PaymentMethodTexts(), []);
        $this->saved($b);

        self::assertSame(['contract_1160_b', 'contract_1160_c', 'contract_1160_a'], $this->mine(), 'a change moves it');
        self::assertSame('B moved', $methods->findByGateway('contract_1160_b')?->name());
    }

    public function testAGatewayHasOneMethod(): void
    {
        $this->saved(new PaymentMethod('contract_1160_once', 'Once'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved(new PaymentMethod('contract_1160_once', 'Twice'));
    }

    /** PLAN 1194: a payment method is saved in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $methods = $this->methods();

        self::assertRefusedOutsideATransaction([
            'save' => static fn() => $methods->save(new PaymentMethod('contract_1160_outside', 'Outside')),
        ]);
        self::assertNull($methods->findByGateway('contract_1160_outside'), 'nothing kept');
    }

    /** @return list<string> the gateways of this contract's methods, in the order all() gives them */
    private function mine(): array
    {
        return array_values(array_filter(array_map(static fn(PaymentMethod $method): string => $method->gateway(), $this->methods()->all()), static fn(string $gateway): bool => str_starts_with($gateway, 'contract_1160_')));
    }

    private function saved(PaymentMethod $method): PaymentMethod
    {
        $methods = $this->methods();
        $this->inTransaction(static fn() => $methods->save($method));

        return $method;
    }
}
