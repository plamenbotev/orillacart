<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Examples;

use Acme\Bookings\Routes;
use Acme\Bookings\Services;
use OrillaCart\Extension\Parts;
use PHPUnit\Framework\TestCase;

/** The starter plugin (PLAN 1304) is built as another company's would be: from outside, on the public API alone. */
final class StarterPluginTest extends TestCase
{
    private const string PLUGIN = __DIR__ . '/../../../examples/orillacart-bookings';

    public function testItNamesNothingOfTheShopButItsPublicApi(): void
    {
        $files = [self::PLUGIN . '/orillacart-bookings.php', self::PLUGIN . '/config/services.php', ...array_map(strval(...), iterator_to_array(new \FilesystemIterator(self::PLUGIN . '/src'), false))];
        self::assertGreaterThan(8, \count($files));
        foreach ($files as $file) {
            preg_match_all('/\bOrillaCart\\\\\w+/', (string) file_get_contents($file), $named);
            self::assertSame([], array_values(array_diff($named[0], ['OrillaCart\\Extension'])), $file);
        }
    }

    public function testItsContainerIsWrittenForAReleaseWithTheShopsPartsInIt(): void
    {
        $folder = sys_get_temp_dir() . '/orillacart-starter-' . bin2hex(random_bytes(6));
        exec(implode(' ', array_map(escapeshellarg(...), [\PHP_BINARY, self::PLUGIN . '/bin/compile', \dirname(__DIR__, 3), $folder])) . ' 2>&1', $said, $code);
        self::assertSame(0, $code, implode("\n", $said));
        $written = (string) file_get_contents($folder . '/CompiledServices.php');
        unlink($folder . '/CompiledServices.php');
        rmdir($folder);

        self::assertStringContainsString('getRoutesService', $written);
        self::assertTrue(Services::build()->has(Routes::class));
        self::assertStringContainsString('->' . (Parts::all()[\OrillaCart\Extension\Order\Orders::class] ?? '?') . '()', $written, 'asked of the registry when something needs it');
    }
}
