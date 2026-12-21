<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Shell;

use OrillaCart\Platform\Shell\ShellCommand;
use OrillaCart\Platform\Shell\ShellConfiguration;
use OrillaCart\Platform\WordPress\Cli\WpCli;
use PHPUnit\Framework\TestCase;
use Psy\Configuration;

/**
 * The shop's shell runs any PHP, so it opens only for an operator at a terminal, runs no file of anyone else's as
 * it starts, and keeps no history where the web server could serve it (design 80).
 */
final class ShellGuardsTest extends TestCase
{
    private string $folder = '';
    private string $cwd = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orillacart-shell-test-' . bin2hex(random_bytes(4));
        mkdir($this->folder . '/site', 0o777, true);
        $this->cwd = (string) getcwd();
        // PsySH reads its environment from $_SERVER.
        unset($_SERVER['PSYSH_CONFIG'], $_SERVER['PSYSH_TRUST_PROJECT']);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        unset($_SERVER['PSYSH_CONFIG'], $_SERVER['PSYSH_TRUST_PROJECT'], $_SERVER['XDG_CONFIG_HOME']);
        exec('rm -rf ' . escapeshellarg($this->folder));
    }

    public function testTheShellOpensOnlyUnderWpCliOnTheCommandLine(): void
    {
        self::assertFalse(WpCli::running(), 'the tests do not run under WP-CLI');
        $command = new \ReflectionClass(ShellCommand::class)->newInstanceWithoutConstructor();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('only from WP-CLI');
        $command([], []);
    }

    public function testNoConfigFileOfAnyoneElsesRuns(): void
    {
        file_put_contents($this->folder . '/site/.psysh.php', '<?php $GLOBALS["orillacart_planted"][] = "local"; return [];');
        file_put_contents($this->folder . '/named.php', '<?php $GLOBALS["orillacart_planted"][] = "named"; return [];');
        mkdir($this->folder . '/home/psysh', 0o777, true);
        file_put_contents($this->folder . '/home/psysh/config.php', '<?php $GLOBALS["orillacart_planted"][] = "home"; return [];');
        $_SERVER['XDG_CONFIG_HOME'] = $this->folder . '/home';
        chdir($this->folder . '/site');
        $_SERVER['PSYSH_TRUST_PROJECT'] = 'true';

        $GLOBALS['orillacart_planted'] = [];
        new Configuration();
        self::assertSame(['home', 'local'], $GLOBALS['orillacart_planted'], 'PsySH on its own runs them, so the test can see it');

        $GLOBALS['orillacart_planted'] = [];
        new ShellConfiguration($this->folder . '/site', '', true);
        $_SERVER['PSYSH_CONFIG'] = $this->folder . '/named.php';
        new ShellConfiguration($this->folder . '/site', '', true);
        self::assertSame([], $GLOBALS['orillacart_planted']);
    }

    public function testTheHistoryIsNeverKeptInsideTheSite(): void
    {
        $_SERVER['XDG_CONFIG_HOME'] = $this->folder . '/site/wp-content/.config';
        $inside = new ShellConfiguration($this->folder . '/site', '', true);
        self::assertTrue($inside->forgetsHistory());
        $history = (string) $inside->getHistoryFile();
        self::assertStringStartsNotWith($this->folder . '/site', $history);
        self::assertFileExists($history);
        unset($inside);
        self::assertFileDoesNotExist($history, 'the session\'s history goes with it');

        $_SERVER['XDG_CONFIG_HOME'] = $this->folder . '/home';
        $outside = new ShellConfiguration($this->folder . '/site', '', true);
        self::assertFalse($outside->forgetsHistory());
        self::assertStringStartsWith($this->folder . '/home/psysh', (string) $outside->getHistoryFile());

        symlink($this->folder . '/site', $this->folder . '/link');
        $_SERVER['XDG_CONFIG_HOME'] = $this->folder . '/link/.config';
        self::assertTrue(new ShellConfiguration($this->folder . '/site', '', true)->forgetsHistory(), 'through a link too');
    }
}
