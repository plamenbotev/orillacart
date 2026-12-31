<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Domain\MakerRepository;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;

/**
 * The makers of the shop's products, read once per request, as every product a page shows asks which of them made
 * it; a save or a delete reads them anew.
 */
final class DoctrineMakerRepository implements MakerRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'product_makers';

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<Maker> */
        return $this->kept(fn(): mixed => $this->entityManager->getRepository(Maker::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC']));
    }

    public function find(int $id): ?Maker
    {
        return $this->entityManager->find(Maker::class, $id);
    }

    public function save(Maker $maker): void
    {
        $this->entityManager->persist($maker);
        $this->entityManager->flush();
        $this->forget();
    }

    public function delete(Maker $maker): void
    {
        $this->entityManager->remove($maker);
        $this->entityManager->flush();
        $this->forget();
    }
}
