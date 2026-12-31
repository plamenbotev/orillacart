<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineSubscriberRepository implements SubscriberRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    public function find(int $id): ?Subscriber
    {
        return $this->entityManager->find(Subscriber::class, $id);
    }

    public function findByEmail(string $email): ?Subscriber
    {
        return $this->entityManager->getRepository(Subscriber::class)->findOneBy(['email' => Subscriber::normalize($email)]);
    }

    public function isSubscribed(string $email): bool
    {
        // A scalar query sees withdrawals made by another request since the worker loaded the subscriber.
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(s.id)')->from(Subscriber::class, 's')
            ->where('s.email = :email')->setParameter('email', Subscriber::normalize($email))
            ->andWhere('s.unsubscribedAt IS NULL')->andWhere('s.pending = false')->getQuery()->getSingleScalarResult() > 0;
    }

    public function countSubscribed(): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(s.id)')->from(Subscriber::class, 's')
            ->where('s.unsubscribedAt IS NULL')->andWhere('s.pending = false')->getQuery()->getSingleScalarResult();
    }

    public function subscribed(int $afterId, int $limit): array
    {
        /** @var list<Subscriber> */
        return $this->entityManager->createQueryBuilder()->select('s')->from(Subscriber::class, 's')
            ->where('s.unsubscribedAt IS NULL')->andWhere('s.pending = false')->andWhere('s.id > :after')->setParameter('after', $afterId)
            ->orderBy('s.id', 'ASC')->setMaxResults($limit)->getQuery()->getResult();
    }

    public function unsubscribed(int $afterId, int $limit): array
    {
        /** @var list<Subscriber> */
        return $this->entityManager->createQueryBuilder()->select('s')->from(Subscriber::class, 's')
            ->where('s.unsubscribedAt IS NOT NULL')->andWhere('s.id > :after')->setParameter('after', $afterId)
            ->orderBy('s.id', 'ASC')->setMaxResults($limit)->getQuery()->getResult();
    }

    public function save(Subscriber $subscriber): void
    {
        $this->entityManager->persist($subscriber);
        $this->entityManager->flush();
    }

    public function remove(Subscriber $subscriber): void
    {
        $this->entityManager->remove($subscriber);
        $this->entityManager->flush();
    }

    public function forgetCustomer(int $customerId): void
    {
        $this->entityManager->createQuery('UPDATE ' . Subscriber::class . ' r SET r.version = r.version + 1, r.customerId = NULL WHERE r.customerId = :customer')->setParameter('customer', $customerId)->execute();
        $this->loaded->reread(Subscriber::class);
    }
}
