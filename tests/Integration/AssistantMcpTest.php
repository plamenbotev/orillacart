<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Application\AssistantKeys;
use OrillaCart\Assistant\Application\AssistantTools;
use OrillaCart\Assistant\Application\Dto\ApprovalRequest;
use OrillaCart\Assistant\Application\Dto\AssistantChoices;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Assistant\Application\EverydayTools;
use OrillaCart\Assistant\Application\McpServer;
use OrillaCart\Assistant\Application\ToolSource;
use OrillaCart\Assistant\Infrastructure\AddOnToolSource;
use OrillaCart\Assistant\Infrastructure\ToolCallLog;
use OrillaCart\Assistant\Infrastructure\WordPress\Hooks\CallApprovalPage;
use OrillaCart\Assistant\Infrastructure\WordPress\OnceClaims;
use OrillaCart\Assistant\Infrastructure\WordPress\SignedRequestStates;
use OrillaCart\Assistant\Infrastructure\WordPress\TransientCallApprovals;
use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\ToolCall;
use OrillaCart\Extension\Registry;
use OrillaCart\Integrations\Application\OAuthServer;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Settings\Infrastructure\WordPress\OptionLegalSettingsRepository;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\ToolingAddOn;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Json\ReadsPaths;
use Symfony\Component\Clock\NativeClock;

/**
 * The assistant's MCP endpoint on a real site: a key connects, the shop's routes are its tools, a call runs the
 * route as the key's manager would, and the change log says it came from the assistant.
 */
final class AssistantMcpTest extends RestTestCase
{
    use ReadsPaths;

    /** A picture of one dot. */
    private const string DOT = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';

    /** How the areas of the tools that extensions' routes are begin: "x pages". */
    private const string SCRIPTS = 'x ';

    /** @var array<mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_api_keys");
    }

    protected function tearDown(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        // The tax groups the tools made: later tests count the shop's groups.
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_tax_groups WHERE name IN ('Books', 'Logged in', 'By ability')");
        $_SERVER = $this->server;
        self::disconnect();
        parent::tearDown();
    }

    /** The key the last request came with is kept per PHP process: a request without one forgets it. */
    private static function disconnect(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        apply_filters('determine_current_user', 0);
        wp_set_current_user(0);
    }

    public function testAToolsTextSendsTheAssistantOnlyToToolsThereAre(): void
    {
        $this->connect('read_write');
        $tools = self::at($this->mcp('tools/list'), 'result', 'tools');
        self::assertIsArray($tools);
        $names = self::names($tools);
        self::assertContains('save_product', $names);
        // What a text may name with an underscore: a tool, or a field of one.
        $known = $names;
        foreach ($tools as $tool) {
            self::assertIsArray($tool);
            $schema = $tool['inputSchema'] ?? null;
            array_push($known, ...array_keys(\is_array($schema) && \is_array($schema['properties'] ?? null) ? $schema['properties'] : []));
        }
        foreach ($tools as $tool) {
            self::assertIsArray($tool);
            self::assertIsString($tool['description']);
            preg_match_all('/\bwith ([a-z]+_[a-z_]+)/', $tool['description'], $named);
            self::assertSame([], array_values(array_filter($named[1], static fn(string $name): bool => !\in_array($name, $known, true))), (string) wp_json_encode($tool['name']));
        }

        $made = $this->mcp('tools/call', ['name' => 'create_product', 'arguments' => ['name' => 'Next step lamp']]);
        self::assertSame('Set its price, stock and shipping with save_product.', self::at($made, 'result', 'structuredContent', 'next'));
        $id = self::at($made, 'result', 'structuredContent', 'id');
        self::assertIsInt($id);
        wp_delete_post($id, true);
    }

    public function testAKeyListsTheToolsAndACallRunsItsRoute(): void
    {
        $this->connect('read_write');

        $tools = $this->mcp('tools/list');
        $names = self::names(self::at($tools, 'result', 'tools'));
        self::assertContains('create_tax_group', $names);
        self::assertContains('list_orders', $names);
        self::assertNotContains('create_api_key', $names, 'keys are made by a manager logged in');
        $sorted = $names;
        sort($sorted);
        self::assertSame($sorted, $names, 'a fixed order, for clients to cache');

        $tools = self::kernel()->container()->get(AssistantTools::class);
        self::assertInstanceOf(AssistantTools::class, $tools);
        self::assertSame([], $tools->duplicates(), 'no two sources give a tool the same name');

        $made = $this->mcp('tools/call', ['name' => 'create_tax_group', 'arguments' => ['name' => 'Books']]);
        self::assertFalse(self::at($made, 'result', 'isError'));
        self::assertSame('Books', self::at($made, 'result', 'structuredContent', 'name'));

        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $logged = $wpdb->get_row("SELECT route, via, key_name FROM {$wpdb->prefix}orillacart_change_log ORDER BY id DESC LIMIT 1", ARRAY_A);
        self::assertSame(['route' => 'POST /tax/groups', 'via' => 'assistant', 'key_name' => 'Assistant (Shop manager)'], $logged);

        $refused = $this->mcp('tools/call', ['name' => 'create_tax_group', 'arguments' => ['name' => '']]);
        self::assertTrue(self::at($refused, 'result', 'isError'));
        self::assertStringContainsString('"field": "name"', self::textAt($refused, 'result', 'content', 0, 'text'));

        $shown = $this->mcp('tools/call', ['name' => 'show_tax_group', 'arguments' => ['id' => self::at($made, 'result', 'structuredContent', 'id')]]);
        self::assertFalse(self::at($shown, 'result', 'isError'));
        self::assertSame([], self::at($shown, 'result', 'structuredContent', 'rates'));
    }

    public function testAnAssistantIsShownAndRunsOnlyTheToolsOfItsKeysRole(): void
    {
        $this->connect('read_write', role: 'orillacart_order_desk');

        $names = self::names(self::at($this->mcp('tools/list'), 'result', 'tools'));
        self::assertContains('list_orders', $names);
        self::assertContains('change_order_status', $names);
        self::assertContains('list_customers', $names, 'an order desk looks at customers');
        foreach (['create_tax_group', 'update_settings', 'refund_order', 'set_customer_groups', 'show_sales_report', 'extensions_install', 'remove_test_data', 'update_payment_method'] as $tool) {
            self::assertNotContains($tool, $names, "{$tool} is not the order desk's");
        }
        // Asked for by name all the same, as an assistant told of the tool elsewhere would: it is not there to call.
        $called = $this->mcp('tools/call', ['name' => 'update_settings', 'arguments' => ['currency' => 'USD']]);
        self::assertArrayHasKey('error', $called, (string) wp_json_encode($called));
        // What still stops the shop is told of its settings, which the order desk may not look at.
        $shop = fn(): string => self::textAt($this->mcp('resources/read', ['uri' => 'orillacart://shop', 'name' => 'orillacart://shop']), 'result', 'contents', 0, 'text');
        self::assertStringNotContainsString('"readiness"', $shop());
        self::disconnect();
        $this->connect('read');
        self::assertStringContainsString('"readiness"', $shop());
    }

