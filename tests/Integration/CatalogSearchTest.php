<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Search\Application\Dto\SearchQuery;
use OrillaCart\Search\Application\ShopSearch;
use OrillaCart\Search\Infrastructure\EngineCatalogSearch;
use OrillaCart\Search\Infrastructure\OpenSearch\OpenSearchCatalogSearch;
use OrillaCart\Search\Infrastructure\OpenSearch\OpenSearchClient;
use OrillaCart\Search\Infrastructure\WordPress\IndexChanges;
use OrillaCart\Search\Infrastructure\WordPress\OptionEngineSettingsRepository;

/**
 * The storefront search on the database engine (MySQL FULLTEXT and the search tables), and on it too for a minute
 * after OpenSearch failed, without asking OpenSearch again meanwhile; a search OpenSearch refuses and a page past
 * what it lists are the database's without an outage, and the index's generation moves once a write is answered.
 */
final class CatalogSearchTest extends CatalogSearchContract
{
    public function testAfterOpenSearchFailsTheDatabaseAnswersForAMinuteWithoutAskingItAgain(): void
    {
        // Logged once for the first failure and once after the minute: not on the search between.
        $this->expectOutputRegex('/^(?:[^\n]*OpenSearch failed, so the shop searches its database for 60 seconds[^\n]*\n){2}$/');
        $before = get_option(OptionEngineSettingsRepository::OPTION);
        update_option(OptionEngineSettingsRepository::OPTION, ['engine' => 'opensearch', 'host' => 'http://opensearch.invalid:9200', 'username' => '', 'password' => '', 'index' => 'orillacart', 'ready' => true], true);
        $asked = [];
        $down = static function (mixed $answer, array $arguments, string $url) use (&$asked): mixed {
            if (!str_starts_with($url, 'http://opensearch.invalid:9200')) {
                return $answer;
            }
            $asked[] = [$url, $arguments['timeout'] ?? null];

            return new \WP_Error('http_request_failed', 'Operation timed out');
        };
        add_filter('pre_http_request', $down, 10, 3);
        try {
            $search = self::kernel()->container()->get(ShopSearch::class);
            self::assertInstanceOf(ShopSearch::class, $search);
            $first = $search->search(new SearchQuery(text: 'lamp'))->ids;
            $second = $search->search(new SearchQuery(text: 'lamp'))->ids;

            self::assertNotSame([], $first, 'the database answered');
            self::assertSame($first, $second);
            self::assertSame([['http://opensearch.invalid:9200/orillacart/_search', OpenSearchClient::SEARCH_TIMEOUT]], $asked, 'asked once, briefly: the second search went to the database at once');
            $until = get_option(EngineCatalogSearch::OUTAGE_OPTION);
            self::assertIsNumeric($until);
            self::assertGreaterThan(time(), (int) $until, 'remembered for a minute');

            // The minute is over: OpenSearch is asked again.
            update_option(EngineCatalogSearch::OUTAGE_OPTION, (string) (time() - 1), true);
            $search->search(new SearchQuery(text: 'lamp'));
            self::assertCount(2, $asked);
        } finally {
            remove_filter('pre_http_request', $down, 10);
            $before === false ? delete_option(OptionEngineSettingsRepository::OPTION) : update_option(OptionEngineSettingsRepository::OPTION, $before, true);
            update_option(EngineCatalogSearch::OUTAGE_OPTION, '0', true);
        }
    }

