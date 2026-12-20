<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Payment\Domain\PaymentMethod;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;

/**
 * The payment methods, read once per request (a checkout asks for them several times); a save reads them anew.
 */
final class DoctrinePaymentMethodRepository implements PaymentMethodRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'payment_methods';

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<PaymentMethod> */
        return $this->kept(fn(): mixed => $this->entityManager->getRepository(PaymentMethod::class)->findBy([], ['position' => 'ASC', 'gateway' => 'ASC']));
    }

    public function findByGateway(string $gateway): ?PaymentMethod
    {
        return array_find($this->all(), static fn(PaymentMethod $method): bool => $method->gateway() === $gateway);
    }

    public function save(PaymentMethod $method): void
    {
        $this->entityManager->persist($method);
        $this->entityManager->flush();
        $this->forget();
    }
}
