<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress\Blocks;

use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Extension\Markup\PageText;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\ShownViews;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use Psr\Log\LoggerInterface;

/**
 * The Extension page block: a `page "/support" { template } fn(request)` declaration of an enabled extension
 * rendered on the page the editor put the block on, with the page's query string as the request.
 */
final readonly class ExtensionPageBlock
{
    public function __construct(
        private PackageService $packages,
        private ScriptRunner $runner,
        private ShownViews $views,
        private LoggerInterface $logger,
        private Limits $limits,
    ) {}

    /** @param array<mixed> $attributes */
    public function render(array $attributes): string
    {
        $slug = \is_string($attributes['extension'] ?? null) ? $attributes['extension'] : '';
        $path = '/' . trim(\is_string($attributes['path'] ?? null) ? $attributes['path'] : '', '/');
        foreach ($this->packages->loaded() as $loaded) {
            if ($loaded->slug !== $slug) {
                continue;
            }
            foreach ($loaded->manifest->ofKind('page') as $declaration) {
                if ('/' . trim((string) $declaration['name'], '/') !== $path) {
                    continue;
                }
                if (!\is_string($declaration['props']['template'] ?? null)) {
                    return '';
                }
                $data = [];
                if ($declaration['handler'] !== null) {
                    try {
                        // A page is read; one whose handler spends (mail, a call out, a write) is counted by who
                        // opens it, as a public route's GET is, so no one visitor spends the extension's hour.
                        $spending = function () use ($slug): void {
                            $wait = $this->limits->hit(ScriptedRoutes::GUARD_PUBLIC, 'ext:' . $slug . '|' . $this->limits->visitor());
                            if ($wait !== null) {
                                throw new LimitReached('That was a lot at once. Wait a little, then try again.', ['retry_after' => $wait, 'too_many' => true]);
                            }
                        };
                        $data = $this->runner->run($loaded, (string) $declaration['handler'], [self::request($path)], ShownViews::data(...), new RunTerms($spending));
                    } catch (HandlerFailed $e) {
                        return $e->kind === HandlerFailed::REFUSED ? '<p>' . PageText::closed(esc_html($e->getMessage())) . '</p>' : '';
                    }
                }
                try {
                    return $this->views->show($loaded, $declaration, $data + ['page' => $path]);
                } catch (\Throwable $e) {
                    $this->logger->warning('The extension "{extension}" could not render its page {page}: {message}', ['extension' => $slug, 'page' => $path, 'message' => $e->getMessage()]);

                    return '';
                }
            }
        }

        return '';
    }

    /** @return array<string, mixed> */
    private static function request(string $path): array
    {
        $query = [];
        foreach ($_GET as $key => $value) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, a page's query string
            // The page's own parameters, by plain names: not WordPress's (a preview's nonce, `_wpnonce`).
            if (\is_string($key) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}\z/', $key) === 1 && !\in_array($key, ['preview', 'preview_id', 'preview_nonce'], true) && (\is_string($value) || \is_array($value))) {
                $query[$key] = \is_array($value) ? array_map(static fn(mixed $v): string => \is_string($v) ? sanitize_text_field(wp_unslash($v)) : '', $value) : sanitize_text_field(wp_unslash($value));
            }
        }
        $userId = get_current_user_id();

        return ['method' => 'GET', 'path' => $path, 'params' => [], 'query' => $query, 'body' => null, 'raw' => '', 'headers' => [], 'user' => ScriptedRoutes::user($userId > 0 ? $userId : null, current_user_can(...))];
    }
}