    public function testASearchOpenSearchRefusesIsNoOutageAndADeepPageIsTheDatabases(): void
    {
        // Logged as the shop's own error at each refusal; never as an outage.
        $this->expectOutputRegex('/^(?:[^\n]*OpenSearch refused a search, so the shop searched its database for it: OpenSearch answered 400: Result window is too large[^\n]*\n){2}$/');
        $asked = [];
        $refuses = static function (mixed $answer, array $arguments, string $url) use (&$asked): mixed {
            if (!str_starts_with($url, 'http://opensearch.invalid:9200')) {
                return $answer;
            }
            $asked[] = $url;

            return ['headers' => [], 'body' => (string) wp_json_encode(['error' => ['reason' => 'Result window is too large']]), 'response' => ['code' => 400, 'message' => 'Bad Request'], 'cookies' => [], 'filename' => null];
        };
        $this->withOpenSearch($refuses, function () use (&$asked): void {
            $search = self::kernel()->container()->get(ShopSearch::class);
            self::assertInstanceOf(ShopSearch::class, $search);

            self::assertNotSame([], $search->search(new SearchQuery(text: 'lamp'))->ids, 'the database answered');
            self::assertNotSame([], $search->search(new SearchQuery(text: 'lamp'))->ids);
            self::assertCount(2, $asked, 'OpenSearch is asked again: a refused search is not an outage (PLAN 1096)');
            self::assertFalse(is_numeric(get_option(EngineCatalogSearch::OUTAGE_OPTION)) && (int) get_option(EngineCatalogSearch::OUTAGE_OPTION) > time(), 'not switched off for a minute');

            $deep = $search->search(new SearchQuery(offset: OpenSearchCatalogSearch::MOST_RESULTS, limit: 12));
            self::assertSame([], $deep->ids, 'past every product');
            self::assertCount(2, $asked, 'a page deeper than OpenSearch lists is the database\'s, without asking');
        });
    }

    public function testTheIndexsGenerationMovesOnceOpenSearchAnsweredItsWrite(): void
    {
        /** @var \ArrayObject<int, array{string, int|string}> $bulks */
        $bulks = new \ArrayObject();
        $answers = static function (mixed $answer, array $arguments, string $url) use ($bulks): mixed {
            if (!str_starts_with($url, 'http://opensearch.invalid:9200')) {
                return $answer;
            }
            $bulks->append([$url, IndexChanges::generation()]);

            return ['headers' => [], 'body' => '{"errors":false,"items":[]}', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        };
        $this->withOpenSearch($answers, function () use ($bulks): void {
            $products = self::kernel()->container()->get(ProductService::class);
            self::assertInstanceOf(ProductService::class, $products);

            $before = IndexChanges::generation();
            $products->changePrice($this->lamp, '41');
            $this->work();
            self::assertNotCount(0, $bulks, 'written to OpenSearch');
            self::assertSame(['http://opensearch.invalid:9200/_bulk?refresh=wait_for', $before], $bulks[0], 'asked to answer once searches see the write, and the generation unchanged until it did (PLAN 1100)');
            $put = IndexChanges::generation();
            self::assertNotSame($before, $put, 'moved once it answered');

            $bulks->exchangeArray([]);
            wp_update_post(['ID' => $this->lamp, 'post_status' => 'draft']);
            $this->work();
            self::assertSame(['http://opensearch.invalid:9200/_bulk?refresh=wait_for', $put], $bulks[0] ?? null, 'a removal the same way');
            self::assertNotSame($put, IndexChanges::generation());
        });
    }

    /**
     * @param \Closure(mixed, array<mixed>, string): mixed $http answers in OpenSearch's place
     * @param \Closure(): void                             $work
     */
    private function withOpenSearch(\Closure $http, \Closure $work): void
    {
        $before = get_option(OptionEngineSettingsRepository::OPTION);
        update_option(OptionEngineSettingsRepository::OPTION, ['engine' => 'opensearch', 'host' => 'http://opensearch.invalid:9200', 'username' => '', 'password' => '', 'index' => 'orillacart', 'ready' => true], true);
        update_option(EngineCatalogSearch::OUTAGE_OPTION, '0', true);
        add_filter('pre_http_request', $http, 10, 3);
        try {
            $work();
        } finally {
            remove_filter('pre_http_request', $http, 10);
            $before === false ? delete_option(OptionEngineSettingsRepository::OPTION) : update_option(OptionEngineSettingsRepository::OPTION, $before, true);
            update_option(EngineCatalogSearch::OUTAGE_OPTION, '0', true);
        }
    }
}
