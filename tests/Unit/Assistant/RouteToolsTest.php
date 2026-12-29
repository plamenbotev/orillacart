<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\Dto\RouteTool;
use OrillaCart\Assistant\Application\RouteTools;
use OrillaCart\Extension\Assistant\Tool as ExtensionTool;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\AddedRoute;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\Http\Routing\RouteInputs;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use OrillaCartExtensions\Tests\Fixtures\OwnServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Every shop manager's route is one of the assistant's tools, or its action says why not: the assistant covers
 * all administration because a new route is a new tool. Each tool says what it does, and its schema holds.
 */
final class RouteToolsTest extends TestCase
{
    private static ?RouteTools $tools = null;
    private static ?RouteCollection $routes = null;
    /** @var array<string, AddedRoute> OrillaCart Extensions' routes, by their tool's name, else by method and path */
    private static array $added = [];

    public function testEveryManagersRouteIsAToolOrSaysWhyNot(): void
    {
        $missing = [];
        foreach (self::routes()->all() as $route) {
            if ($route->signed || \in_array($route->capability, [Route::PUBLIC, Capability::ACCOUNT], true)) {
                continue;
            }
            $attribute = RouteTools::attribute($route->action, $route->path);
            if ($attribute?->leftOut !== null) {
                self::assertNotSame('', trim($attribute->leftOut), "{$route->action} leaves its route out without a reason.");
                continue;
            }
            foreach ($route->methods as $method) {
                $found = array_filter(self::catalogue()->all(), static fn(RouteTool $tool): bool => $tool->path === $route->path && $tool->method === $method);
                if ($found === []) {
                    $missing[] = "{$method} {$route->path}";
                }
            }
        }

        self::assertNotEmpty(self::$added);
        foreach (self::$added as $name => $route) {
            if ($route->tool === null && !isset(self::NO_TOOL[$name])) {
                $missing[] = $name;
            }
        }

        self::assertSame([], $missing, 'These routes are neither tools nor left out with #[Tool(leftOut: …)].');
    }

    /** OrillaCart Extensions' routes that are no tool, and why. */
    private const array NO_TOOL = [
        'GET /addons/extensions/failure-mail' => 'the owner\'s choice of the mail they get, shown where it is made: on the Extensions screen',
        'PUT /addons/extensions/failure-mail' => 'the owner\'s choice of the mail they get, which no assistant switches off for them',
        'GET /addons/extensions/shopper-values' => 'the owner\'s choice on visitors\' privacy, shown where it is made: on the Extensions screen',
        'PUT /addons/extensions/shopper-values' => 'the owner\'s choice on visitors\' privacy, which no assistant makes for them',
        'GET /addons/extensions/{id}/recordings/{recording}' => 'every step of a run with its variables, for a debugger to step through: the assistant reads it summed up with extensions_debug',
        'GET /addons/extensions/{id}/views' => 'what the admin\'s Preview lets the owner choose from: the assistant reads the files, which say it, with extensions_show',
        'POST /addons/extensions/{id}/preview-page' => 'the page of the admin\'s sandboxed frame, for a browser to draw: the assistant has extensions_preview, which answers what the view shows',
        'POST /addons/extensions/{id}/frame-errors' => 'sent by a visitor\'s browser: the assistant reads what was sent with extensions_list_runs',
    ];

    public function testTestingAndDebuggingAnExtensionTakeTheFilesTheySayTheyTake(): void
    {
        $tools = self::everyTool();
        foreach (['extensions_test' => ['files', 'debug'], 'extensions_debug' => ['files', 'test', 'recording']] as $name => $arguments) {
            $found = array_values(array_filter($tools, static fn(RouteTool $tool): bool => $tool->name === $name))[0] ?? null;
            self::assertNotNull($found, $name);
            $properties = \is_array($found->inputSchema['properties'] ?? null) ? $found->inputSchema['properties'] : [];
            foreach ($arguments as $argument) {
                self::assertArrayHasKey($argument, $properties, "{$name} says it takes {$argument}");
            }
            self::assertStringContainsString('null removes one', $found->description, "{$name} says the files sent lie over the saved ones");
        }
    }