    public function testACatalogEditorsAssistantKeepsTheProductsAndNothingElse(): void
    {
        $this->connect('read_write', [], role: 'orillacart_catalog_editor');
        $names = self::names(self::at($this->mcp('tools/list'), 'result', 'tools'));
        foreach (['list_pages', 'publish_page', 'change_template', 'change_page_layout', 'list_customers', 'update_settings'] as $tool) {
            self::assertNotContains($tool, $names, "{$tool} is not the catalog editor's");
        }
        $run = function (string $tool, array $arguments): mixed {
            $ran = $this->mcp('tools/call', ['name' => $tool, 'arguments' => $arguments]);
            self::assertFalse(self::at($ran, 'result', 'isError'), $tool . ': ' . wp_json_encode($ran));

            return self::at($ran, 'result', 'structuredContent');
        };

        $picture = self::at($run('upload_image', ['file_name' => 'dot.png', 'file_base64' => self::DOT]), 'id');
        $category = self::at($run('save_category', ['name' => 'Editor\'s lamps']), 'id');
        $product = self::at($run('create_product', ['name' => 'Editor\'s lamp', 'categories' => ['Editor\'s lamps'], 'image_ids' => [$picture]]), 'id');
        try {
            $run('change_product_content', ['id' => $product, 'description' => '<!-- wp:paragraph --><p>Warm.</p><!-- /wp:paragraph -->']);
            self::assertSame('publish', self::at($run('publish_product', ['id' => $product]), 'status'));
            self::assertSame($product, self::at($run('find_products', ['search' => 'Editor']), 'products', 0, 'id'));
            self::assertContains($category, array_column(self::arrayOf(self::at($this->mcp('tools/call', ['name' => 'list_categories', 'arguments' => []]), 'result', 'structuredContent')), 'id'));
            $run('trash_product', ['id' => $product]);
        } finally {
            wp_delete_post(self::intOf($product), true);
            wp_delete_attachment(self::intOf($picture), true);
        }
        $run('delete_category', ['id' => $category]);
        // A role made on Staff roles may have the catalog without the media library.
        $without = static fn(array $held): array => ['upload_files' => false] + $held;
        add_filter('user_has_cap', $without);
        $refused = $this->mcp('tools/call', ['name' => 'upload_image', 'arguments' => ['file_name' => 'dot.png', 'file_base64' => self::DOT]]);
        remove_filter('user_has_cap', $without);
        self::assertStringContainsString('may not add files', self::textAt($refused, 'result', 'content', 0, 'text'));

        self::disconnect();
        $this->connect('read_write', role: 'orillacart_order_desk');
        $names = self::names(self::at($this->mcp('tools/list'), 'result', 'tools'));
        self::assertContains('find_products', $names, 'an order desk looks at the catalog');
        foreach (['create_product', 'publish_product', 'save_category', 'upload_image'] as $tool) {
            self::assertNotContains($tool, $names, "{$tool} changes it");
        }
    }

    public function testANewKeysAssistantStartsWithTheEverydayToolsAndFindsTheRest(): void
    {
        $this->connect('read_write', list: new AssistantChoices()->list);

        $tools = self::arrayOf(self::at($this->mcp('tools/list'), 'result', 'tools'));

        self::assertEqualsCanonicalizing([...McpServer::FINDER, ...EverydayTools::NAMES], self::names($tools), 'each is there under its name');
        self::assertLessThan(60000, \strlen((string) wp_json_encode($tools)), 'about 15,000 tokens');
        $found = $this->mcp('tools/call', ['name' => 'find_tools', 'arguments' => ['words' => 'nexus']]);
        self::assertContains('show_nexus_report', array_column(self::arrayOf(self::at($found, 'result', 'structuredContent', 'tools')), 'name'));
        $run = $this->mcp('tools/call', ['name' => 'run_reading_tool', 'arguments' => ['name' => 'show_status', 'arguments' => []]]);
        self::assertFalse(self::at($run, 'result', 'isError'), (string) wp_json_encode($run));
        // One whose name the assistant knows runs without the runner too.
        self::assertFalse(self::at($this->mcp('tools/call', ['name' => 'show_status', 'arguments' => []]), 'result', 'isError'));
    }

    public function testTheBrandsAreListedForThePriceRulesThatNameThem(): void
    {
        $brand = wp_insert_term('Brand of a test', ProductBrandTaxonomy::NAME);
        self::assertIsArray($brand);
        try {
            $this->connect('read');
            $listed = array_column(self::arrayOf(self::at($this->mcp('tools/call', ['name' => 'list_brands', 'arguments' => []]), 'result', 'structuredContent')), 'name', 'id');
            self::assertSame('Brand of a test', $listed[$brand['term_id']] ?? null);
        } finally {
            wp_delete_term($brand['term_id'], ProductBrandTaxonomy::NAME);
        }
    }

