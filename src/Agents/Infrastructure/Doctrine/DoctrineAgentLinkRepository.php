<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Agents\Domain\AgentLink;
use OrillaCart\Agents\Domain\AgentLinkRepository;

final readonly class DoctrineAgentLinkRepository implements AgentLinkRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function find(int $id): ?AgentLink
    {
        return $this->entityManager->find(AgentLink::class, $id);
    }

    public function forPair(int $customerId, string $clientId): ?AgentLink
    {
        return $this->entityManager->getRepository(AgentLink::class)->findOneBy(['customerId' => $customerId, 'clientId' => $clientId]);
    }

    public function withAccessHash(string $hash): ?AgentLink
    {
        return $this->entityManager->getRepository(AgentLink::class)->findOneBy(['accessHash' => $hash]);
    }

    public function forRefresh(string $hash): ?AgentLink
    {
        $repository = $this->entityManager->getRepository(AgentLink::class);
        $link = $repository->findOneBy(['refreshHash' => $hash]) ?? $repository->findOneBy(['previousRefreshHash' => $hash]);
        if ($link === null) {
            return null;
        }
        // Read again under the row's lock: a refresh that ran meanwhile may have rotated it.
        $this->entityManager->refresh($link, LockMode::PESSIMISTIC_WRITE);

        return $link;
    }

    public function grant(int $customerId, string $clientId, string $platform, array $scopes, string $accessHash, \DateTimeImmutable $accessExpiresAt, string $refreshHash, \DateTimeImmutable $refreshExpiresAt, \DateTimeImmutable $now): void
    {
        $table = $this->entityManager->getClassMetadata(AgentLink::class)->getTableName();
        $this->entityManager->getConnection()->executeStatement(
            "INSERT INTO {$table} (customer_id, client_id, platform, scopes, access_hash, access_expires_at, refresh_hash, refresh_expires_at, created_at)"
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE scopes = VALUES(scopes), access_hash = VALUES(access_hash), access_expires_at = VALUES(access_expires_at),'
            . ' refresh_hash = VALUES(refresh_hash), refresh_expires_at = VALUES(refresh_expires_at), previous_refresh_hash = NULL, rotated_at = NULL',
            [$customerId, $clientId, $platform, implode(' ', $scopes), $accessHash, $accessExpiresAt->format('Y-m-d H:i:s'), $refreshHash, $refreshExpiresAt->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')],
        );
        // What this entity manager holds of the link is older than the row now.
        $held = $this->forPair($customerId, $clientId);
        if ($held !== null) {
            $this->entityManager->refresh($held);
        }
    }

    public function ofCustomer(int $customerId): array
    {
        return array_values($this->entityManager->getRepository(AgentLink::class)->findBy(['customerId' => $customerId], ['createdAt' => 'DESC', 'id' => 'DESC']));
    }

    public function save(AgentLink $link): void
    {
        $this->entityManager->persist($link);
        $this->entityManager->flush();
    }

    public function remove(AgentLink $link): void
    {
        $this->entityManager->remove($link);
        $this->entityManager->flush();
    }

    public function removeOfCustomer(int $customerId): int
    {
        return $this->deleted('l.customerId = :value', $customerId);
    }

    public function removeOutside(array $platforms): int
    {
        $query = $this->entityManager->createQuery('DELETE FROM ' . AgentLink::class . ' l' . ($platforms === [] ? '' : ' WHERE l.platform NOT IN (:platforms)'));
        if ($platforms !== []) {
            $query->setParameter('platforms', array_values($platforms), ArrayParameterType::STRING);
        }
        $removed = $query->execute();

        return \is_int($removed) ? $removed : 0;
    }

    public function removeExpired(\DateTimeImmutable $before): int
    {
        return $this->deleted('l.refreshExpiresAt < :value', $before);
    }

    private function deleted(string $where, int|\DateTimeImmutable $value): int
    {
        $removed = $this->entityManager->createQuery('DELETE FROM ' . AgentLink::class . ' l WHERE ' . $where)->setParameter('value', $value)->execute();

        return \is_int($removed) ? $removed : 0;
    }
}