    #[DataProvider('tools')]
    public function testTheToolSaysWhatItDoes(RouteTool $tool): void
    {
        self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]{0,63}$/', $tool->name);
        self::assertNotSame('', $tool->description, "{$tool->name}: write the first paragraph of its action's docblock.");
        self::assertStringNotContainsString('@', $tool->description);
    }

    #[DataProvider('tools')]
    public function testTheSchemaHolds(RouteTool $tool): void
    {
        $schema = $tool->inputSchema;
        self::assertSame('object', $schema['type']);
        self::assertFalse($schema['additionalProperties']);
        $properties = \is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach (\is_array($schema['required'] ?? null) ? $schema['required'] : [] as $required) {
            self::assertIsString($required);
            self::assertArrayHasKey($required, $properties, "{$tool->name} requires {$required}, which it does not describe.");
        }
        foreach (array_values($tool->placeholders) as $argument) {
            self::assertArrayHasKey($argument, $properties);
        }
        $defs = \is_array($schema['$defs'] ?? null) ? $schema['$defs'] : [];
        array_walk_recursive($schema, static function (mixed $value, int|string $key) use ($defs, $tool): void {
            if ($key === '$ref') {
                self::assertIsString($value);
                self::assertArrayHasKey(substr($value, \strlen('#/$defs/')), $defs, "{$tool->name} refers to {$value}, which it does not define.");
            }
            if ($key === 'pattern') {
                self::assertIsString($value);
                self::assertNotFalse(@preg_match("\x01{$value}\x01u", ''), "{$tool->name} has a pattern that is not a pattern: {$value}");
            }
        });
        $encoded = json_encode($schema);
        self::assertIsString($encoded);
        self::assertStringNotContainsString('"properties":[]', $encoded, 'An empty list where JSON Schema wants an object.');
    }

    /**
     * The tools that change something and run without the owner's yes. Each one's action says why with
     * #[Tool(unasked: …)]: a change that moves no money, tells no customer, deletes nothing, does not open or
     * close the shop and changes no page customers read. The list makes adding one a change seen here too.
     */
    private const array UNASKED = [
        'add_customer_note',
        'cancel_shipment',
        'choose_order_columns',
        'choose_product_columns',
        'clear_problems',
        'create_attribute_set',
        'create_customer_group',
        'create_search_filter',
        'create_shipping_class',
        'create_stockroom',
        'create_tax_group',
        'extensions_delete_file',
        'extensions_delete_recording',
        'extensions_import',
        'extensions_install',
        'extensions_restore_version',
        'extensions_stop_capture',
        'extensions_upload',
        'extensions_write_file',
        'finish_setup',
        'mark_order_handled',
        'rebuild_reports',
        'rebuild_search_index',
        'receive_return',
        'rename_customer_group',
        'rename_download',
        'rename_shipping_class',
        'restart_workers',
        'save_record_fields',
        'send_test_email',
        'update_search_filter',
        'upload_product_import',
    ];

    public function testEveryChangeSaysWhatItRisksOrWhyItNeedNotAsk(): void
    {
        $unmarked = [];
        foreach (self::everyTool() as $tool) {
            if ($tool->readOnly || $tool->method === 'DELETE') {
                continue;
            }
            $said = self::said($tool);
            if ($said?->risk === null && $said?->unasked === null) {
                $unmarked[] = $tool->name;
            }
        }

        self::assertSame([], $unmarked, 'These tools change something and say neither what they risk nor why they need not ask: give their action #[Tool(risk: …)] or #[Tool(unasked: \'why\')]. Until then they ask as Tool::CHANGES.');
    }

    public function testEveryChangeTheOwnerIsNotAskedAboutIsChosen(): void
    {
        $unasked = [];
        foreach (self::everyTool() as $tool) {
            if (!$tool->readOnly && $tool->risk === null) {
                self::assertNotNull($tool->unasked, "{$tool->name} runs unasked without saying why.");
                $unasked[] = $tool->name;
            }
        }
        sort($unasked);

        self::assertSame(self::UNASKED, $unasked, 'A tool that changes something runs unasked only when its action says why with #[Tool(unasked: …)] and it is listed in UNASKED.');
    }

    public function testWhatOnlyWorksSomethingOutIsRead(): void
    {
        $reading = array_column(array_filter([...self::everyTool()], static fn(RouteTool $tool): bool => $tool->readOnly), 'name');

        foreach (['refund_worth', 'quote_order'] as $tool) {
            self::assertContains($tool, $reading, 'it fills no change log, and a read key may ask');
        }
    }

    public function testAChangeThatSaysNothingAsks(): void
    {
        self::assertSame(Tool::CHANGES, RouteTools::risk(null, 'POST'));
        self::assertSame(Tool::CHANGES, RouteTools::risk(new Tool(name: 'something'), 'PUT'));
        self::assertSame(Tool::DELETING, RouteTools::risk(null, 'DELETE'));
        self::assertNull(RouteTools::risk(null, 'POST', readOnly: true));
        self::assertNull(RouteTools::risk(new Tool(unasked: 'only clears a flag'), 'DELETE'));
        self::assertSame(Tool::MONEY, RouteTools::risk(new Tool(risk: Tool::MONEY), 'POST'));
        self::assertContains(Tool::CHANGES, Tool::RISKS, 'the owner can tick it');
    }

    public function testAToolRunsUnaskedOnlyWithAReason(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Tool(unasked: ' ');
    }

    public function testAToolEitherRisksOrRunsUnasked(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Tool(risk: Tool::MONEY, unasked: 'nothing is charged');
    }

    public function testTheRisksAsTheOwnerWeighsThem(): void
    {
        $risks = [
            'send_customer_welcome' => Tool::CUSTOMERS, 'create_customer' => Tool::CUSTOMERS, 'resend_customer_invitation' => Tool::CUSTOMERS, 'mark_order_paid' => Tool::MONEY, 'refund_return' => Tool::MONEY, 'issue_gift_card' => Tool::MONEY,
            'adjust_order_price' => Tool::MONEY, 'give_up_refund' => Tool::MONEY, 'update_payment_method' => Tool::MONEY,
            'approve_return' => Tool::CUSTOMERS, 'refuse_return' => Tool::CUSTOMERS, 'send_shipment' => Tool::CUSTOMERS,
            'ready_for_pickup' => Tool::CUSTOMERS, 'picked_up' => Tool::CUSTOMERS, 'shipment_arrived' => Tool::CUSTOMERS,
            'new_gift_card_code' => Tool::CUSTOMERS, 'approve_tax_exemption' => Tool::CUSTOMERS, 'refuse_tax_exemption' => Tool::CUSTOMERS,
            'anonymise_order' => Tool::DELETING, 'update_legal_settings' => Tool::PUBLISHING, 'update_storefront_settings' => Tool::PUBLISHING,
            'edit_order_items' => Tool::MONEY, 'change_gift_card' => Tool::MONEY, 'update_currencies' => Tool::MONEY, 'add_tax_exemption' => Tool::MONEY,
            'update_shop_pages' => Tool::PUBLISHING, 'run_order_action' => Tool::CODE, 'change_download_allowance' => Tool::CHANGES,
            'change_download_delivery' => Tool::CHANGES, 'update_attribute_set' => Tool::CHANGES, 'mark_order_handled' => null, 'clear_problems' => null,
        ];
        foreach ($risks as $name => $risk) {
            $tool = self::catalogue()->get($name);
            self::assertNotNull($tool, $name);
            self::assertSame($risk, $tool->risk, $name);
            self::assertSame($risk !== null, $tool->destructive, "{$name}: destructive is what asks");
        }
    }

    public function testAnUnknownRiskIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Tool(risk: 'sometimes');
    }

    #[DataProvider('tools')]
    public function testItsRiskIsTheRoutes(RouteTool $tool): void
    {
        if (!$tool->readOnly) {
            $said = self::said($tool);
            self::assertTrue($tool->risk !== null || $said?->unasked !== null, "{$tool->name} changes something, so it asks, or says why not.");
        }
        self::assertFalse($tool->readOnly && $tool->destructive, "{$tool->name} only reads, so it destroys nothing.");
        self::assertTrue($tool->risk === null || $tool->risk === Tool::CODE || \in_array($tool->risk, Tool::RISKS, true));
    }

    #[DataProvider('tools')]
    public function testAnActionThatReadsTheBodyHasADtoTheSchemaComesFrom(RouteTool $tool): void
    {
        // A route of its is read by its tool's schema itself (Packages\Http\Input).
        if (isset(self::$added[$tool->name]) || $tool->readOnly || $tool->input !== null || $tool->wholeBody !== null) {
            $this->addToAssertionCount(1);

            return;
        }
        $route = array_values(array_filter(self::routes()->all(), static fn($route): bool => $route->path === $tool->path))[0];
        self::assertTrue(class_exists($route->action));
        $code = (string) file_get_contents((string) new \ReflectionClass($route->action)->getFileName());
        self::assertStringNotContainsString('getParsedBody', $code, "{$tool->name} reads a body the assistant cannot describe: map it to a DTO, or give the assistant its own tool and leave this one out.");
        self::assertStringNotContainsString('->getBody()', $code, "{$tool->name} reads its body whole: say so with #[Tool(wholeBody: [name => what it is])].");
    }

    /** @return iterable<string, array{RouteTool}> */
    public static function tools(): iterable
    {
        foreach (self::everyTool() as $tool) {
            yield $tool->name => [$tool];
        }
    }

    /**
     * The owner switches areas off for the assistant (AssistantChoices::$offAreas), and finds tools by them: a tool
     * that changes area with a move of its action between modules would come back on, unasked. Every tool is held
     * to its area here; one that is new, or moved on purpose, is written into the file with
     * `UPDATE_TOOL_AREAS=1 vendor/bin/phpunit --filter testEveryToolKeepsItsArea`.
     */
    public function testEveryToolKeepsItsArea(): void
    {
        $file = __DIR__ . '/tool-areas.json';
        $areas = [];
        foreach (self::everyTool() as $tool) {
            $areas[$tool->name] = $tool->area;
        }
        ksort($areas);
        if (getenv('UPDATE_TOOL_AREAS') === '1') {
            file_put_contents($file, json_encode($areas, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n");
        }

        self::assertSame(json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR), $areas, 'A tool changed its area, or is new: name its area with #[Tool(area: …)], or write the file again (see above).');
    }

    public function testNamesAreTheActions(): void
    {
        self::assertSame('change_order_status', RouteTools::nameOf('OrillaCart\Ordering\Http\ChangeOrderStatusAction'));
        self::assertSame('Ordering', RouteTools::areaOf('OrillaCart\Ordering\Http\ChangeOrderStatusAction'));
        // Stock counts live in Catalog since the modules got their tiers; the owner still finds them, and switches
        // them off, under Inventory.
        self::assertSame(['Inventory', 'Inventory'], [self::catalogue()->get('update_stock')?->area, self::catalogue()->get('show_stock')?->area]);
        self::assertNotNull(self::catalogue()->get('change_order_status'));
        self::assertSame(RouteInputs::summary('OrillaCart\Ordering\Http\ChangeOrderStatusAction'), self::catalogue()->get('change_order_status')->description);
    }

    /** @return list<RouteTool> the shop's own and OrillaCart Extensions', which come through the public API */
    private static function everyTool(): array
    {
        return [...self::catalogue()->all(), ...array_values(array_filter(array_map(static fn(AddedRoute $route): ?RouteTool => $route->tool?->tool, self::$added)))];
    }

    /** What the tool's own code says of its risk. */
    private static function said(RouteTool $tool): Tool|ExtensionTool|null
    {
        $added = self::$added[$tool->name] ?? null;
        if ($added === null) {
            return RouteTools::attribute(self::action($tool), $tool->path, $tool->method);
        }
        $said = \ReflectionMethod::createFromMethodName(rtrim($added->name, '()'))->getAttributes(ExtensionTool::class);

        return ($said[0] ?? null)?->newInstance();
    }

    private static function action(RouteTool $tool): string
    {
        foreach (self::routes()->all() as $route) {
            if ($route->path === $tool->path && \in_array($tool->method, $route->methods, true)) {
                return $route->action;
            }
        }
        self::fail("No route makes {$tool->name}.");
    }

    private static function catalogue(): RouteTools
    {
        self::build();
        \assert(self::$tools instanceof RouteTools);

        return self::$tools;
    }

    private static function routes(): RouteCollection
    {
        self::build();
        \assert(self::$routes instanceof RouteCollection);

        return self::$routes;
    }

    private static function build(): void
    {
        if (self::$tools !== null) {
            return;
        }
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        $builder->register('test.add_ons')->setSynthetic(true);
        $builder->getDefinition(WordPressExtensions::class)->setArgument('$besides', new Reference('test.add_ons'));
        $builder->getDefinition(RouteCollection::class)->setPublic(true);
        // What reads the site to register (the routes scripts declare) cannot here, and says so in the log.
        $builder->register(NullLogger::class);
        $builder->setAlias(LoggerInterface::class, NullLogger::class);
        $builder->compile();
        $builder->set('test.add_ons', new \ArrayObject([OwnServices::routes(...)]));
        $tools = $builder->get(RouteTools::class);
        $routes = $builder->get(RouteCollection::class);
        \assert($tools instanceof RouteTools && $routes instanceof RouteCollection);
        self::$tools = $tools;
        self::$routes = $routes;
        $extensions = $builder->get(WordPressExtensions::class);
        \assert($extensions instanceof WordPressExtensions);
        foreach ($extensions->routes() as $added) {
            self::$added[$added->tool->tool->name ?? "{$added->definition->methods[0]} {$added->definition->path}"] = $added;
        }
    }
}
