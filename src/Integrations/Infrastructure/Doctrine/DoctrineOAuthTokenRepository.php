<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Integrations\Domain\OAuthToken;
use OrillaCart\Integrations\Domain\OAuthTokenRepository;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineOAuthTokenRepository implements OAuthTokenRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    public function withAccessHash(string $hash): ?OAuthToken
    {
        $token = $this->entityManager->getRepository(OAuthToken::class)->findOneBy(['tokens.accessHash' => $hash]);

        return $token?->grants($hash) === true ? $token : null;
    }

    public function forRefresh(string $hash): ?OAuthToken
    {
        return $this->locked('tokens.refreshHash', $hash) ?? $this->locked('tokens.previousRefreshHash', $hash);
    }

    /**
     * Found under the row's lock, as it is now (PLAN 1070): a refresh that ran meanwhile may have rotated it, and
     * then it is found by the hash it had before.
     */
    private function locked(string $field, string $hash): ?OAuthToken
    {
        return LockedReads::one($this->entityManager, OAuthToken::class, $this->entityManager->createQueryBuilder()->select('t')->from(OAuthToken::class, 't')
            ->where("t.{$field} = :hash")->setParameter('hash', $hash)->getQuery());
    }

    public function save(OAuthToken $token): void
    {
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function remove(OAuthToken $token): void
    {
        $this->entityManager->remove($token);
        $this->entityManager->flush();
    }

    public function removeFor(int $keyId, string $clientId): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(OAuthToken::class, 'token')
            ->where('IDENTITY(token.key) = :key AND token.clientId = :client')
            ->setParameter('key', $keyId)
            ->setParameter('client', $clientId)
            ->getQuery()
            ->execute();
        $this->loaded->reread(OAuthToken::class);
    }

    public function removeExpired(\DateTimeImmutable $before): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(OAuthToken::class, 'token')
            ->where('token.tokens.refreshExpiresAt < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute();
        $this->loaded->reread(OAuthToken::class);
    }
}
