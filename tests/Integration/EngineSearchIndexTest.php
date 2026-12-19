<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Search\Infrastructure\WordPress\IndexChanges;
use OrillaCart\Tests\Fixtures\Search\SearchIndexContract;

/**
 * The shop's index (EngineSearchIndex: the database's tables, and OpenSearch when chosen), to the same contract as
 * the tests' (MemorySearchIndexTest); and its generation, which listings keep their results by.
 */
final class EngineSearchIndexTest extends SearchIndexContract
{
    private SearchIndex $index;

    protected function setUp(): void
    {
        $index = new Kernel(new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->container()->get(SearchIndex::class);
        self::assertInstanceOf(SearchIndex::class, $index);
        $this->index = $index;
        $this->index->remove([self::LAMP, self::BOOK]);
    }

    protected function tearDown(): void
    {
        $this->index->remove([self::LAMP, self::BOOK]);
    }

    protected function index(): SearchIndex
    {
        return $this->index;
    }

    /**
     * PLAN 1100: the generation moves only once the write is visible to every other request. Moved before, a
     * listing made in between was kept as the new generation's while it still showed the old documents.
     */
    public function testTheGenerationMovesOnlyAfterTheWriteIsVisible(): void
    {
        $seen = [];
        $look = function () use (&$seen): void {
            // Another connection, as another request reads the tables: only what was committed.
            $setting = static fn(string $name): string => \is_string($value = \constant($name)) ? $value : '';
            $other = new \wpdb($setting('DB_USER'), $setting('DB_PASSWORD'), $setting('DB_NAME'), $setting('DB_HOST'));
            $seen[] = (int) $other->get_var((string) $other->prepare('SELECT COUNT(*) FROM %i WHERE product_id = %d', self::prefix() . 'orillacart_search_documents', self::LAMP));
            $other->close();
        };
        $before = IndexChanges::generation();
        add_action('update_option_' . IndexChanges::OPTION, $look);
        add_action('add_option_' . IndexChanges::OPTION, $look);
        try {
            $this->index->put([self::document(self::LAMP, 'Lamp')]);
            $this->index->remove([self::LAMP]);
        } finally {
            remove_action('update_option_' . IndexChanges::OPTION, $look);
            remove_action('add_option_' . IndexChanges::OPTION, $look);
        }

        self::assertNotSame($before, IndexChanges::generation());
        self::assertSame([1, 0], $seen, 'at each move, another request already reads the lamp put, then removed');
    }

    private static function prefix(): string
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb->prefix;
    }
}
