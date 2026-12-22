<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress\Admin;

use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\ExtensionFrames;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\ShownViews;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Application\Views;
use Psr\Log\LoggerInterface;

/**
 * `admin_page "/loyalty" { title: "Loyalty", template: "admin.html", assets: ["admin.js"] } fn(request)` (design
 * 60): a screen of the extension's own in the Shop menu, for the shop manager. Each enabled extension's pages are
 * entries of the menu, after the shop's own groups and before System, titled as declared; the screen is the
 * extension's template, rendered with what the handler answers, in a frame of its own (design 83, ExtensionFrames):
 * the scripts it names under `assets` run there in a worker, and call the extension's manager routes through the bridge,
 * `orillacart.api()`, which the admin's side answers with the nonce the frame never sees.
 */
final class ScriptedAdminPages
{
    public const string KIND = 'admin_page';
    /** The Shop menu, and its last entry, which an extension's screens go before. */
    private const string MENU = 'orillacart';
    private const string SYSTEM = 'orillacart-status';
    /** admin.php?page=orillacart-x-<extension>-<path>. */
    public const string SLUG = self::MENU . '-x-';

    /** @var array<string, true> the screens added, by hook suffix */
    private array $screens = [];

    public function __construct(
        private readonly PackageService $packages,
        private readonly ScriptRunner $runner,
        private readonly Views $views,
        private readonly ExtensionFrames $frame,
        private readonly LoggerInterface $logger,
    ) {}

    public function register(): void
    {
        foreach ($this->pages() as [$loaded, $declaration, $path, $title]) {
            // WordPress prints a menu's title as HTML.
            $hook = add_submenu_page(self::MENU, $title, esc_html($title), ScriptedRoutes::rightOf($declaration), self::slug($loaded->slug, $path), fn() => $this->render($loaded, $declaration, $path, $title), self::beforeSystem());
            if (\is_string($hook)) {
                $this->screens[$hook] = true;
            }
        }
    }

    /** The admin's side of the screen's frame, which answers its bridge. */
    public function enqueue(string $hookSuffix): void
    {
        if (isset($this->screens[$hookSuffix])) {
            $this->frame->enqueue();
        }
    }

    /** Where in the Shop menu System is; null to go last. */
    private static function beforeSystem(): ?int
    {
        $submenu = $GLOBALS['submenu'] ?? null;
        $items = \is_array($submenu) ? ($submenu[self::MENU] ?? null) : null;
        $at = array_search(self::SYSTEM, array_column(\is_array($items) ? array_values($items) : [], 2), true);

        return \is_int($at) ? $at : null;
    }

    public static function slug(string $extension, string $path): string
    {
        return self::SLUG . $extension . ($path === '/' ? '' : '-' . trim(str_replace('/', '-', $path), '-'));
    }

    /**
     * The admin pages the enabled extensions declare, in the extensions' order.
     *
     * @return list<array{LoadedPackage, array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}, string, string}>
     */
    private function pages(): array
    {
        $pages = [];
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind(self::KIND) as $declaration) {
                $path = '/' . trim((string) $declaration['name'], '/');
                if (preg_match('#^(/[a-z0-9_-]+)*/?$#', $path) !== 1 || !\is_string($declaration['props']['template'] ?? null)) {
                    continue;
                }
                $title = \is_string($declaration['props']['title'] ?? null) && trim($declaration['props']['title']) !== '' ? trim($declaration['props']['title']) : $loaded->name;
                $pages[] = [$loaded, $declaration, $path, $title];
            }
        }

        return $pages;
    }

    /**
     * @param array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string} $declaration
     */
    private function render(LoadedPackage $loaded, array $declaration, string $path, string $title): void
    {
        printf('<div class="wrap orillacart-extension-page" data-extension="%s"><h1>%s</h1>', esc_attr($loaded->slug), esc_html($title));
        $data = [];
        if ($declaration['handler'] !== null) {
            try {
                $answer = $this->runner->run($loaded, (string) $declaration['handler'], [self::request($path)]);
            } catch (HandlerFailed $e) {
                printf('<div class="notice notice-%s inline"><p>%s</p></div></div>', $e->kind === HandlerFailed::REFUSED ? 'warning' : 'error', esc_html($e->kind === HandlerFailed::REFUSED ? $e->getMessage() : __('The extension could not show this page; the Extensions screen says why.', 'orillacart-extensions')));

                return;
            }
            $data = ShownViews::data($answer);
        }
        try {
            // Text for the frame's document, never HTML of the admin's page: the frame draws of it what its list allows.
            $template = $declaration['props']['template'];
            $html = $this->views->screen($loaded->slug, \is_string($template) ? $template : '', $data + ['page' => $path]);
            echo $this->frame->render($loaded->slug, $html, $title, $loaded->name, ShownViews::files($declaration)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the frame's document is escaped into srcdoc
        } catch (\Throwable $e) {
            $this->logger->warning('The extension "{extension}" could not render its admin page {page}: {message}', ['extension' => $loaded->slug, 'page' => $path, 'message' => $e->getMessage()]);
            printf('<div class="notice notice-error inline"><p>%s</p></div>', esc_html__('The extension could not show this page; the Extensions screen says why.', 'orillacart-extensions'));
        }
        echo '</div>';
    }

    /**
     * The request as a route's handler would get it: the screen's query string, as the manager.
     *
     * @return array<string, mixed>
     */
    private static function request(string $path): array
    {
        $query = [];
        foreach ($_GET as $key => $value) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, a screen's query string
            if (\is_string($key) && $key !== 'page' && (\is_string($value) || \is_array($value))) {
                $query[$key] = \is_array($value) ? array_map(static fn(mixed $v): string => \is_string($v) ? sanitize_text_field(wp_unslash($v)) : '', $value) : sanitize_text_field(wp_unslash($value));
            }
        }
        $userId = get_current_user_id();

        return ['method' => 'GET', 'path' => $path, 'params' => [], 'query' => $query, 'body' => null, 'raw' => '', 'headers' => [], 'user' => ScriptedRoutes::user($userId > 0 ? $userId : null, current_user_can(...))];
    }
}
