<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Shared\Persistence\LoadedEntities;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1026: the database layer starts when something is read or saved, not when a repository is made. A
 * repository is made for every request that is handed one, and most of them read nothing from it.
 */
final class RepositoriesStartNothingTest extends TestCase
{
    public function testMakingARepositoryStartsNoDatabaseLayer(): void
    {
        $entityManager = new \ReflectionClass(EntityManager::class)->newLazyProxy(static function (): never {
            throw new \LogicException('The database layer was started.');
        });
        $made = 0;
        foreach (self::repositories() as $class) {
            try {
                // What the request loaded comes from the same entity manager (PLAN 1184): read nothing either.
                $parameters = new \ReflectionClass($class)->getConstructor()?->getNumberOfRequiredParameters() === 2 ? [$entityManager, new DoctrineLoadedEntities($entityManager)] : [$entityManager];
                new $class(...$parameters);
            } catch (\LogicException $e) {
                self::fail($class . ' uses the database when it is made: ' . $e->getMessage());
            }
            ++$made;
        }

        self::assertGreaterThan(40, $made, 'the repositories were found');
        self::assertTrue(new \ReflectionClass(EntityManager::class)->isUninitializedLazyObject($entityManager));
    }

    /**
     * The classes of the modules' Doctrine folders that are made from the entity manager alone.
     *
     * @return list<class-string>
     */
    private static function repositories(): array
    {
        $source = \dirname(__DIR__, 4) . '/src/';
        $classes = [];
        $files = glob($source . '*/Infrastructure/Doctrine/*.php');
        foreach ($files === false ? [] : $files as $file) {
            $class = 'OrillaCart\\' . str_replace('/', '\\', substr($file, \strlen($source), -4));
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            $constructor = $reflection->getConstructor();
            if ($constructor === null || !$reflection->isInstantiable() || !\in_array($constructor->getNumberOfRequiredParameters(), [1, 2], true)) {
                continue;
            }
            $types = array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getType() instanceof \ReflectionNamedType ? $parameter->getType()->getName() : '', \array_slice($constructor->getParameters(), 0, $constructor->getNumberOfRequiredParameters()));
            if (\in_array($types, [[EntityManagerInterface::class], [EntityManagerInterface::class, LoadedEntities::class]], true)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
