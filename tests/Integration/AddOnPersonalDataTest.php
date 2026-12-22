<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\PrivacyTools;
use OrillaCart\Tests\Fixtures\Extension\HoldingAddOn;
use PHPUnit\Framework\TestCase;

/** An add-on's part in WordPress's privacy tools, through the shop's own wiring (design 84, PLAN 1303). */
final class AddOnPersonalDataTest extends TestCase
{
    /** @var array<mixed> */
    private array $hooks = [];
    private string|false $log = false;
    private HoldingAddOn $addOn;
    private PrivacyTools $tools;

    protected function setUp(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $this->log = ini_set('error_log', '/dev/null');
        $this->addOn = new HoldingAddOn();
        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, fn(Registry $registry) => $this->addOn->register($registry));
        $data = new Kernel(SiteContext::now())->container()->get(PersonalData::class);
        self::assertInstanceOf(PersonalData::class, $data);
        $this->tools = new PrivacyTools($data, SiteWiring::get(Translations::class));
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $wp_filter = $this->hooks;
        ini_set('error_log', (string) $this->log);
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
        $this->addOn->fails = true;
        foreach ([$this->tools->exporters([]), $this->tools->erasers([])] as $tools) {
            $answer = $this->answerer($tools)('nobody-1303@example.com', 1);

            self::assertInstanceOf(\WP_Error::class, $answer, 'WordPress does not mark the request done');
            self::assertStringContainsString('acme_bookings', $answer->get_error_message());
        }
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