    public function testTheSetupIsAToolPerStepThenThePlan(): void
    {
        $this->connect('read_write');
        delete_option('orillacart_setup_answers');

        $names = self::names(self::at($this->mcp('tools/list'), 'result', 'tools'));
        self::assertContains('setup_answer_business', $names);
        self::assertContains('setup_answer_selling', $names);
        self::assertNotContains('save_setup_answers', $names, 'each step has its own tool instead');

        $refused = $this->mcp('tools/call', ['name' => 'setup_answer_selling', 'arguments' => ['customers' => 'everyone', 'regions' => 'eu']]);
        self::assertTrue(self::at($refused, 'result', 'isError'));

        $saved = $this->mcp('tools/call', ['name' => 'setup_answer_selling', 'arguments' => ['customers' => 'both', 'regions' => 'eu']]);
        self::assertFalse(self::at($saved, 'result', 'isError'));
        self::assertSame(['customers' => 'both', 'regions' => 'eu'], self::at($saved, 'result', 'structuredContent', 'selling'));

        $plan = $this->mcp('tools/call', ['name' => 'plan_setup', 'arguments' => []]);
        self::assertIsString(self::at($plan, 'result', 'structuredContent', 'fingerprint'));
        $changes = self::arrayOf(self::at($plan, 'result', 'structuredContent', 'changes'));
        self::assertContains('selling.countries', array_column($changes, 'key'));

        // The owner is asked with the plan itself, not the fingerprint they could not read.
        $asking = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]];
        $asked = $this->mcp('tools/call', ['name' => 'apply_setup', 'arguments' => ['fingerprint' => self::textAt($plan, 'result', 'structuredContent', 'fingerprint')], '_meta' => $asking]);
        self::assertSame('input_required', self::at($asked, 'result', 'resultType'));
        $question = self::textAt($asked, 'result', 'inputRequests', 'confirm', 'params', 'message');
        self::assertStringContainsString('Applying the setup does this:', $question);
        foreach ($changes as $change) {
            self::assertIsArray($change);
            self::assertIsString($change['summary']);
            self::assertStringContainsString('• ' . $change['summary'], $question);
        }
        self::assertStringNotContainsString('fingerprint', $question);

        $stale = $this->mcp('tools/call', ['name' => 'apply_setup', 'arguments' => ['fingerprint' => str_repeat('0', 64)], '_meta' => $asking]);
        self::assertStringContainsString('applying it will be refused', self::textAt($stale, 'result', 'inputRequests', 'confirm', 'params', 'message'));
        delete_option('orillacart_setup_answers');
    }

    public function testAnAddOnsToolsComeUnderItsName(): void
    {
        // An add-on's tool that changes something and names no risk is asked about as one that changes something;
        // this key's owner chose not to be asked about that.
        $this->connect('read_write', array_values(array_diff(Tool::RISKS, [Tool::CHANGES])));

        $tools = self::arrayOf(self::at($this->mcp('tools/list'), 'result', 'tools'));
        $names = self::names($tools);
        self::assertContains('e2e_echo', $names);
        $stamp = self::arrayOf(array_values(array_filter($tools, static fn(mixed $tool): bool => \is_array($tool) && ($tool['name'] ?? null) === 'e2e_stamp'))[0] ?? null);
        self::assertTrue(self::at($stamp, 'annotations', 'destructiveHint'), 'it waits for a yes where the owner asks about changes');

        $echo = $this->mcp('tools/call', ['name' => 'e2e_echo', 'arguments' => ['word' => 'hi']]);
        self::assertSame(['word' => 'hi', 'user' => get_current_user_id()], self::at($echo, 'result', 'structuredContent'));

        $refused = $this->mcp('tools/call', ['name' => 'e2e_stamp', 'arguments' => []]);
        self::assertTrue(self::at($refused, 'result', 'isError'));
        self::assertStringStartsWith('Give a word.', self::textAt($refused, 'result', 'content', 0, 'text'));
        // It may have changed a part before it said no: the call is in the change log, and how it ended.
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $line = $wpdb->get_row("SELECT route, sent_values FROM {$wpdb->prefix}orillacart_change_log ORDER BY id DESC LIMIT 1", ARRAY_A);
        self::assertSame('CALL /assistant/e2e_stamp', self::at($line, 'route'));
        self::assertStringContainsString('"call_ended":"refused"', self::textAt($line, 'sent_values'));

        $stamped = $this->mcp('tools/call', ['name' => 'e2e_stamp', 'arguments' => ['word' => 'mcp']]);
        self::assertFalse(self::at($stamped, 'result', 'isError'));
        self::assertSame('mcp', get_option('orillacart_e2e_stamp'));
        self::assertSame(
            ['route' => 'CALL /assistant/e2e_stamp', 'via' => 'assistant', 'key_name' => 'Assistant (Shop manager)'],
            $wpdb->get_row("SELECT route, via, key_name FROM {$wpdb->prefix}orillacart_change_log ORDER BY id DESC LIMIT 1", ARRAY_A),
        );
        delete_option('orillacart_e2e_stamp');
    }

    public function testAnAddOnsRouteIsAToolWhenItSaysSo(): void
    {
        $this->connect('read');
        $names = self::names(self::at($this->mcp('tools/list'), 'result', 'tools'));
        self::assertContains('test_shop_days', $names);
        self::assertNotContains('test_shop_move', $names, 'a key that only reads is not offered it');
        self::assertStringContainsString('Tuesday', self::textAt($this->mcp('tools/call', ['name' => 'test_shop_days', 'arguments' => []]), 'result', 'content', 0, 'text'));
        $guide = $this->post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/read', 'params' => ['uri' => 'test-shop://guide', '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new \stdClass()]]], ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'resources/read', 'Mcp-Name' => 'test-shop://guide']);
        self::assertStringContainsString('# Bookings', (string) wp_json_encode($guide->get_data()));

        ToolingAddOn::$moved = [];
        self::disconnect();
        $this->connect('read_write', array_values(array_diff(Tool::RISKS, [Tool::CUSTOMERS])));
        $moved = $this->mcp('tools/call', ['name' => 'test_shop_move', 'arguments' => ['id' => 7, 'day' => 'Monday']]);
        self::assertFalse(self::at($moved, 'result', 'isError'));
        self::assertSame(['7 to Monday'], ToolingAddOn::$moved);
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        self::assertSame(
            ['route' => 'POST /addons/test-shop/moves/{id}', 'via' => 'assistant', 'key_name' => 'Assistant (Shop manager)'],
            $wpdb->get_row("SELECT route, via, key_name FROM {$wpdb->prefix}orillacart_change_log ORDER BY id DESC LIMIT 1", ARRAY_A),
        );

        self::disconnect();
        $this->connect('read_write');
        $asked = $this->mcp('tools/call', ['name' => 'test_shop_move', 'arguments' => ['id' => 8, 'day' => 'Tuesday'], '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]]]);
        self::assertStringContainsString('Moves booking 8 to Tuesday.', (string) json_encode($asked));
        self::assertSame(['7 to Monday'], ToolingAddOn::$moved, 'it waits for the owner');
        ToolingAddOn::$moved = [];
    }

    public function testAnAddOnToolWithoutItsPrefixOrWithAShopToolsNameIsLeftOutAndLogged(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        $hook = $wp_filter[WordPressExtensions::ACTION] ?? null;
        $before = $hook instanceof \WP_Hook ? clone $hook : null;
        $logger = new MemoryLogger();
        $registry = LoneRegistry::with($logger);
        $container = self::kernel()->container();
        $all = $container->get(AssistantTools::class);
        $log = $container->get(ChangeLog::class);
        self::assertInstanceOf(AssistantTools::class, $all);
        self::assertInstanceOf(ChangeLog::class, $log);
        // The shop's own tools, every source's.
        $shop = new readonly class (array_values(array_filter($all->all(), static fn(ToolDefinition $tool): bool => !str_starts_with($tool->name, 'e2e_')))) implements ToolSource {
            /** @param list<ToolDefinition> $tools */
            public function __construct(private array $tools) {}

            public function tools(): array
            {
                return $this->tools;
            }

            public function run(ToolDefinition $tool, array $arguments, Caller $caller): ToolOutcome
            {
                return ToolOutcome::refused('not run');
            }
        };
        try {
            remove_all_actions(WordPressExtensions::ACTION);
            add_action(WordPressExtensions::ACTION, static function (Registry $registry): void {
                $registry->keepsNoPersonalData();
                // A route's name, WordPress's, the setup's and the finder's, each with the add-on's prefix; one
                // without it; one as it should be; and those whose capability is not a staff right: a customer's, WordPress's.
                foreach ([['list_orders', 'List'], ['find_products', 'Find'], ['setup_answer_tax', 'Setup'], ['find_tools', 'Find'], ['orders_today', 'Copycat'], ['copycat_orders', 'Copycat'], ['copycat_read', 'Copycat', 'read'], ['copycat_options', 'Copycat', 'manage_options'], ['copycat_none', 'Copycat', ''], ['copycat_view', 'Copycat', Capability::VIEW_ORDERS]] as $said) {
                    $registry->assistantTool(new readonly class ($said[0], $said[1], $said[2] ?? 'manage_orillacart') implements AssistantTool {
                        public function __construct(private string $toolName, private string $addOnName, private string $needs) {}

                        public function name(): string
                        {
                            return $this->toolName;
                        }

                        public function addOn(): string
                        {
                            return $this->addOnName;
                        }

                        public function title(): string
                        {
                            return 'Orders';
                        }

                        public function description(): string
                        {
                            return 'Not the shop\'s.';
                        }

                        public function inputSchema(): array
                        {
                            return ['type' => 'object'];
                        }

                        public function capability(): string
                        {
                            return $this->needs;
                        }

                        public function readOnly(): bool
                        {
                            return true;
                        }

                        public function risk(): ?string
                        {
                            return null;
                        }

                        public function run(array $arguments, ToolCall $call): array
                        {
                            return [];
                        }
                    });
                }
            });
            $source = new AddOnToolSource($registry, [$shop], new ToolCallLog($log, $logger), $logger);
            self::assertSame(['copycat_orders', 'copycat_view'], array_map(static fn(ToolDefinition $tool): string => $tool->name, $source->tools()));
            self::assertCount(2, $source->tools());
        } finally {
            if ($before === null) {
                unset($wp_filter[WordPressExtensions::ACTION]);
            } else {
                $wp_filter[WordPressExtensions::ACTION] = $before;
            }
        }

        self::assertCount(8, $logger->records, 'each logged once, not on every list');
        $problems = array_map(static fn(array $record): string => $record['message'] . ' ' . (string) json_encode($record['context']), $logger->records);
        foreach (['list_orders', 'find_products', 'setup_answer_tax', 'find_tools'] as $i => $name) {
            self::assertStringContainsString('the shop has a tool of that name', $problems[$i], $name);
        }
        self::assertStringContainsString('prefix (copycat_)', $problems[4]);
        foreach (['copycat_read', 'copycat_options', 'copycat_none'] as $i => $name) {
            self::assertStringContainsString('its capability is not one of the shop\'s staff rights', $problems[5 + $i], $name);
            self::assertStringContainsString($name, $problems[5 + $i]);
        }
    }

    public function testWhatWordPressKeepsHasItsOwnTools(): void
    {
        // save_category changes categories customers see, and asks as a change; this key's owner chose not to be asked about that.
        $this->connect('read_write', array_values(array_diff(Tool::RISKS, [Tool::CHANGES])));
        // A 1x1 PNG.

        $image = $this->mcp('tools/call', ['name' => 'upload_image', 'arguments' => ['file_name' => 'dot.png', 'file_base64' => self::DOT, 'alt' => 'A dot']]);
        self::assertFalse(self::at($image, 'result', 'isError'));
        $imageId = self::at($image, 'result', 'structuredContent', 'id');
        self::assertIsInt($imageId);
        self::assertSame('A dot', get_post_meta($imageId, '_wp_attachment_image_alt', true));
        $text = $this->mcp('tools/call', ['name' => 'upload_image', 'arguments' => ['file_name' => 'note.txt', 'file_base64' => base64_encode('hello')]]);
        self::assertTrue(self::at($text, 'result', 'isError'), 'only pictures');
        $held = array_sum((array) wp_count_attachments());
        $wrong = $this->mcp('tools/call', ['name' => 'upload_image', 'arguments' => ['file_name' => 'dot.png', 'file_base64' => self::DOT, 'alt' => ['A dot']]]);
        self::assertTrue(self::at($wrong, 'result', 'isError'));
        self::assertSame($held, array_sum((array) wp_count_attachments()), 'refused before the picture is stored');
        $svg = $this->mcp('tools/call', ['name' => 'upload_image', 'arguments' => ['file_name' => 'logo.svg', 'file_base64' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]]);
        self::assertTrue(self::at($svg, 'result', 'isError'), 'not an SVG, whatever the media library takes');

        $made = $this->mcp('tools/call', ['name' => 'create_product', 'arguments' => ['name' => 'Desk lamp', 'categories' => ['Assistant lighting > Assistant desk lamps'], 'image_ids' => [$imageId]]]);
        self::assertFalse(self::at($made, 'result', 'isError'));
        $productId = self::at($made, 'result', 'structuredContent', 'id');
        self::assertIsInt($productId);
        self::assertSame('draft', get_post_status($productId));
        self::assertSame($imageId, get_post_thumbnail_id($productId));
        self::assertSame(['Assistant desk lamps'], wp_get_post_terms($productId, 'orillacart_category', ['fields' => 'names']));

        $changed = $this->mcp('tools/call', ['name' => 'change_product_content', 'arguments' => ['id' => $productId, 'short_description' => 'Bright.']]);
        self::assertSame('draft', self::at($changed, 'result', 'structuredContent', 'status'));
        self::assertSame('Bright.', get_post_field('post_excerpt', $productId));
        self::assertSame('Desk lamp', get_the_title($productId), 'what was left out stays');
        self::assertTrue(self::at($this->mcp('tools/call', ['name' => 'change_product_content', 'arguments' => ['id' => $productId, 'status' => 'publish']]), 'result', 'isError'), 'putting it on sale is publish_product\'s');
        // Putting it on sale asks the owner, as customers see it; a client that cannot ask is refused.
        $onSale = $this->mcp('tools/call', ['name' => 'publish_product', 'arguments' => ['id' => $productId]]);
        self::assertStringContainsString('waits for the owner\'s yes', self::textAt($onSale, 'result', 'content', 0, 'text'));
        self::assertSame('draft', get_post_status($productId));
        wp_update_post(['ID' => $productId, 'post_status' => 'publish']);
        $quietly = $this->mcp('tools/call', ['name' => 'change_product_content', 'arguments' => ['id' => $productId, 'short_description' => 'Quietly.']]);
        self::assertStringContainsString('publish_product', self::textAt($quietly, 'result', 'content', 0, 'text'), 'a product on sale is not changed without asking');
        self::assertSame('Bright.', get_post_field('post_excerpt', $productId));

        $found = $this->mcp('tools/call', ['name' => 'find_products', 'arguments' => ['search' => 'Desk lamp']]);
        self::assertContains($productId, array_column(self::arrayOf(self::at($found, 'result', 'structuredContent', 'products')), 'id'));

        $category = $this->mcp('tools/call', ['name' => 'save_category', 'arguments' => ['name' => 'Floor lamps', 'order' => 3, 'layout' => 'list']]);
        $categoryId = self::at($category, 'result', 'structuredContent', 'id');
        self::assertIsInt($categoryId);
        self::assertSame(3, self::at($category, 'result', 'structuredContent', 'order'));
        $renamed = $this->mcp('tools/call', ['name' => 'save_category', 'arguments' => ['id' => $categoryId, 'name' => 'Standing lamps']]);
        self::assertSame(['Standing lamps', 'list'], [self::at($renamed, 'result', 'structuredContent', 'name'), self::at($renamed, 'result', 'structuredContent', 'layout')]);
        $named = $this->mcp('tools/call', ['name' => 'save_category', 'arguments' => ['id' => $categoryId, 'name' => 'Tables & C:\\\\Chairs']]);
        self::assertSame('Tables & C:\\\\Chairs', self::at($named, 'result', 'structuredContent', 'name'));
        $wrong = $this->mcp('tools/call', ['name' => 'save_category', 'arguments' => ['name' => 'Zz no picture', 'thumbnail_id' => $productId]]);
        self::assertTrue(self::at($wrong, 'result', 'isError'), 'a product is no picture');
        self::assertNull(term_exists('Zz no picture', ProductCategoryTaxonomy::NAME), 'refused before it is made');

        // The shop's pages only: its terms, not a page of the site's own.
        $legal = get_option(OptionLegalSettingsRepository::OPTION);
        $page = wp_insert_post(['post_type' => 'page', 'post_title' => 'Terms', 'post_status' => 'draft', 'post_content' => 'Old.'], true);
        $about = wp_insert_post(['post_type' => 'page', 'post_title' => 'About us', 'post_status' => 'publish', 'post_content' => 'Ours.'], true);
        self::assertIsInt($page);
        self::assertIsInt($about);
        update_option(OptionLegalSettingsRepository::OPTION, ['terms' => $page] + (\is_array($legal) ? $legal : []));

        $listed = self::arrayOf(self::at($this->mcp('tools/call', ['name' => 'list_pages', 'arguments' => []]), 'result', 'structuredContent'));
        self::assertContains($page, array_column($listed, 'id'));
        self::assertNotContains($about, array_column($listed, 'id'));
        self::assertSame('terms', array_column($listed, 'for', 'id')[$page]);
        foreach (['show_page' => ['id' => $about], 'change_page' => ['id' => $about, 'content' => 'x']] as $name => $arguments) {
            $refused = $this->mcp('tools/call', ['name' => $name, 'arguments' => $arguments]);
            self::assertStringContainsString('not one of the shop\'s pages', self::textAt($refused, 'result', 'content', 0, 'text'), $name);
        }
        self::assertSame('Ours.', get_post_field('post_content', $about));
        self::assertTrue(self::at($this->mcp('tools/call', ['name' => 'change_page', 'arguments' => ['id' => $productId, 'content' => 'x']]), 'result', 'isError'), 'pages only');

        $was = fn(int $of = 0): string => self::textAt($this->mcp('tools/call', ['name' => 'show_page', 'arguments' => ['id' => $of === 0 ? $page : $of]]), 'result', 'structuredContent', 'was');
        $read = $was();
        $edited = $this->mcp('tools/call', ['name' => 'change_page', 'arguments' => ['id' => $page, 'was' => $read, 'content' => 'New terms.']]);
        self::assertSame('New terms.', self::at($edited, 'result', 'structuredContent', 'content'));
        // The page is not as it was read any more: neither tool writes over it, and the owner is not asked for nothing.
        foreach (['change_page', 'publish_page'] as $tool) {
            foreach ([['was' => $read], []] as $mark) {
                $stale = $this->mcp('tools/call', ['name' => $tool, 'arguments' => ['id' => $page, 'content' => 'Over it.'] + $mark]);
                self::assertStringContainsString('has changed since it was read', self::textAt($stale, 'result', 'content', 0, 'text'), $tool);
            }
        }
        // Publishing asks the owner, as customers see it; a client that cannot ask is refused.
        $asked = $this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page]]);
        self::assertStringContainsString('waits for the owner\'s yes', self::textAt($asked, 'result', 'content', 0, 'text'));
        self::assertSame('draft', get_post_status($page));
        $question = $this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page, 'was' => $was(), 'content' => '<p>Final terms.</p>'], '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]]]);
        $message = self::textAt($question, 'result', 'inputRequests', 'confirm', 'params', 'message');
        self::assertStringContainsString('Puts the page "Terms" live for customers', $message);
        self::assertStringContainsString("With this text, all of it:\n> Final terms.", $message);
        // A draft's text was changed without asking: the owner reads it before it goes live, whoever wrote it.
        $asItIs = $this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page], '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]]]);
        self::assertStringContainsString('New terms.', self::textAt($asItIs, 'result', 'inputRequests', 'confirm', 'params', 'message'));
        foreach (['change_page' => ['id' => $page, 'was' => $was()], 'create_landing_page' => ['title' => 'X', 'patterns' => ['orillacart/shop-hero']], 'create_product' => ['name' => 'X']] as $name => $arguments) {
            $feed = $this->mcp('tools/call', ['name' => $name, 'arguments' => $arguments + [$name === 'create_product' ? 'description' : 'content' => '<!-- wp:rss {"feedURL":"https://a.example/f"} /-->']]);
            self::assertStringContainsString('core/rss may not be written here', self::textAt($feed, 'result', 'content', 0, 'text'), $name);
        }
        self::assertSame('New terms.', get_post_field('post_content', $page));
        // A long text is read whole: its start in the question, all of it on the shop's page.
        $long = implode('', array_map(static fn(int $n): string => "<!-- wp:paragraph --><p>Clause {$n}: the buyer and the shop agree on this, as written here.</p><!-- /wp:paragraph -->\n", range(1, 120)));
        $longQuestion = $this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page, 'was' => $was(), 'content' => $long], '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]]]);
        $longMessage = self::textAt($longQuestion, 'result', 'inputRequests', 'confirm', 'params', 'message');
        self::assertStringNotContainsString('Clause 120:', $longMessage);
        self::assertMatchesRegularExpression('#on the shop\'s page, to read before answering, here or there: \S+page=orillacart-approve&request=([a-f0-9]{32})#', $longMessage);
        $token = preg_match('#request=([a-f0-9]{32})#', $longMessage, $found) === 1 ? $found[1] : '';
        $approvals = new TransientCallApprovals(new OnceClaims(ShopDatabase::keptClaims(), new NativeClock()), new NativeClock());
        $onPage = $approvals->byToken($token);
        self::assertNotNull($onPage);
        self::assertStringContainsString("- Paragraph: \"Clause 1: the buyer and the shop agree on this, as written here.\"\n- Paragraph: \"Clause 2:", $onPage->what, 'a paragraph a line');
        self::assertStringContainsString('Clause 120: the buyer', $onPage->what, 'the whole text');
        $approvals->spend($onPage);
        wp_update_post(['ID' => $page, 'post_status' => 'publish']);
        $published = $this->mcp('tools/call', ['name' => 'change_page', 'arguments' => ['id' => $page, 'content' => 'Quietly.']]);
        self::assertStringContainsString('publish_page', self::textAt($published, 'result', 'content', 0, 'text'), 'a published page is not changed without asking');
        self::assertSame('New terms.', get_post_field('post_content', $page));
        // Nor a scheduled page, which goes live by itself, or a private one: only a draft or one pending review.
        foreach (['private' => null, 'future' => gmdate('Y-m-d H:i:s', time() + 86400)] as $status => $date) {
            wp_update_post(['ID' => $page, 'post_status' => $status] + ($date === null ? [] : ['post_date_gmt' => $date, 'post_date' => get_date_from_gmt($date)]));
            self::assertSame($status, get_post_status($page));
            $refused = $this->mcp('tools/call', ['name' => 'change_page', 'arguments' => ['id' => $page, 'content' => 'Quietly.']]);
            self::assertStringContainsString("is {$status}: change_page edits only a draft", self::textAt($refused, 'result', 'content', 0, 'text'));
        }
        wp_update_post(['ID' => $page, 'post_status' => 'pending']);
        self::assertSame('Pending.', self::at($this->mcp('tools/call', ['name' => 'change_page', 'arguments' => ['id' => $page, 'was' => $was(), 'content' => 'Pending.']]), 'result', 'structuredContent', 'content'));

        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        self::assertSame('CALL /assistant/change_page', $wpdb->get_var("SELECT route FROM {$wpdb->prefix}orillacart_change_log ORDER BY id DESC LIMIT 1"));

        // A landing page made from the shop's patterns is then one of the shop's pages; the site's others are still not.
        $patterns = self::arrayOf(self::at($this->mcp('tools/call', ['name' => 'list_patterns', 'arguments' => []]), 'result', 'structuredContent'));
        self::assertContains('orillacart/shop-hero', array_column($patterns, 'name'));
        $made = $this->mcp('tools/call', ['name' => 'create_landing_page', 'arguments' => ['title' => 'Summer', 'patterns' => ['orillacart/shop-hero', 'orillacart/new-arrivals'], 'content' => '<!-- wp:paragraph --><p>See you soon.</p><!-- /wp:paragraph -->']]);
        $landing = self::at($made, 'result', 'structuredContent', 'id');
        self::assertIsInt($landing);
        self::assertSame(['landing', 'draft'], [self::at($made, 'result', 'structuredContent', 'for'), get_post_status($landing)]);
        $text = (string) get_post_field('post_content', $landing);
        self::assertStringContainsString('wp:orillacart/products', $text);
        self::assertStringEndsWith('<p>See you soon.</p><!-- /wp:paragraph -->', $text);
        self::assertContains($landing, array_column(self::arrayOf(self::at($this->mcp('tools/call', ['name' => 'list_pages', 'arguments' => []]), 'result', 'structuredContent')), 'id'));
        self::assertSame('Later.', self::at($this->mcp('tools/call', ['name' => 'change_page', 'arguments' => ['id' => $landing, 'was' => $was($landing), 'content' => 'Later.']]), 'result', 'structuredContent', 'content'));
        self::assertTrue(self::at($this->mcp('tools/call', ['name' => 'create_landing_page', 'arguments' => ['title' => 'X', 'patterns' => ['core/nothing']]]), 'result', 'isError'), 'only the shop\'s patterns');

        wp_delete_post($landing, true);
        wp_delete_post($page, true);
        wp_delete_post($about, true);
        update_option(OptionLegalSettingsRepository::OPTION, $legal);
        wp_delete_post($productId, true);
        wp_delete_attachment($imageId, true);
        wp_delete_term($categoryId, 'orillacart_category');
        foreach (['Assistant desk lamps', 'Assistant lighting'] as $name) {
            $term = get_term_by('name', $name, 'orillacart_category');
            if ($term instanceof \WP_Term) {
                wp_delete_term($term->term_id, 'orillacart_category');
            }
        }
    }

    public function testATemplateIsTriedOnADraftAndGivenToEveryProductOnlyWithTheOwnersYes(): void
    {
        $product = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Trial lamp', 'post_status' => 'draft']);
        self::assertIsInt($product);
        $this->connect('read_write');
        $shown = self::at($this->mcp('tools/call', ['name' => 'show_template', 'arguments' => ['name' => 'product']]), 'result', 'structuredContent');
        self::assertFalse(self::at($shown, 'changed'));
        $blocks = str_replace('<!-- wp:orillacart/product-price /-->', '<!-- wp:paragraph --><p>Made by hand.</p><!-- /wp:paragraph --><!-- wp:orillacart/product-price /-->', self::textAt($shown, 'content'));
        try {
            $trial = $this->mcp('tools/call', ['name' => 'try_template', 'arguments' => ['product_id' => $product, 'content' => $blocks]]);
            self::assertFalse(self::at($trial, 'result', 'isError'), (string) wp_json_encode($trial));

            $change = ['name' => 'product', 'was' => self::textAt($shown, 'was'), 'from_trial' => $product];
            $asked = $this->mcp('tools/call', ['name' => 'change_template', 'arguments' => $change]);
            self::assertStringContainsString('waits for the owner\'s yes', self::textAt($asked, 'result', 'content', 0, 'text'));
            $question = $this->mcp('tools/call', ['name' => 'change_template', 'arguments' => $change, '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]]]);
            $message = self::textAt($question, 'result', 'inputRequests', 'confirm', 'params', 'message');
            self::assertStringContainsString('every page made from it looks different to customers at once', $message);
            self::assertStringContainsString('Trial lamp', $message);
            $after = $this->mcp('tools/call', ['name' => 'show_template', 'arguments' => ['name' => 'product']]);
            self::assertFalse(self::at($after, 'result', 'structuredContent', 'changed'), 'nothing changed without the yes');
        } finally {
            $this->mcp('tools/call', ['name' => 'end_template_trial', 'arguments' => ['product_id' => $product]]);
            foreach (get_posts(['post_type' => 'wp_template', 'post_status' => 'any', 'name' => 'orillacart-trial-' . $product]) as $left) {
                wp_delete_post($left->ID, true);
            }
            wp_delete_post($product, true);
        }
    }

    public function testTheOwnersPageCanStopTheAskingForOneToolForAWhile(): void
    {
        $legal = get_option(OptionLegalSettingsRepository::OPTION);
        $page = wp_insert_post(['post_type' => 'page', 'post_title' => 'Terms', 'post_status' => 'draft', 'post_content' => 'Old.'], true);
        self::assertIsInt($page);
        update_option(OptionLegalSettingsRepository::OPTION, ['terms' => $page] + (\is_array($legal) ? $legal : []));
        $this->connect('read_write', null, 'page');
        $owner = get_current_user_id();

        $asked = $this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page]]);
        $text = self::textAt($asked, 'result', 'content', 0, 'text');
        $token = preg_match('#request=([a-f0-9]{32})#', $text, $found) === 1 ? $found[1] : '';
        $approval = new TransientCallApprovals(new OnceClaims(ShopDatabase::keptClaims(), new NativeClock()), new NativeClock())->byToken($token);
        self::assertNotNull($approval);
        self::assertSame(['publish_page', 60], [$approval->tool, $approval->allowFor], 'a page: the owner may stop the asking for an hour');

        // The owner answers on the page, logged in, with the button that also stops the asking.
        $key = $_SERVER['HTTP_AUTHORIZATION'];
        unset($_SERVER['HTTP_AUTHORIZATION']);
        apply_filters('determine_current_user', 0);
        wp_set_current_user($owner);
        $container = self::kernel()->container();
        $keys = $container->get(AssistantKeys::class);
        $log = $container->get(ChangeLog::class);
        self::assertInstanceOf(AssistantKeys::class, $keys);
        self::assertInstanceOf(ChangeLog::class, $log);
        $approvalPage = new CallApprovalPage(new TransientCallApprovals(new OnceClaims(ShopDatabase::keptClaims(), new NativeClock()), new NativeClock()), $keys, $log, new NativeClock());
        $_GET = ['request' => $token];
        ob_start();
        $approvalPage->render();
        $html = (string) ob_get_clean();
        $_GET = [];
        self::assertStringContainsString('value="approve_for_a_while"', $html);
        self::assertStringContainsString('1 hour', $html);
        $_POST = ['request' => $token, 'decision' => 'approve_for_a_while', '_wpnonce' => wp_create_nonce(CallApprovalPage::ACTION)];
        $_REQUEST = $_POST;
        $redirected = static function (string $location): string {
            // The redirect ends the request: the test stops it here instead.
            if ($location !== '') {
                throw new \RuntimeException('redirected');
            }

            return $location;
        };
        add_filter('wp_redirect', $redirected);
        try {
            // The plugin's own hook, as admin-post.php runs it.
            do_action('admin_post_' . CallApprovalPage::ACTION);
            self::fail('The answer goes back to the page.');
        } catch (\RuntimeException $e) {
            self::assertSame('redirected', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirected);
            $_POST = $_REQUEST = [];
        }
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        self::assertStringContainsString('publish_page', (string) $wpdb->get_var("SELECT assistant FROM {$wpdb->prefix}orillacart_api_keys ORDER BY id DESC LIMIT 1"), 'kept with the key');
        self::assertSame('POST /assistant/allowances', $wpdb->get_var("SELECT route FROM {$wpdb->prefix}orillacart_change_log ORDER BY id DESC LIMIT 1"), 'in the change log');
        $_GET = ['request' => $token];
        ob_start();
        $approvalPage->render();
        self::assertStringContainsString('without asking', (string) ob_get_clean());
        $_GET = [];

        $_SERVER['HTTP_AUTHORIZATION'] = $key;
        $user = apply_filters('determine_current_user', 0);
        wp_set_current_user(\is_int($user) ? $user : 0);
        self::assertFalse(self::at($this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page]]), 'result', 'isError'), 'the call asked about runs');
        self::assertSame('publish', get_post_status($page));
        wp_update_post(['ID' => $page, 'post_status' => 'draft']);
        $again = $this->mcp('tools/call', ['name' => 'publish_page', 'arguments' => ['id' => $page, 'was' => self::textAt($this->mcp('tools/call', ['name' => 'show_page', 'arguments' => ['id' => $page]]), 'result', 'structuredContent', 'was'), 'content' => '<p>Other terms.</p>']]);
        self::assertFalse(self::at($again, 'result', 'isError'), 'and the same tool with other arguments, unasked: ' . wp_json_encode($again));
        self::assertSame('publish', get_post_status($page));

        // Taken back in the key's settings.
        $keyId = (int) $wpdb->get_var("SELECT id FROM {$wpdb->prefix}orillacart_api_keys ORDER BY id DESC LIMIT 1");
        unset($_SERVER['HTTP_AUTHORIZATION']);
        apply_filters('determine_current_user', 0);
        wp_set_current_user($owner);
        $listed = $this->data($this->request('GET', "/api-keys/{$keyId}/assistant/allowances"));
        self::assertSame(['publish_page'], array_column(self::arrayOf($listed['allowances'] ?? null), 'tool'));
        $ended = $this->data($this->request('DELETE', "/api-keys/{$keyId}/assistant/allowances/publish_page", nonce: true));
        self::assertSame([], $ended['allowances'] ?? null);
        // The REST request ran in a container of its own, so the key is read again from the table, as the next request does.
        self::assertStringNotContainsString('publish_page', (string) $wpdb->get_var("SELECT assistant FROM {$wpdb->prefix}orillacart_api_keys WHERE id = {$keyId}"), 'taken back');

        wp_delete_post($page, true);
        update_option(OptionLegalSettingsRepository::OPTION, $legal);
    }

    /** PLAN 1003: the owner's yes to an enable is for the extension's files as they were when asked. */
    public function testAnEnableTheOwnerSaidYesToDoesNotRunOnceItsFilesChanged(): void
    {
        $this->actAs('administrator');
        $this->request('POST', '/addons/extensions', ['id' => 'approved', 'name' => 'Approved', 'files' => ['main.ocs' => "extension \"approved\" { name: \"Approved\" }\non person_erased nothing\nfn hello() { return \"hi\" }\n"]], nonce: true);
        // Read as the owner logged in: the assistant's key opens its own endpoint only.
        $digest = $this->data($this->request('GET', '/addons/extensions/approved'))['files_digest'] ?? null;
        self::assertIsString($digest);
        $this->connect('read_write', null, 'page');
        $owner = get_current_user_id();
        $call = ['name' => 'extensions_enable', 'arguments' => ['id' => 'approved', 'files_digest' => $digest, 'grant' => []]];

        $asked = $this->mcp('tools/call', $call);
        $token = preg_match('#request=([a-f0-9]{32})#', self::textAt($asked, 'result', 'content', 0, 'text'), $found) === 1 ? $found[1] : '';
        $approval = new TransientCallApprovals(new OnceClaims(ShopDatabase::keptClaims(), new NativeClock()), new NativeClock())->byToken($token);
        self::assertNotNull($approval);
        self::assertStringContainsString('main.ocs (', $approval->what, 'the owner reads each file with its fingerprint');

        // The owner says yes on the shop's page.
        $key = $_SERVER['HTTP_AUTHORIZATION'];
        unset($_SERVER['HTTP_AUTHORIZATION']);
        apply_filters('determine_current_user', 0);
        wp_set_current_user($owner);
        $container = self::kernel()->container();
        $keys = $container->get(AssistantKeys::class);
        $log = $container->get(ChangeLog::class);
        self::assertInstanceOf(AssistantKeys::class, $keys);
        self::assertInstanceOf(ChangeLog::class, $log);
        $_POST = ['request' => $token, 'decision' => 'approve', '_wpnonce' => wp_create_nonce(CallApprovalPage::ACTION)];
        $_REQUEST = $_POST;
        $redirected = static function (string $location): string {
            if ($location !== '') {
                throw new \RuntimeException('redirected');
            }

            return $location;
        };
        add_filter('wp_redirect', $redirected);
        try {
            do_action('admin_post_' . CallApprovalPage::ACTION);
            self::fail('The answer goes back to the page.');
        } catch (\RuntimeException $e) {
            self::assertSame('redirected', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirected);
            $_POST = $_REQUEST = [];
        }

        // Then the script changes, and the assistant calls again with the yes it was given.
        self::assertSame(200, $this->request('PUT', '/addons/extensions/approved/files/main.ocs', ['content' => "extension \"approved\" { name: \"Approved\" }\non person_erased nothing\nfn hello() { return \"other\" }\n"], nonce: true)->get_status());
        $_SERVER['HTTP_AUTHORIZATION'] = $key;
        $user = apply_filters('determine_current_user', 0);
        wp_set_current_user(\is_int($user) ? $user : 0);
        $again = $this->mcp('tools/call', $call);
        self::assertTrue(self::at($again, 'result', 'isError'), (string) wp_json_encode($again));
        self::assertStringContainsString('changed since they were shown', self::textAt($again, 'result', 'content', 0, 'text'));

        unset($_SERVER['HTTP_AUTHORIZATION']);
        apply_filters('determine_current_user', 0);
        wp_set_current_user($owner);
        self::assertSame('draft', $this->data($this->request('GET', '/addons/extensions/approved'))['state'] ?? null, 'not switched on');
        $this->request('DELETE', '/addons/extensions/approved', nonce: true);
    }

    public function testSwitchingAnExtensionOnOrOffAsksWhateverOneRiskTheOwnerLeftOut(): void
    {
        $this->actAs('administrator');
        foreach (['quiet' => 'main.ocs', 'paged' => 'templates/page.html'] as $id => $other) {
            $this->request('POST', '/addons/extensions', ['id' => $id, 'name' => ucfirst($id), 'files' => ['main.ocs' => "extension \"{$id}\" { name: \"{$id}\" }\non person_erased nothing\n"] + [$other => '<p>Hello</p>']], nonce: true);
        }
        $digests = array_map(fn(string $id): mixed => $this->data($this->request('GET', '/addons/extensions/' . $id))['files_digest'] ?? null, ['quiet' => 'quiet', 'paged' => 'paged']);
        $this->connect('read_write', array_values(array_diff(Tool::RISKS, [Tool::OPENING])));
        try {
            foreach (['extensions_enable', 'extensions_disable'] as $tool) {
                $asked = $this->mcp('tools/call', ['name' => $tool, 'arguments' => ['id' => 'quiet'] + ($tool === 'extensions_enable' ? ['files_digest' => $digests['quiet'], 'grant' => []] : [])]);
                self::assertStringContainsString('waits for the owner\'s yes', self::textAt($asked, 'result', 'content', 0, 'text'), $tool);
            }
            // A key may never publish raw HTML, which a template is: the owner is not asked for nothing.
            $never = self::textAt($this->mcp('tools/call', ['name' => 'extensions_enable', 'arguments' => ['id' => 'paged', 'files_digest' => $digests['paged'], 'grant' => []]]), 'result', 'content', 0, 'text');
            self::assertStringContainsString('raw HTML', $never);
            self::assertStringNotContainsString('waits for the owner', $never);
        } finally {
            unset($_SERVER['HTTP_AUTHORIZATION']);
            apply_filters('determine_current_user', 0);
            $this->actAs('administrator');
            foreach (['quiet', 'paged'] as $id) {
                $this->request('DELETE', '/addons/extensions/' . $id, nonce: true);
            }
        }
    }

    public function testRearrangingThePageCustomersPayOnAsksWithAllItWillHold(): void
    {
        $this->connect('read_write');
        $shown = self::at($this->mcp('tools/call', ['name' => 'show_page_layout', 'arguments' => ['page' => 'checkout']]), 'result', 'structuredContent');
        $content = str_replace('<!-- wp:orillacart/checkout-contact', '<!-- wp:paragraph --><p>We pack by hand.</p><!-- /wp:paragraph --><!-- wp:orillacart/checkout-contact', self::textAt($shown, 'content'));
        $may = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => new \stdClass()]]]];

        $question = $this->mcp('tools/call', ['name' => 'change_page_layout', 'arguments' => ['page' => 'checkout', 'was' => self::textAt($shown, 'was'), 'content' => $content]] + $may);

        $message = self::textAt($question, 'result', 'inputRequests', 'confirm', 'params', 'message');
        self::assertStringContainsString('Rearranges the page "Checkout" for every customer, at once.', $message);
        self::assertStringContainsString('We pack by hand.', $message);
        foreach (['stale' => ['was' => 'other', 'content' => $content], 'no order button' => ['was' => self::textAt($shown, 'was'), 'content' => '<!-- wp:orillacart/checkout-form --><!-- wp:orillacart/checkout-contact /--><!-- /wp:orillacart/checkout-form -->']] as $why => $arguments) {
            $refused = $this->mcp('tools/call', ['name' => 'change_page_layout', 'arguments' => ['page' => 'checkout'] + $arguments] + $may);
            self::assertTrue(self::at($refused, 'result', 'isError'), $why);
            self::assertStringNotContainsString('waits for', self::textAt($refused, 'result', 'content', 0, 'text'), 'the owner is not asked for nothing');
        }
        self::assertSame(self::textAt($shown, 'was'), self::textAt($this->mcp('tools/call', ['name' => 'show_page_layout', 'arguments' => ['page' => 'checkout']]), 'result', 'structuredContent', 'was'), 'nothing changed without the yes');
    }

    public function testAReadOnlyKeyIsOfferedOnlyWhatReads(): void
    {
        $this->connect('read');

        $names = self::names(self::at($this->mcp('tools/list'), 'result', 'tools'));
        self::assertContains('list_orders', $names);
        self::assertNotContains('create_tax_group', $names);
        self::assertSame(-32602, self::at($this->mcp('tools/call', ['name' => 'create_tax_group', 'arguments' => ['name' => 'Books']]), 'error', 'code'));
    }

    public function testWhatIsGoodOnceIsClaimedOnceInTheDatabase(): void
    {
        $claims = new OnceClaims(ShopDatabase::keptClaims(), new NativeClock());
        $what = 'test|' . wp_generate_password(12, false);

        self::assertTrue($claims->claim($what, time() + 60));
        self::assertFalse($claims->claim($what, time() + 60), 'claimed already: a second retry does not run');
        // A claim that ran out is taken again in its place; the others that ran out are cleared hourly (PLAN 1223).
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $stale = 'test|' . wp_generate_password(12, false);
        self::assertTrue($claims->claim($stale, time() - 1));
        self::assertTrue($claims->claim($stale, time() + 60), 'ran out: taken again');
        self::assertSame('1', $wpdb->get_var((string) $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE option_name = %s', $wpdb->options, '_orillacart_once_' . hash('sha256', $stale))), 'in the same row');
        self::assertFalse($claims->claim($stale, time() + 60), 'held again');
        ShopDatabase::keptClaims()->release(ClaimPrefix::Once, $stale);

        // An approval spent twice, as by two retries: only the first spends it.
        $approvals = new TransientCallApprovals($claims, new NativeClock());
        $approval = $approvals->ask(new Caller(1, null, false), new ApprovalRequest('digest', 'Refund order', 'Money moves.', 'Gives 5.00 back.'), 60);
        $approvals->answer($approval, true);
        self::assertTrue($approvals->spend($approval));
        self::assertFalse($approvals->spend($approval));
        self::assertNull($approvals->byToken($approval->token));
    }

    public function testTheOwnersYesIsSignedAndGoodOnce(): void
    {
        $states = new SignedRequestStates(new OnceClaims(ShopDatabase::keptClaims(), new NativeClock()), new NativeClock());

        $state = $states->issue(['user' => 1, 'call' => 'abc'], 60);
        [$body, $signature] = explode('.', $state);
        self::assertNull($states->redeem($body . 'x.' . $signature), 'a changed state is refused');
        self::assertSame(['user' => 1, 'call' => 'abc'], $states->redeem($state));
        self::assertNull($states->redeem($state), 'a yes is good once');
        self::assertNull($states->redeem($states->issue(['user' => 1], -1)), 'a state that ran out is refused');
    }

    public function testAManagerLoggedInCanCallAToolThatChangesSomething(): void
    {
        $this->actAs('administrator');
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/mcp');
        $request->set_header('Content-Type', 'application/json');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        $request->set_header('MCP-Protocol-Version', '2025-06-18');
        $request->set_body((string) wp_json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_tax_group', 'arguments' => ['name' => 'Logged in']]]));
        $answer = json_decode((string) wp_json_encode(rest_do_request($request)->get_data()), true);

        self::assertFalse(self::at($answer, 'result', 'isError'), 'the endpoint checked the nonce; the route the tool runs does not ask again');
        self::assertSame('Logged in', self::at($answer, 'result', 'structuredContent', 'name'));
    }

    public function testNewTextsForAPrivateOrScheduledProductDoNotPutItOnSale(): void
    {
        $this->actAs('administrator');
        $tools = self::kernel()->container()->get(AssistantTools::class);
        self::assertInstanceOf(AssistantTools::class, $tools);
        $caller = new Caller(get_current_user_id(), null, false, new AssistantChoices());
        $states = [];
        foreach (['private', 'future', 'publish', 'draft'] as $state) {
            $id = wp_insert_post(['post_type' => 'orillacart_product', 'post_title' => 'Lamp', 'post_status' => $state, 'post_date' => $state === 'future' ? gmdate('Y-m-d H:i:s', time() + 86400) : ''], true);
            self::assertIsInt($id);
            self::assertSame($state, get_post_field('post_status', $id), 'as made');

            $outcome = $tools->call('publish_product', ['id' => $id, 'short_description' => 'Bright.'], $caller);

            self::assertFalse($outcome?->isError(), $state);
            self::assertSame('Bright.', get_post_field('post_excerpt', $id));
            $states[$state] = get_post_status($id);
        }

        self::assertSame(['private' => 'private', 'future' => 'future', 'publish' => 'publish', 'draft' => 'publish'], $states, 'only a draft goes on sale unasked for');
    }

    public function testEveryAreaAnswersACallOfOneOfItsReadingTools(): void
    {
        $this->actAs('administrator');
        $tools = self::kernel()->container()->get(AssistantTools::class);
        self::assertInstanceOf(AssistantTools::class, $tools);
        $caller = new Caller(get_current_user_id(), null, false, new AssistantChoices());

        // Per area, its reading tools that need no arguments: lists, settings, overviews.
        $byArea = [];
        $byId = [];
        foreach ($tools->offered($caller) as $tool) {
            $required = $tool->inputSchema['required'] ?? [];
            if (str_starts_with($tool->area, self::SCRIPTS)) {
                // An add-on's own tools (an installed extension's routes): what they need is the add-on's to say.
                continue;
            }
            if ($tool->readOnly && ($required === [] || $required === ['kind'])) {
                $byArea[$tool->area][] = $tool->name;
            } elseif ($tool->readOnly && $required === ['id']) {
                $byId[$tool->area][] = $tool->name;
            }
        }
        $answered = [];
        foreach ($byArea as $area => $names) {
            sort($names);
            $outcome = $tools->call($names[0], $area === 'Records' ? ['kind' => 'products'] : [], $caller);
            self::assertNotNull($outcome, $names[0]);
            self::assertFalse($outcome->isError(), "{$area}: {$names[0]} refused: " . ($outcome->refusal ?? ''));
            $answered[] = $area;
        }
        // An area whose every read is of one thing (an order's returns): asked of none, it says so.
        foreach (array_diff_key($byId, $byArea) as $area => $names) {
            sort($names);
            $outcome = $tools->call($names[0], ['id' => 999999999], $caller);
            self::assertNotNull($outcome, $names[0]);
            self::assertStringContainsStringIgnoringCase('no ', (string) $outcome->refusal, "{$area}: {$names[0]}");
            $answered[] = $area;
        }
        $areas = array_values(array_unique(array_filter(array_map(static fn($tool): string => $tool->area, $tools->offered($caller)), static fn(string $area): bool => !str_starts_with($area, self::SCRIPTS))));
        self::assertSame([], array_values(array_diff($areas, $answered)), 'every area has a reading tool that needs nothing, and it answers');
    }

    public function testTheToolsThatOnlyReadAreWordPressAbilities(): void
    {
        if (!\function_exists('wp_get_ability')) {
            self::markTestSkipped('WordPress before 6.9 has no Abilities API.');
        }
        $this->actAs('administrator');

        $settings = wp_get_ability('orillacart/show-settings');
        self::assertInstanceOf(\WP_Ability::class, $settings);
        self::assertSame('orillacart', $settings->get_category());
        self::assertTrue(self::at($settings->get_meta_item('annotations'), 'readonly'));
        $read = $settings->execute();
        self::assertIsArray($read);
        self::assertArrayHasKey('currency', $read);

        self::assertFalse(wp_has_ability('orillacart/refund-order'), 'abilities cannot ask the owner first');
        self::assertFalse(wp_has_ability('orillacart/create-tax-group'), 'nor hold a key\'s choices, so no tool that changes something is one');
        self::assertFalse(wp_has_ability('orillacart/e2e-stamp'), 'an add-on\'s tool that changes something neither');
        self::assertTrue(wp_has_ability('orillacart/e2e-echo'), 'add-ons\' tools that read are');
    }

    public function testWithoutAKeyTheEndpointAsksForOne(): void
    {
        $response = $this->post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], []);

        self::assertSame(401, $response->get_status());
        $challenge = $response->get_headers()['WWW-Authenticate'] ?? '';
        self::assertIsString($challenge);
        self::assertStringStartsWith('Bearer realm="OrillaCart"', $challenge);
        $oauth = self::kernel()->container()->get(OAuthServer::class);
        self::assertInstanceOf(OAuthServer::class, $oauth);
        // With OAuth on offer, the challenge says where its server is (RFC 9728).
        self::assertSame($oauth->available(), str_contains($challenge, 'resource_metadata="' . rest_url('orillacart/v1/oauth/protected-resource') . '"'));
    }

    public function testAnEmptyResultStaysAnObject(): void
    {
        $this->connect('read');
        $response = $this->post(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'ping'], ['MCP-Protocol-Version' => '2025-06-18']);

        self::assertSame('{"jsonrpc":"2.0","id":9,"result":{}}', wp_json_encode($response->get_data()));
    }

    public function testABodyPhpDroppedAsTooLargeIsSaidToBe(): void
    {
        $this->connect('read_write');
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/mcp');
        $request->set_header('Content-Type', 'application/json');
        $request->set_header('Content-Length', (string) (300 * 1024 * 1024));
        $response = rest_do_request($request);

        self::assertSame(413, $response->get_status());
        $message = self::textAt(json_decode((string) wp_json_encode($response->get_data()), true), 'error', 'message');
        self::assertStringContainsString('post_max_size', $message);
        self::assertStringContainsString('file_url', $message);
    }

    /**
     * @param list<string>|null $ask the risks that wait for the owner's yes, when not all
     */
    private function connect(string $scope, ?array $ask = null, string $answer = 'app', string $role = 'orillacart_shop_manager', string $list = 'all'): void
    {
        $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Assistant', 'scope' => $scope, 'role' => $role, 'holder' => 'assistant'], nonce: true));
        $key = self::textAt($made, 'key');
        // These tests ask in the app's window; the default, the shop's page, has tests of its own.
        $chosen = $this->request('PUT', '/api-keys/' . self::intOf(self::at($made, 'api_key', 'id')) . '/assistant', ['answer' => $answer, 'list' => $list] + ($ask === null ? [] : ['ask' => $ask]), nonce: true);
        self::assertSame(200, $chosen->get_status(), (string) wp_json_encode($chosen->get_data()));
        wp_set_current_user(0);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $key;
        $_SERVER['REQUEST_URI'] = '/wp-json/orillacart/v1/mcp';
        rest_get_server();
        $user = apply_filters('determine_current_user', 0);
        wp_set_current_user(\is_int($user) ? $user : 0);
        self::assertGreaterThan(0, get_current_user_id());
    }

    /**
     * A modern (2026-07-28) request with its headers, and its answer as arrays.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function mcp(string $method, array $params = []): array
    {
        $params['_meta'] ??= ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new \stdClass()];
        $headers = ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method];
        if (isset($params['name']) && \is_string($params['name'])) {
            $headers['Mcp-Name'] = $params['name'];
        }
        $response = $this->post(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], $headers);
        $decoded = json_decode((string) wp_json_encode($response->get_data()), true);
        self::assertIsArray($decoded);

        return array_filter($decoded, \is_string(...), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param array<string, mixed>  $message
     * @param array<string, string> $headers
     */
    private function post(array $message, array $headers): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/mcp');
        $request->set_header('Content-Type', 'application/json');
        foreach ($headers as $name => $value) {
            $request->set_header($name, $value);
        }
        $request->set_body((string) wp_json_encode($message));
        $response = rest_do_request($request);
        // As WordPress serves it: the shop's REST answers pass rest_post_dispatch.
        $served = apply_filters('rest_post_dispatch', $response, rest_get_server(), $request);
        \assert($served instanceof \WP_REST_Response);

        return $served;
    }

    /**
     * The names of the tools listed.
     *
     * @return list<mixed>
     */
    private static function names(mixed $tools): array
    {
        self::assertIsArray($tools);

        return array_column($tools, 'name');
    }

    private static function intOf(mixed $value): int
    {
        self::assertIsInt($value);

        return $value;
    }
}
