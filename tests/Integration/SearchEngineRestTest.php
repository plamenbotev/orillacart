<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Search\Infrastructure\WordPress\OptionEngineSettingsRepository;
use OrillaCart\Shared\Security\ServerOperator;
use OrillaCart\Shared\WordPress\OutboundRequests;

/**
 * Switching search engines, on the wp-env site: an address OpenSearch could not be at is refused before it is asked,
 * and only whoever runs the server saves one the shop calls on the server's own network.
 */
final class SearchEngineRestTest extends RestTestCase
{
    private const string SERVER = 'https://search.example.com:9200';

    /** @var list<array{string, bool}> each request that reached WordPress's HTTP API: its address, and whether it asked for the shop's address check */
    private array $asked = [];
    private ?\Closure $server = null;
    private ?\Closure $network = null;
    private mixed $stored = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stored = get_option(OptionEngineSettingsRepository::OPTION);
        $this->asked = [];
        // An OpenSearch server with nothing in it at SERVER, and nothing anywhere else.
        $this->server = function (mixed $preempt, mixed $arguments, mixed $url): mixed {
            if (!\is_string($url) || !\is_array($arguments)) {
                return $preempt;
            }
            $this->asked[] = [$url, ($arguments[OutboundRequests::PUBLIC_ONLY] ?? null) === true];

            return str_starts_with($url, self::SERVER . '/')
                ? ['headers' => [], 'body' => '{}', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null]
                : $preempt;
        };
        add_filter('pre_http_request', $this->server, 10, 3);
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            remove_filter('pre_http_request', $this->server, 10);
        }
        if ($this->network !== null) {
            remove_filter('map_meta_cap', $this->network, 20);
            $this->network = null;
        }
        $this->stored === false ? delete_option(OptionEngineSettingsRepository::OPTION) : update_option(OptionEngineSettingsRepository::OPTION, $this->stored);
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_jobs WHERE queue = 'search'");
        parent::tearDown();
    }

    /** As on a network of sites, where running the server is the network administrator's and no site's. */
    private function asOnANetwork(): void
    {
        $this->network = static fn(mixed $needed, mixed $capability): mixed => $capability === ServerOperator::RIGHT ? [ServerOperator::needs(network: true)] : $needed;
        add_filter('map_meta_cap', $this->network, 20, 2);
    }

    public function testTheSitesAdministratorRunsTheServerOfASingleSiteAndAShopManagerDoesNot(): void
    {
        $this->actAs('administrator');
        self::assertTrue(current_user_can(ServerOperator::RIGHT));
        $this->actAs('orillacart_shop_manager');
        self::assertFalse(current_user_can(ServerOperator::RIGHT), 'no right of the shop gives it');

        $this->asOnANetwork();
        $this->actAs('administrator');
        self::assertFalse(current_user_can(ServerOperator::RIGHT), 'a site\'s administrator does not run a network\'s server');
    }

    public function testASitesAdministratorOnANetworkIsHeldToPublicAddresses(): void
    {
        $this->asOnANetwork();
        $this->actAs('administrator');
        $before = get_option(OptionEngineSettingsRepository::OPTION);

        foreach (['http://127.0.0.1:9200', 'http://10.0.0.5:9200', 'http://169.254.169.254', 'http://[::1]:9200'] as $inner) {
            $refused = $this->data($this->request('PUT', '/search-engine', ['engine' => 'opensearch', 'host' => $inner], nonce: true));
            self::assertFalse($refused['works'], $inner);
            self::assertIsString($refused['message']);
            self::assertStringContainsString('only where it can tell it is a public one', $refused['message'], $inner);
        }
        self::assertSame($before, get_option(OptionEngineSettingsRepository::OPTION), 'nothing changed');
        self::assertNotSame([], $this->asked);
        foreach ($this->asked as [$url, $publicOnly]) {
            self::assertTrue($publicOnly, "{$url} went to the shop's address check");
        }

        $this->asked = [];
        $switched = $this->data($this->request('PUT', '/search-engine', ['engine' => 'opensearch', 'host' => self::SERVER], nonce: true));
        self::assertTrue($switched['works'], (string) wp_json_encode($switched));
        $saved = get_option(OptionEngineSettingsRepository::OPTION);
        self::assertIsArray($saved);
        self::assertSame([self::SERVER, false], [$saved['host'] ?? null, $saved['server_network'] ?? null]);
        self::assertSame([true], array_values(array_unique(array_column($this->asked, 1))), 'a public address goes through the check too');
    }

    public function testWhoeverRunsTheServerSavesAnAddressOnItsOwnNetworkAndASettingsFileCannot(): void
    {
        $this->actAs('administrator');
        $switched = $this->data($this->request('PUT', '/search-engine', ['engine' => 'opensearch', 'host' => self::SERVER], nonce: true));
        self::assertTrue($switched['works'], (string) wp_json_encode($switched));
        $saved = get_option(OptionEngineSettingsRepository::OPTION);
        self::assertIsArray($saved);
        self::assertTrue($saved['server_network'] ?? null);
        self::assertSame([false], array_values(array_unique(array_column($this->asked, 1))), 'the operator\'s address is called as it is');

        // A site's administrator names another address: it is theirs, held to public ones.
        $this->asOnANetwork();
        $elsewhere = $this->data($this->request('PUT', '/search-engine', ['engine' => 'opensearch', 'host' => self::SERVER . '/'], nonce: true));
        self::assertTrue($elsewhere['works'], (string) wp_json_encode($elsewhere));
        $saved = get_option(OptionEngineSettingsRepository::OPTION);
        self::assertIsArray($saved);
        self::assertFalse($saved['server_network'] ?? null);

        // And a file of settings does not say whose address it is.
        $file = $this->data($this->request('GET', '/settings-archive'));
        self::assertIsArray($file['settings']);
        $file['settings']['search'] = ['engine' => 'opensearch', 'host' => self::SERVER . '/', 'server_network' => true];
        $result = $this->data($this->request('PUT', '/settings-archive', array_filter($file, \is_string(...), ARRAY_FILTER_USE_KEY), nonce: true));
        self::assertIsArray($result['imported']);
        self::assertContains('search', $result['imported'], (string) wp_json_encode($result));
        $saved = get_option(OptionEngineSettingsRepository::OPTION);
        self::assertIsArray($saved);
        self::assertFalse($saved['server_network'] ?? null);
    }

    public function testAnAddressThatIsNotOneOrCarriesCredentialsIsRefused(): void
    {
        $this->actAs('administrator');
        $before = $this->data($this->request('GET', '/search-engine'));

        foreach ([
            'search.example.com:9200' => 'Enter the address OpenSearch listens on',
            'ftp://search.example.com' => 'Enter the address OpenSearch listens on',
            'https://admin:secret@search.example.com:9200' => 'not in the address',
            'https://search.example.com:9200/?debug=1' => 'has no query',
        ] as $host => $message) {
            $refused = $this->data($this->request('PUT', '/search-engine', ['engine' => 'opensearch', 'host' => $host], nonce: true));
            self::assertFalse($refused['works'], $host);
            self::assertIsString($refused['message']);
            self::assertStringContainsString($message, $refused['message'], $host);
        }
        self::assertSame($before, $this->data($this->request('GET', '/search-engine')), 'nothing changed');
    }
}
