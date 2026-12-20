<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineCartRepository implements CartRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    public function find(int $id, bool $lock = false): ?Cart
    {
        return $lock ? LockedReads::find($this->entityManager, Cart::class, $id) : $this->entityManager->find(Cart::class, $id);
    }

    public function findByToken(#[\SensitiveParameter] string $token, bool $lock = false): ?Cart
    {
        if ($lock) {
            return LockedReads::one($this->entityManager, Cart::class, $this->entityManager->createQuery('SELECT c FROM ' . Cart::class . ' c WHERE c.tokenHash = :hash')->setParameter('hash', IssuedTokens::digest($token)));
        }

        return $this->entityManager->getRepository(Cart::class)->findOneBy(['tokenHash' => IssuedTokens::digest($token)]);
    }

    public function findByRecoverToken(#[\SensitiveParameter] string $token, bool $lock = false): ?Cart
    {
        if ($lock) {
            return LockedReads::one($this->entityManager, Cart::class, $this->entityManager->createQuery('SELECT c FROM ' . Cart::class . ' c WHERE c.recoverHash = :hash')->setParameter('hash', IssuedTokens::digest($token)));
        }

        return $this->entityManager->getRepository(Cart::class)->findOneBy(['recoverHash' => IssuedTokens::digest($token)]);
    }

    public function findByCustomer(int $customerId, bool $lock = false): ?Cart
    {
        if ($lock) {
            return LockedReads::one($this->entityManager, Cart::class, $this->entityManager->createQuery('SELECT c FROM ' . Cart::class . ' c WHERE c.customerId = :customer ORDER BY c.updatedAt DESC, c.id DESC')->setParameter('customer', $customerId));
        }

        return $this->entityManager->getRepository(Cart::class)->findOneBy(['customerId' => $customerId], ['updatedAt' => 'DESC', 'id' => 'DESC']);
    }

    public function takeUnowned(int $cartId, int $customerId): bool
    {
        $taken = $this->entityManager->createQuery('UPDATE ' . Cart::class . ' c SET c.version = c.version + 1, c.customerId = :customer WHERE c.id = :id AND c.customerId IS NULL')
            ->setParameter('customer', $customerId)
            ->setParameter('id', $cartId)
            ->execute();
        // The statement went past the cart this request holds: it reads the row again.
        $this->loaded->reread(Cart::class);

        return $taken === 1;
    }

    public function save(Cart $cart): void
    {
        $this->entityManager->persist($cart);
        $this->entityManager->flush();
    }

    public function remove(Cart $cart): void
    {
        $this->entityManager->remove($cart);
        $this->entityManager->flush();
    }

    public function removeOfCustomer(int $customerId): void
    {
        // Lines go with their cart (ON DELETE CASCADE).
        $this->entityManager->createQueryBuilder()
            ->delete(Cart::class, 'c')
            ->where('c.customerId = :customer')
            ->setParameter('customer', $customerId)
            ->getQuery()
            ->execute();
        $this->loaded->reread(Cart::class);
    }

    public function removeUnchangedSince(\DateTimeImmutable $before): int
    {
        // Lines go with their cart (ON DELETE CASCADE).
        $removed = $this->entityManager->createQueryBuilder()
            ->delete(Cart::class, 'c')
            ->where('c.updatedAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
        $this->loaded->reread(Cart::class);

        return \is_int($removed) ? $removed : 0;
    }
}
