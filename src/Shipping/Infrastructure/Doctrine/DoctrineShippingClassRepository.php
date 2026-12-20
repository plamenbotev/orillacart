<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;
use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;

/**
 * The shipping classes, read once per request (a checkout asks for them several times); a save or a removal
 * reads them anew.
 */
final class DoctrineShippingClassRepository implements ShippingClassRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'shipping_classes';

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<ShippingClass> */
        return $this->kept(fn(): mixed => $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(ShippingClass::class, 'c')
            ->orderBy('c.name')
            ->addOrderBy('c.id')
            ->getQuery()
            ->getResult());
    }

    public function find(int $id): ?ShippingClass
    {
        return $this->entityManager->find(ShippingClass::class, $id);
    }

    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(ShippingClass::class, 'c')
            ->where('c.name = :name')
            ->setParameter('name', trim($name));
        if ($exceptId !== null) {
            $query->andWhere('c.id != :id')->setParameter('id', $exceptId);
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function save(ShippingClass $class): void
    {
        $this->entityManager->persist($class);
        $this->entityManager->flush();
        $this->forget();
    }

    public function remove(ShippingClass $class): void
    {
        $this->entityManager->remove($class);
        $this->entityManager->flush();
        $this->forget();
    }
}
