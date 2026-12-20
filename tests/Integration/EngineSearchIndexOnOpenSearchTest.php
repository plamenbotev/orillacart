<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Search\Infrastructure\WordPress\OptionEngineSettingsRepository;
use OrillaCart\Tests\Fixtures\Search\FakeOpenSearchServer;
use OrillaCart\Tests\Fixtures\Search\SearchIndexContract;

/**
 * The shop's index with OpenSearch chosen (PLAN 1126): the database's tables and OpenSearch written together, to
 * the same contract as the database alone (EngineSearchIndexTest), against a server in memory. A document either
 * side keeps after it was removed, or lists twice, breaks the contract.
 */
final class EngineSearchIndexOnOpenSearchTest extends SearchIndexContract
{
    private const string INDEX = 'orillacart_contract';

    private FakeOpenSearchServer $server;
    private SearchIndex $index;
    private mixed $settings;

    protected function setUp(): void
    {
        $this->settings = get_option(OptionEngineSettingsRepository::OPTION, null);
        $this->server = new FakeOpenSearchServer();
        $this->server->install();
        update_option(OptionEngineSettingsRepository::OPTION, ['engine' => 'opensearch', 'host' => FakeOpenSearchServer::HOST, 'username' => '', 'password' => '', 'index' => self::INDEX, 'ready' => true]);
        $index = new Kernel(new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->container()->get(SearchIndex::class);
        self::assertInstanceOf(SearchIndex::class, $index);
        $this->index = $index;
        $this->index->remove([self::LAMP, self::BOOK]);
    }

    protected function tearDown(): void
    {
        $this->index->remove([self::LAMP, self::BOOK]);
        $this->server->uninstall();
        if ($this->settings === null) {
            delete_option(OptionEngineSettingsRepository::OPTION);
        } else {
            update_option(OptionEngineSettingsRepository::OPTION, $this->settings);
        }
    }

    protected function index(): SearchIndex
    {
        return $this->index;
    }

    public function testBothSidesAreWritten(): void
    {
        $this->index->put([self::document(self::LAMP, 'Lamp')]);

        self::assertArrayHasKey((string) self::LAMP, $this->server->documents[self::INDEX] ?? [], 'OpenSearch was written');
        self::assertContains('POST /_bulk', $this->server->requests);
    }
}
