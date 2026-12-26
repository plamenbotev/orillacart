<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Application\Erasures;
use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\AskBeforeAccountsGo;
use OrillaCart\Platform\WordPress\Extensions\SwitchedOffHolders;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\PrivacyTools;
use OrillaCart\Tests\Fixtures\Extension\HoldingAddOn;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;

/** An add-on's part in WordPress's privacy tools, through the shop's own wiring (design 84, PLAN 1303). */
final class AddOnPersonalDataTest extends TestCase
{
    /** @var array<mixed> */
    private array $hooks = [];
    private HoldingAddOn $addOn;
    private PrivacyTools $tools;

    protected function setUp(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $this->addOn = new HoldingAddOn();
        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, fn(Registry $registry) => $this->addOn->register($registry));
        $this->tools = self::tools();
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $wp_filter = $this->hooks;
        delete_option(SwitchedOffHolders::OPTION);
    }

    public function testTheAddOnIsAskedForAnExportAndToldOfAnErasure(): void
    {
        $exported = $this->answerer($this->tools->exporters([]))('nobody-1303@example.com', 1);
        self::assertIsArray($exported);
        self::assertIsArray($exported['data'] ?? null);
        self::assertContains('Appointments', array_column($exported['data'], 'group_label'));

        $erased = $this->answerer($this->tools->erasers([]))('nobody-1303@example.com', 1);
        self::assertIsArray($erased);
        self::assertTrue($erased['done'] ?? null);
        self::assertSame(['export nobody-1303@example.com guest ', 'person nobody-1303@example.com guest'], $this->addOn->asked);
    }

    public function testAFailureLeavesTheRequestOpenAndNamesTheAddOn(): void
    {
        $this->expectErrorLog();
        $this->addOn->fails = true;
        foreach ([$this->tools->exporters([]), $this->tools->erasers([])] as $tools) {
            $answer = $this->answerer($tools)('nobody-1303@example.com', 1);

            self::assertInstanceOf(\WP_Error::class, $answer, 'WordPress does not mark the request done');
            self::assertStringContainsString('acme_bookings', $answer->get_error_message());
        }
    }

    /** Off, or left out by a mistake: only it could forget what it keeps, so nobody is erased until it runs or is gone. */
    public function testAPluginThatKeepsSomethingAndIsNotRunningHoldsAnErasureUp(): void
    {
        delete_option(SwitchedOffHolders::OPTION);
        $folder = explode('/', plugin_basename((string) new \ReflectionClass(HoldingAddOn::class)->getFileName()))[0];
        $holders = self::inANewRequest();
        $holders->remember();
        self::assertSame([$folder], get_option(SwitchedOffHolders::OPTION));
        self::assertSame([], $holders->names());

        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, static fn(Registry $registry) => $registry->shippingMethod(new TestShipMethod()));
        self::assertCount(1, self::inANewRequest()->names(), 'on, and left out for saying nothing');

        remove_all_actions(WordPressExtensions::ACTION);
        add_filter('option_active_plugins', '__return_empty_array');
        $off = self::inANewRequest();
        $off->remember();
        self::assertCount(1, $off->names(), 'switched off');
        $answer = $this->answerer(self::tools()->erasers([]))('nobody-1303@example.com', 1);
        self::assertInstanceOf(\WP_Error::class, $answer);
        self::assertStringContainsString('Switch it on', $answer->get_error_message());
        remove_filter('option_active_plugins', '__return_empty_array');

        add_action(WordPressExtensions::ACTION, static fn(Registry $registry) => $registry->keepsNoPersonalData());
        $says = self::inANewRequest();
        self::assertSame([], $says->names(), 'it runs, and keeps nothing any more');
        $says->remember();
        self::assertSame([], get_option(SwitchedOffHolders::OPTION));
    }

    /** On a network a plugin on for another site alone is not loaded here: asked from here, that site's part would be left. */
    public function testAPluginOnForTheSiteButNotLoadedHoldsAnErasureUp(): void
    {
        $folder = WP_PLUGIN_DIR . '/other-site-1438';
        $on = static fn(mixed $plugins): array => [...(\is_array($plugins) ? $plugins : []), 'other-site-1438/plugin.php'];
        mkdir($folder);
        file_put_contents($folder . '/plugin.php', "<?php\n/* Plugin Name: Other site's */\n");
        add_filter('option_active_plugins', $on);
        try {
            wp_cache_delete('plugins', 'plugins');
            update_option(SwitchedOffHolders::OPTION, ['other-site-1438']);
            self::assertSame(["Other site's"], self::inANewRequest()->names());

            require_once $folder . '/plugin.php';
            self::assertSame([], self::inANewRequest()->names(), 'loaded, and it says nothing of the kind any more');
        } finally {
            remove_filter('option_active_plugins', $on);
            unlink($folder . '/plugin.php');
            rmdir($folder);
            wp_cache_delete('plugins', 'plugins');
        }
    }

    public function testAnAccountIsDeletedOnlyOnceTheAddOnForgotItsPerson(): void
    {
        $user = wp_insert_user(['user_login' => 'leaving-1431', 'user_pass' => wp_generate_password(), 'user_email' => 'leaving-1431@example.com']);
        self::assertIsInt($user);
        $asks = new Kernel(SiteContext::now())->container()->get(AskBeforeAccountsGo::class);
        self::assertInstanceOf(AskBeforeAccountsGo::class, $asks);
        add_filter('wp_die_handler', static fn(): \Closure => static function (string $message): never {
            throw new \RuntimeException($message);
        });

        $this->expectErrorLog();
        $this->addOn->fails = true;
        try {
            $asks->forget($user);
            self::fail('The account went with something of theirs left.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('acme_bookings', $e->getMessage());
        }

        $this->addOn->fails = false;
        $asks->forget($user);
        self::assertContains('person leaving-1431@example.com ' . $user, $this->addOn->asked);
        remove_all_filters('wp_die_handler');
        remove_all_actions('delete_user');
        require_once ABSPATH . 'wp-admin/includes/user.php';
        self::assertTrue(wp_delete_user($user));
    }

    /** The plugins remembered, as a request with what is hooked now reads them. */
    private static function inANewRequest(): SwitchedOffHolders
    {
        return new SwitchedOffHolders(LoneRegistry::with(new MemoryLogger()));
    }

    private static function tools(): PrivacyTools
    {
        $container = new Kernel(SiteContext::now())->container();
        $data = $container->get(PersonalData::class);
        self::assertInstanceOf(PersonalData::class, $data);
        $erasures = $container->get(Erasures::class);
        self::assertInstanceOf(Erasures::class, $erasures);

        return new PrivacyTools($data, $erasures, SiteWiring::get(Translations::class));
    }

    /** @param array<string, mixed> $tools */
    private function answerer(array $tools): callable
    {
        $tool = $tools['orillacart'] ?? null;
        self::assertIsArray($tool);
        self::assertIsCallable($tool['callback'] ?? null);

        return $tool['callback'];
    }
}
