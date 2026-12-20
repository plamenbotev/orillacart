<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Domain\PaymentMethod;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryPaymentMethodRepository implements PaymentMethodRepository
{
    use WrittenInTransactions;

    /** @var array<string, PaymentMethod> */
    private array $methods = [];

    public function all(): array
    {
        $methods = array_values($this->methods);
        usort($methods, static fn(PaymentMethod $a, PaymentMethod $b): int => [$a->position(), $a->gateway()] <=> [$b->position(), $b->gateway()]);

        return $methods;
    }

    public function findByGateway(string $gateway): ?PaymentMethod
    {
        return $this->methods[$gateway] ?? null;
    }

    public function save(PaymentMethod $method): void
    {
        $this->written('A payment method');
        MappedKeys::refuseDuplicate($method, $this->methods);
        if ($method->id() === null) {
            new \ReflectionProperty(PaymentMethod::class, 'id')->setValue($method, \count($this->methods) + 1);
        }
        $this->methods[$method->gateway()] = $method;
    }
}
