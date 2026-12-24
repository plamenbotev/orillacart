<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Upgrades\ReplacedFiles;
use PHPUnit\Framework\TestCase;

/** The old version of a plugin leaves WordPress' hooks before its files are replaced; other plugins' stay. */
final class ReplacedFilesTest extends TestCase
{
    /** @var array<array-key, mixed> */
    private array $hooks;

    protected function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        $this->hooks = self::hooks();
        $GLOBALS['wp_filter'] = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $this->hooks);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_filter'] = $this->hooks;
        parent::tearDown();
    }

    public function testTheShopLeavesEveryHookAndOthersStay(): void
    {
        $file = self::shopFile();
        self::assertNotSame([], self::of(\dirname($file) . '/src/'), 'the shop runs here');
        $others = \count(self::of(ABSPATH . 'wp-includes/'));

        self::choose('/tmp/upgrade/new/' . basename(\dirname($file)) . '/', new \Plugin_Upgrader());

        self::assertSame([], self::of(\dirname($file) . '/src/'));
        self::assertCount($others, self::of(ABSPATH . 'wp-includes/'));
        self::assertSame('as given', apply_filters('the_title', 'as given', 0));
    }

    public function testAnotherPluginAThemeOrFilesThatWereRefusedChangeNothing(): void
    {
        $file = self::shopFile();
        $before = \count(self::of(\dirname($file) . '/src/'));

        self::choose('/tmp/upgrade/new/another-plugin/', new \Plugin_Upgrader());
        self::choose('/tmp/upgrade/new/' . basename(\dirname($file)) . '/', new \Theme_Upgrader());
        self::choose(new \WP_Error('refused'), new \Plugin_Upgrader());

        self::assertCount($before, self::of(\dirname($file) . '/src/'));
    }

    private static function choose(mixed $source, \WP_Upgrader $upgrader): void
    {
        self::assertSame($source, apply_filters('upgrader_source_selection', $source, '/tmp/upgrade/new/', $upgrader, []));
    }

    private static function shopFile(): string
    {
        return \dirname((string) new \ReflectionClass(ReplacedFiles::class)->getFileName(), 5) . '/orillacart.php';
    }

    /** @return list<string> the hooks with a function of the folder's */
    private static function of(string $folder): array
    {
        $of = [];
        foreach (self::hooks() as $name => $hook) {
            foreach ($hook instanceof \WP_Hook ? $hook->callbacks : [] as $callbacks) {
                foreach (\is_array($callbacks) ? $callbacks : [] as $callback) {
                    $function = \is_array($callback) ? $callback['function'] ?? null : null;
                    if (!\is_callable($function)) {
                        continue;
                    }
                    $code = \is_object($function) && !$function instanceof \Closure ? new \ReflectionClass($function) : new \ReflectionFunction($function(...));
                    if (str_starts_with((string) $code->getFileName(), $folder)) {
                        $of[] = (string) $name;
                    }
                }
            }
        }

        return $of;
    }

    /** @return array<array-key, mixed> */
    private static function hooks(): array
    {
        $hooks = $GLOBALS['wp_filter'] ?? null;
        self::assertIsArray($hooks);

        return $hooks;
    }
}
