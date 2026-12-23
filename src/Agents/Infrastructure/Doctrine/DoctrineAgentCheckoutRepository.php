<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineAgentCheckoutRepository implements AgentCheckoutRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    /**
     * Read anew when this entity manager holds it already: the order that completes it is recorded by whatever
     * placed it, which may be another process than the one the agent asks (a long-running worker, a test's).
     */
    public function find(string $id): ?AgentCheckout
    {
        if (preg_match('/^' . AgentCheckout::ID_PATTERN . '$/D', $id) !== 1) {
            return null;
        }
        $held = $this->entityManager->getUnitOfWork()->tryGetById($id, AgentCheckout::class);
        if ($held instanceof AgentCheckout) {
            $this->entityManager->refresh($held);

            return $held;
        }

        return $this->entityManager->find(AgentCheckout::class, $id);
    }

    public function forHandover(string $handoverId): ?AgentCheckout
    {
        if (preg_match('/^' . AgentCheckout::HANDOVER_PATTERN . '$/D', $handoverId) !== 1) {
            return null;
        }
        $found = $this->entityManager->getRepository(AgentCheckout::class)->findOneBy(['handoverId' => $handoverId]);

        // As it is now, for the reason find() reads it anew.
        return $found === null ? null : $this->find($found->id());
    }

    public function forCart(int $cartId): ?AgentCheckout
    {
        return $this->entityManager->getRepository(AgentCheckout::class)->findOneBy(['cartId' => $cartId], ['createdAt' => 'DESC']);
    }

    public function all(): iterable
    {
        /** @var iterable<AgentCheckout> */
        return $this->entityManager->createQuery('SELECT c FROM ' . AgentCheckout::class . ' c ORDER BY c.createdAt ASC')->toIterable();
    }

    public function ofOrder(int $orderId): array
    {
        /** @var list<AgentCheckout> */
        return $this->entityManager->getRepository(AgentCheckout::class)->findBy(['orderId' => $orderId]);
    }

    public function save(AgentCheckout $checkout): void
    {
        $this->entityManager->persist($checkout);
        $this->entityManager->flush();
    }

    public function forgetOlderThan(\DateTimeImmutable $before): int
    {
        $removed = $this->entityManager->createQueryBuilder()->delete(AgentCheckout::class, 'c')
            ->where('c.expiresAt < :before AND c.orderId IS NULL')->setParameter('before', $before)
            ->getQuery()->execute();
        $this->loaded->reread(AgentCheckout::class);

        return \is_int($removed) ? $removed : 0;
    }

    public function orderedBefore(\DateTimeImmutable $before, int $limit): array
    {
        /** @var list<AgentCheckout> */
        return $this->entityManager->createQuery('SELECT c FROM ' . AgentCheckout::class . ' c WHERE c.expiresAt < :before AND c.orderId IS NOT NULL AND c.shown IS NOT NULL ORDER BY c.expiresAt ASC')
            ->setParameter('before', $before)->setMaxResults($limit)->getResult();
    }

    public function leaveCartStage(AgentCheckout $session, \DateTimeImmutable $now): bool
    {
        $changed = $this->entityManager->createQuery('UPDATE ' . AgentCheckout::class . ' c SET c.version = c.version + 1, c.cart = false WHERE c.id = :id AND c.cart = true')
            ->setParameter('id', $session->id())->execute();
        // The statement went past the session this request holds, and moved its version: read it again, or its
        // own save would be refused as a change made meanwhile (design 79).
        $this->entityManager->refresh($session);
        if ($changed !== 1) {
            return false;
        }
        $session->leftCartStage($now);
        $this->save($session);

        return true;
    }

    public function forgetOfOrder(int $orderId): void
    {
        $this->entityManager->createQueryBuilder()->delete(AgentCheckout::class, 'c')
            ->where('c.orderId = :order')->setParameter('order', $orderId)
            ->getQuery()->execute();
        $this->loaded->reread(AgentCheckout::class);
    }
}
