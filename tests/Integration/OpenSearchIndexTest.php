<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Search\Domain\EngineSettings;
use OrillaCart\Search\Domain\EngineSettingsRepository;
use OrillaCart\Search\Domain\SearchEngine;
use OrillaCart\Search\Infrastructure\OpenSearch\OpenSearchClient;
use OrillaCart\Search\Infrastructure\OpenSearch\OpenSearchIndex;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\Search\FakeOpenSearchServer;
use OrillaCart\Tests\Fixtures\Search\SearchIndexContract;

/**
 * The OpenSearch side of the shop's index, to the same contract as the database's (EngineSearchIndexTest) and the
 * tests' (MemorySearchIndexTest), against a server in memory behind WordPress's HTTP API (PLAN 1126): what it
 * sends is what a real server is sent, and its answers are a real server's. On a site in two languages, so a
 * product's translations' documents are put and removed with it, and never listed as products.
 */
final class OpenSearchIndexTest extends SearchIndexContract
{
    private FakeOpenSearchServer $server;
    private SearchIndex $index;

    protected function setUp(): void
    {
        $this->server = new FakeOpenSearchServer();
        $this->server->install();
        $settings = new class implements EngineSettingsRepository {
            public function load(): EngineSettings
            {
                return new EngineSettings(SearchEngine::OpenSearch, FakeOpenSearchServer::HOST, index: 'orillacart_contract', ready: true);
            }

            public function save(EngineSettings $settings): void {}
        };
        $this->index = new OpenSearchIndex(new OpenSearchClient(), $settings, new FakeContentLanguages(), new FakeLanguages());
    }

    protected function tearDown(): void
    {
        $this->server->uninstall();
    }

    protected function index(): SearchIndex
    {
        return $this->index;
    }

    public function testATranslationsDocumentLeavesWithItsProductAndIsNoProduct(): void
    {
        $this->index->put([self::document(self::LAMP, 'Lamp')]);
        $this->server->documents['orillacart_contract'][self::LAMP . '@de_DE'] = ['product_id' => self::LAMP, 'translation' => true];

        self::assertSame([self::LAMP], $this->index->productIds());

        $this->index->remove([self::LAMP]);
        self::assertSame([], $this->server->documents['orillacart_contract']);
    }
}
