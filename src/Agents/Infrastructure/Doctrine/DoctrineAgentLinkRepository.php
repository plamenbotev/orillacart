<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Agents\Domain\AgentLink;
use OrillaCart\Agents\Domain\AgentLinkRepository;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineAgentLinkRepository implements AgentLinkRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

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
        $link = $this->entityManager->getRepository(AgentLink::class)->findOneBy(['tokens.accessHash' => $hash]);

        return $link?->grants($hash) === true ? $link : null;
    }

    public function forRefresh(string $hash): ?AgentLink
    {
        return $this->locked('tokens.refreshHash', $hash) ?? $this->locked('tokens.previousRefreshHash', $hash);
    }

    /**
     * Found under the row's lock, as it is now (PLAN 1070): a refresh that ran meanwhile may have rotated it, and
     * then it is found by the hash it had before.
     */
    private function locked(string $field, string $hash): ?AgentLink
    {
        return LockedReads::one($this->entityManager, AgentLink::class, $this->entityManager->createQueryBuilder()->select('t')->from(AgentLink::class, 't')
            ->where("t.{$field} = :hash")->setParameter('hash', $hash)->getQuery());
    }

    public function grant(int $customerId, string $clientId, string $platform, array $scopes, IssuedTokens $tokens, \DateTimeImmutable $now): void
    {
        $table = $this->entityManager->getClassMetadata(AgentLink::class)->getTableName();
        $this->entityManager->getConnection()->executeStatement(
            "INSERT INTO {$table} (customer_id, client_id, platform, scopes, access_hash, access_expires_at, refresh_hash, refresh_expires_at, created_at)"
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE version = version + 1, scopes = VALUES(scopes), access_hash = VALUES(access_hash), access_expires_at = VALUES(access_expires_at),'
            . ' refresh_hash = VALUES(refresh_hash), refresh_expires_at = VALUES(refresh_expires_at), previous_refresh_hash = NULL, rotated_at = NULL',
            [$customerId, $clientId, $platform, implode(' ', $scopes), $tokens->accessHash, UtcDateTimeType::text($tokens->accessExpiresAt), $tokens->refreshHash, UtcDateTimeType::text($tokens->refreshExpiresAt), UtcDateTimeType::text($now)],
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
        $this->loaded->reread(AgentLink::class);

        return \is_int($removed) ? $removed : 0;
    }

    public function removeExpired(\DateTimeImmutable $before): int
    {
        return $this->deleted('l.tokens.refreshExpiresAt < :value', $before);
    }

    private function deleted(string $where, int|\DateTimeImmutable $value): int
    {
        $removed = $this->entityManager->createQuery('DELETE FROM ' . AgentLink::class . ' l WHERE ' . $where)->setParameter('value', $value)->execute();
        $this->loaded->reread(AgentLink::class);

        return \is_int($removed) ? $removed : 0;
    }
}
