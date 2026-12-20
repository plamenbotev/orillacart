<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;

final readonly class DoctrineCouponRepository implements CouponRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'advertised_coupons';

    public function __construct(private EntityManagerInterface $entityManager) {}

    public function find(int $id): ?Coupon
    {
        return $this->entityManager->find(Coupon::class, $id);
    }

    public function findByCodes(array $codes, bool $lock = false): array
    {
        if ($codes === []) {
            return [];
        }
        $query = $this->entityManager->createQuery('SELECT c FROM ' . Coupon::class . ' c WHERE c.code IN (:codes) ORDER BY c.id')
            ->setParameter('codes', $codes);
        // Locked, SELECT … FOR UPDATE: the counts as they are now, held until the transaction ends.
        $result = $lock ? LockedReads::all($this->entityManager, Coupon::class, $query) : $query->getResult();
        $found = [];
        foreach (\is_array($result) ? $result : [] as $coupon) {
            if ($coupon instanceof Coupon) {
                $found[$coupon->code()] = $coupon;
            }
        }

        return $found;
    }

    public function search(?string $search, int $page, int $perPage, bool $automatic = false): array
    {
        $builder = $this->entityManager->createQueryBuilder()->select('c')->from(Coupon::class, 'c')
            ->where('c.automatic = :automatic')->setParameter('automatic', $automatic);
        if ($search !== null && trim($search) !== '') {
            $builder->andWhere('c.code LIKE :search OR c.description LIKE :search')->setParameter('search', '%' . addcslashes(trim($search), '%_\\') . '%');
        }
        $count = (clone $builder)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
        /** @var list<Coupon> $coupons */
        $coupons = $builder->orderBy('c.id', 'DESC')->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getResult();

        return [$coupons, is_numeric($count) ? (int) $count : 0];
    }

    public function automatic(): array
    {
        /** @var list<Coupon> */
        return $this->entityManager->getRepository(Coupon::class)->findBy(['automatic' => true, 'active' => true], ['id' => 'ASC']);
    }

    public function advertised(): array
    {
        // Every card's Product promotions block asks.
        /** @var list<Coupon> */
        return $this->kept(fn(): mixed => $this->entityManager->getRepository(Coupon::class)->findBy(['advertised' => true, 'active' => true], ['id' => 'ASC']));
    }

    public function firstOrderOnlyIds(): array
    {
        $ids = $this->entityManager->createQuery('SELECT c.id FROM ' . Coupon::class . ' c WHERE c.firstOrderOnly = true')->getSingleColumnResult();

        return array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
    }

    public function save(Coupon $coupon): void
    {
        $this->entityManager->persist($coupon);
        $this->entityManager->flush();
        $this->forget();
    }

    public function delete(Coupon $coupon): void
    {
        $this->entityManager->remove($coupon);
        $this->entityManager->flush();
        $this->forget();
    }
}
