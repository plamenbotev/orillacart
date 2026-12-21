<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Shell;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\ScriptRunner;
use OrillaCart\Packages\Domain\PackageNotFound;
use OrillaCart\Platform\Scripting\CompiledScriptStore;
use OrillaCart\Platform\WordPress\Cli\ShopManagerForCommand;
use OrillaCart\Platform\WordPress\Cli\WpCli;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\Dto\RunSetup;
use OrillaCart\Scripting\Application\ExtensionDeclarations;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Scripting\Application\ScriptSession;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\WordPress\CliCommand;
use Psy\Shell;
use Symfony\Component\DependencyInjection\Container as SymfonyContainer;

/**
 * An interactive shell inside the shop (design 80), as Laravel's Tinker is: PHP with WordPress and the plugin
 * loaded, `$shop` for the REST API and transactions, and `ocs <line>` for OrillaScript. Reached only through
 * WP-CLI, by someone who can already run PHP on the server.
 */
final readonly class ShellCommand implements CliCommand
{
    public function __construct(
        private Scripts $scripts,
        private CompiledScriptStore $store,
        private PackageService $packages,
        private Transactions $transactions,
        private ShopManagerForCommand $manager,
        private EntityManagerInterface $entities,
    ) {}

    public static function name(): string
    {
        return 'orillacart shell';
    }

    /**
     * Opens a prompt inside the shop: PHP, with WordPress and OrillaCart loaded, and OrillaScript a line at a time.
     *
     * At the prompt:
     *
     *     get_option('blogname')                      WordPress, as PHP
     *     $shop->rest('GET', '/orders')               the shop's REST API, as the shell's user
     *     $shop->run(fn() => …)                       work in one of the shop's transactions
     *     $em->getRepository(Order::class)->findBy([], ['id' => 'DESC'], 10)      Doctrine
     *     $wpdb->get_results('SELECT …')              WordPress' database
     *     $app->get('OrderRepository')                any service of the plugin, by its name or id (Tab completes it)
     *     ocs let total = money("9.90") * 3           a line of OrillaScript; its variables are kept
     *     ocs total|amount
     *     help, doc, show, ls                         PsySH's own
     *
     * What PHP does at this prompt goes through none of the shop's safeguards (rate limits, the change log, the
     * checks of the admin screens) unless it goes through `$shop->rest()`. OrillaScript runs sandboxed, within an
     * extension console run's budget.
     *
     * ## OPTIONS
     *
     * [--extension=<id>]
     * : Run OrillaScript lines with this extension's functions and the permissions it was granted (its saved
     * files, with none, when it is not enabled). Without it, lines have every permission but calling out: whoever
     * runs the shell can run any PHP already.
     *
     * [--read-only]
     * : OrillaScript lines only read: what would change the shop, send mail or call out is refused. PHP is not
     * held to this.
     *
     * [--basic]
     * : PsySH's plain line editor, without the coloured input and the completion menu.
     *
     * ## EXAMPLES
     *
     *     wp orillacart shell
     *     wp --user=admin orillacart shell --extension=loyalty --read-only
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function __invoke(array $args, array $options): void
    {
        // A prompt that runs any PHP: only for an operator at a terminal, whatever code reached this.
        if (!WpCli::running()) {
            throw new \LogicException('The shop\'s shell runs only from WP-CLI on the command line.');
        }
        // PsySH's parser and completion take more than the 128 MB a site often allows: as much as WordPress gives
        // its own heavy work.
        wp_raise_memory_limit('cli');
        if (!$this->manager->become()) {
            \WP_CLI::error('Nobody who manages the shop was found to act as: name one with --user=<login>.');
        }
        $extension = \is_string($options['extension'] ?? null) ? $options['extension'] : null;
        try {
            [$files, $grant] = $extension === null ? [self::declaration(), new Grant('shell', self::everyPermission())] : $this->packages->consoleRun($extension);
        } catch (PackageNotFound) {
            \WP_CLI::error(\sprintf('There is no extension "%s".', $extension));
        }
        $scripts = $this->scripts->withStore($this->store->inMemory());
        $readOnly = isset($options['read-only']);
        $setup = RunSetup::granted($grant)->calling($readOnly ? ScriptRunner::readingOnly($scripts->catalog()) : null);
        $session = new ScriptSession($scripts, $setup, $extension ?? 'shell', $files);

        $config = new ShellConfiguration(ABSPATH, self::welcome($extension, $readOnly), isset($options['basic']));
        if ($config->forgetsHistory()) {
            \WP_CLI::warning('PsySH\'s folder is inside the site\'s, where the web server could serve it: what you type is not kept after this session.');
        }
        $shell = new Shell($config);
        $shell->addCommands([new ScriptLineCommand($session)]);
        global $wpdb;
        // The container the plugin booted on: for this command, every service reachable (Kernel::shellContainer()).
        $container = Plugin::booted()?->container();
        $services = $container instanceof SymfonyContainer ? new ShellServices($container) : null;
        $shell->setScopeVariables(['shop' => new ShopShell($this->transactions, $session), 'app' => $services, 'em' => $this->entities, 'wpdb' => $wpdb]);
        if ($services !== null) {
            $shell->addCompletionSources([new ServiceNames($services)]);
        }
        $shell->run();
    }

    /**
     * Every permission an extension may ask for, but the hosts it may call, which name no host here.
     *
     * @return list<string>
     */
    private static function everyPermission(): array
    {
        $permissions = [];
        foreach (ExtensionDeclarations::permissions() as $area => $levels) {
            foreach ($levels ?? [] as $level) {
                $permissions[] = $area . ':' . $level;
            }
        }

        return $permissions;
    }

    /** The shell's own extension declaration, needing every permission: a script names what it needs. */
    private static function declaration(): string
    {
        $needs = [];
        foreach (ExtensionDeclarations::permissions() as $area => $levels) {
            if ($levels !== null && $levels !== []) {
                $needs[] = $area . ': [' . implode(', ', $levels) . ']';
            }
        }

        return 'extension "shell" { name: "Shell", needs: { ' . implode(', ', $needs) . " } }\n";
    }

    private static function welcome(?string $extension, bool $readOnly): string
    {
        $user = wp_get_current_user();

        return \sprintf(
            "<info>OrillaCart shell</info> as %s%s%s. <comment>\$shop</comment> for the REST API and transactions, <comment>\$app</comment> for any service, <comment>\$em</comment> for Doctrine, <comment>ocs <line></comment> for OrillaScript, <comment>help</comment> for more.\nPHP here skips the shop's safeguards: what it changes is not rate-limited, checked or written in the change log.",
            $user->user_login,
            $extension === null ? '' : ', OrillaScript with the extension "' . $extension . '"',
            $readOnly ? ', OrillaScript only reading' : '',
        );
    }
}
