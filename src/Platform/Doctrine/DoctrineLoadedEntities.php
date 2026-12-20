<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrineLoadedEntities implements LoadedEntities
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function forget(): void
    {
        $this->entityManager->clear();
    }

    public function reread(string ...$classes): void
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        foreach ($classes as $class) {
            $metadata = $this->entityManager->getClassMetadata($class);
            $loaded = [];
            foreach ($unitOfWork->getIdentityMap()[$metadata->rootEntityName] ?? [] as $entity) {
                if ($entity instanceof $class && $unitOfWork->getEntityState($entity) === UnitOfWork::STATE_MANAGED) {
                    $loaded[] = $entity;
                }
            }
            if ($loaded === []) {
                continue;
            }
            // Doctrine's refresh() of a row that is gone changes nothing and says nothing (PLAN 1160): which rows
            // are still there is asked first, so a statement that deleted rows leaves no copy of them to be found.
            $id = $metadata->getSingleIdentifierFieldName();
            $kept = array_map(self::text(...), $this->entityManager->createQueryBuilder()->select("e.{$id}")->from($class, 'e')
                ->where("e.{$id} IN (:ids)")->setParameter('ids', array_map(static fn(object $entity): mixed => $unitOfWork->getSingleIdentifierValue($entity), $loaded))
                ->getQuery()->getSingleColumnResult());
            foreach ($loaded as $entity) {
                if (\in_array(self::text($unitOfWork->getSingleIdentifierValue($entity)), $kept, true)) {
                    $this->entityManager->refresh($entity);
                } else {
                    // Its row is gone: saving it would write nothing, or bring it back.
                    $this->letGo($entity);
                }
            }
        }
    }

    /**
     * Lets go of an entity whose row is gone, and of the entities loaded in its collections: their rows went with it
     * (the database's foreign keys cascade), and one still loaded would point at an entity no longer known, which
     * the next flush takes for a new one to insert.
     */
    private function letGo(object $entity): void
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        if (!$unitOfWork->isInIdentityMap($entity)) {
            return;
        }
        $metadata = $this->entityManager->getClassMetadata($entity::class);
        $this->entityManager->detach($entity);
        foreach ($metadata->getAssociationNames() as $association) {
            if (!$metadata->isCollectionValuedAssociation($association)) {
                continue;
            }
            $children = $metadata->getFieldValue($entity, $association);
            if (!$children instanceof Collection || ($children instanceof PersistentCollection && !$children->isInitialized())) {
                continue;
            }
            foreach ($children as $child) {
                if (\is_object($child)) {
                    $this->letGo($child);
                }
            }
        }
    }

    /** An id as text, as the database's and the entity's compare alike. */
    private static function text(mixed $id): string
    {
        return \is_scalar($id) ? (string) $id : '';
    }
}
