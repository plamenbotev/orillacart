<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\TestCase;

/**
 * What a request works on is what the database holds (PLAN 733). Doctrine keeps each entity it loaded and hands
 * the same copy back, so the copy is older than its row once another request changed it, or a statement of this
 * one went past it. Two rules keep that from deciding anything, and this test holds the code to them.
 */
final class FreshEntitiesTest extends TestCase
{
    /**
     * An aggregate read again under its lock (EntityManager::refresh()) is read whole: without "refresh" in the
     * cascade, the lines it loaded before stay as they were, and work under the lock decides on old lines.
     */
    public function testACollectionAnEntityOwnsIsReadAgainWithIt(): void
    {
        $missing = [];
        foreach (self::sources('/Domain/') as $path => $source) {
            preg_match_all('/#\[ORM\\\\OneToMany\((?<mapping>[^\]]*\])/', $source, $found);
            foreach ($found['mapping'] as $mapping) {
                if (str_contains($mapping, "'persist'") && !str_contains($mapping, "'refresh'")) {
                    $missing[] = $path . ': ' . $mapping;
                }
            }
        }

        self::assertSame([], $missing, 'a collection saved with its owner (cascade persist) is read again with it: add \'refresh\' to its cascade');
    }

    /**
     * A DQL UPDATE changes rows without their entities: the method that runs one reads the loaded ones again
     * (LoadedEntities::reread(), or EntityManager::refresh() of the one it was handed).
     */
    public function testAStatementThatUpdatesEntitiesIsFollowedByReadingThemAgain(): void
    {
        $stale = [];
        $statements = 0;
        foreach (self::sources('') as $path => $source) {
            // The file by its methods: each from its signature to the next one's.
            $methods = preg_split('/^    (?:public|private|protected)(?: static)? function /m', $source);
            self::assertIsArray($methods);
            foreach (\array_slice($methods, 1) as $method) {
                if (preg_match('/createQuery\(\s*[\'"]UPDATE |->update\(\s*[A-Za-z\\\\]+::class/', $method) !== 1) {
                    continue;
                }
                ++$statements;
                if (!str_contains($method, '->reread(') && !str_contains($method, '->refresh(')) {
                    $stale[] = $path . ': ' . strtok($method, '(') . '()';
                }
            }
        }

        self::assertGreaterThan(5, $statements, 'the test finds the statements it is about');
        self::assertSame([], $stale, 'after a DQL UPDATE, read the loaded entities again: $this->loaded->reread(TheEntity::class)');
    }

    /**
     * Two writers cannot overwrite each other (design 79, PLAN 1070). An entity changed after it is made carries a
     * version, which Doctrine checks and counts up on every save, so a save of a copy another changed meanwhile is
     * refused instead of undoing their change. One only ever added (a log line, a movement, a mark) is readOnly. A
     * readOnly entity has no method that changes it: Doctrine would drop the change without a word.
     */
    public function testEveryEntityIsVersionedOrOnlyAdded(): void
    {
        $neither = [];
        $changedReadOnly = [];
        foreach (self::entities() as $class => $metadata) {
            if (!$metadata->isVersioned && !$metadata->isReadOnly) {
                $neither[] = $class;
            }
            if ($metadata->isReadOnly && ($changes = self::changes($class)) !== []) {
                $changedReadOnly[] = $class . ' changes ' . implode(', ', $changes);
            }
        }

        self::assertGreaterThan(80, \count(self::entities()), 'the test finds the entities');
        self::assertSame([], $neither, 'an entity changed after it is made carries #[ORM\\Version] (and a migration adds its column, default 1); one only added is #[ORM\\Entity(readOnly: true)]');
        self::assertSame([], $changedReadOnly, 'a readOnly entity is never changed: Doctrine drops the change. Give it a version instead');
    }

