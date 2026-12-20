<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;
use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\CarrierRepository;

/**
 * The carriers with their rates, read once per request (a checkout asks for them several times); a save or a
 * removal reads them anew.
 */
final class DoctrineCarrierRepository implements CarrierRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'carriers';

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<Carrier> */
        return $this->kept(fn(): mixed => $this->entityManager->createQueryBuilder()
            ->select('c', 'r')
            ->from(Carrier::class, 'c')
            ->leftJoin('c.rates', 'r')
            ->orderBy('c.position')
            ->addOrderBy('c.name')
            ->addOrderBy('c.id')
            ->getQuery()
            ->getResult());
    }

    public function find(int $id): ?Carrier
    {
        return $this->entityManager->find(Carrier::class, $id);
    }

    public function save(Carrier $carrier): void
    {
        $this->entityManager->persist($carrier);
        $this->entityManager->flush();
        $this->forget();
    }

    public function remove(Carrier $carrier): void
    {
        $this->entityManager->remove($carrier);
        $this->entityManager->flush();
        $this->forget();
    }
}
