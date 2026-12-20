<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence\Doctrine;

use Doctrine\ORM\Events;

/**
 * A repository's list read once per request: kept in WordPress's cache for this request only (never a persistent
 * object cache), which a worker empties between rounds and a site of a network has its own of. Forgotten when the
 * repository saves, and when the entity manager forgets what it loaded (a rollback, a worker's round).
 *
 * The class using it has an `$entityManager` and names its list in `CACHE_KEY`.
 */
trait KeptForTheRequest
{
    private const string REQUEST_GROUP = 'orillacart_request';

    /** @internal Doctrine's, when the entity manager forgets what it loaded */
    public function onClear(): void
    {
        $this->forget();
    }

    /**
     * @param \Closure(): mixed $read the query's result, a list
     *
     * @return array<mixed>
     */
    private function kept(\Closure $read): array
    {
        wp_cache_add_non_persistent_groups([self::REQUEST_GROUP]);
        $kept = wp_cache_get(self::CACHE_KEY, self::REQUEST_GROUP);
        if (!\is_array($kept)) {
            // Heard from a read on (adding it again changes nothing), not from when the repository is made: that
            // would start the database layer on requests that read nothing here (PLAN 1026).
            $this->entityManager->getEventManager()->addEventListener(Events::onClear, $this);
            $kept = $read();
            $kept = \is_array($kept) ? $kept : [];
            wp_cache_set(self::CACHE_KEY, $kept, self::REQUEST_GROUP);
        }

        return $kept;
    }

    private function forget(): void
    {
        wp_cache_delete(self::CACHE_KEY, self::REQUEST_GROUP);
    }
}