    /**
     * A statement past the entities (a DQL or SQL UPDATE, an INSERT … ON DUPLICATE KEY UPDATE) that changes a
     * versioned entity's rows counts its version up too: otherwise a copy read before it is saved over it.
     */
    public function testAStatementThatChangesAVersionedEntityMovesItsVersion(): void
    {
        $versioned = [];
        foreach (self::entities() as $class => $metadata) {
            if ($metadata->isVersioned && $metadata->versionField !== null) {
                $versioned[substr($class, (int) strrpos($class, '\\') + 1)] = $metadata->getColumnName($metadata->versionField);
            }
        }
        $statements = 0;
        $unmoved = [];
        foreach (self::sources('') as $path => $source) {
            $methods = preg_split('/^    (?:public|private|protected)(?: static)? function /m', $source);
            self::assertIsArray($methods);
            foreach (\array_slice($methods, 1) as $method) {
                $changes = preg_match('/(?<!FOR |KEY )\bUPDATE\b|->update\(\s*[A-Za-z\\\\]+::class|ON DUPLICATE KEY UPDATE (?!id = id|\w+ = \w+[,"\'])/', $method) === 1;
                if (!$changes || preg_match_all('/\b([A-Z][A-Za-z]+)::class\b/', $method, $named) === 0) {
                    continue;
                }
                foreach (array_unique($named[1]) as $short) {
                    if (!isset($versioned[$short])) {
                        continue;
                    }
                    ++$statements;
                    if (!str_contains($method, $versioned[$short])) {
                        $unmoved[] = $path . ': ' . strtok($method, '(') . '() changes ' . $short;
                    }
                }
            }
        }

        self::assertGreaterThan(5, $statements, 'the test finds the statements it is about');
        self::assertSame([], $unmoved, 'a statement that changes a versioned entity sets its version to version + 1 too');
    }

    /**
     * @return array<class-string, ClassMetadata<object>> every entity's mapping; a subclass carries its root's
     *                                                    version and readOnly, as Doctrine gives them
     */
    private static function entities(): array
    {
        $domains = glob(\dirname(__DIR__, 4) . '/src/*/Domain');
        $driver = new AttributeDriver($domains === false ? [] : $domains);
        $loaded = [];
        foreach ($driver->getAllClassNames() as $class) {
            $metadata = new ClassMetadata($class, new UnderscoreNamingStrategy(\CASE_LOWER));
            $metadata->initializeReflection(new RuntimeReflectionService());
            $driver->loadMetadataForClass($class, $metadata);
            if (!$metadata->isMappedSuperclass && !$metadata->isEmbeddedClass) {
                $loaded[$class] = $metadata;
            }
        }
        foreach ($loaded as $class => $metadata) {
            for ($parent = get_parent_class($class); $parent !== false; $parent = get_parent_class($parent)) {
                if (isset($loaded[$parent])) {
                    $metadata->isVersioned = $metadata->isVersioned || $loaded[$parent]->isVersioned;
                    $metadata->isReadOnly = $metadata->isReadOnly || $loaded[$parent]->isReadOnly;
                }
            }
        }
        ksort($loaded);

        return $loaded;
    }

    /**
     * The properties a class's methods other than its constructor set.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    private static function changes(string $class): array
    {
        $file = new \ReflectionClass($class)->getFileName();
        $source = $file === false ? '' : (string) file_get_contents($file);
        $outsideConstructor = (string) preg_replace('/function __construct\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)\s*\{(?:[^{}]|\{(?:[^{}]|\{[^{}]*\})*\})*\}/s', '', $source);
        // Its own columns: a collection it holds the inverse side of is saved through the other side's rows.
        preg_match_all('/\$this->(\w+)(?:\[[^\]]*\])?\s*(?:=(?!=)|\+=|-=|\.=|\?\?=|\+\+|--)/', $outsideConstructor, $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * @return array<string, string> the plugin's PHP sources whose path holds the part, by path from src/
     */
    private static function sources(string $part): array
    {
        $root = \dirname(__DIR__, 4) . '/src';
        $sources = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php' && ($part === '' || str_contains($file->getPathname(), $part))) {
                $sources[substr($file->getPathname(), \strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($sources);

        return $sources;
    }
}
