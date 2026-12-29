<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\ScriptedRoutes;

/**
 * The request behind a page an extension draws, on the site or in the admin, as a route's handler would get it: the
 * page's query string and who looks. Only parameters of plain names reach the extension, so none of WordPress's
 * nonces (`_wpnonce`) does.
 */
final class PageRequest
{
    /**
     * @param list<string> $notItsOwn parameters that are WordPress's on this page, not the extension's
     *
     * @return array<string, mixed>
     */
    public static function of(string $path, array $notItsOwn): array
    {
        $query = [];
        foreach ($_GET as $key => $value) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, a page's query string
            if (\is_string($key) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}\z/', $key) === 1 && !\in_array($key, $notItsOwn, true) && (\is_string($value) || \is_array($value))) {
                $query[$key] = \is_array($value) ? array_map(static fn(mixed $v): string => \is_string($v) ? sanitize_text_field(wp_unslash($v)) : '', $value) : sanitize_text_field(wp_unslash($value));
            }
        }
        $userId = get_current_user_id();

        return ['method' => 'GET', 'path' => $path, 'params' => [], 'query' => $query, 'body' => null, 'raw' => '', 'headers' => [], 'user' => ScriptedRoutes::user($userId > 0 ? $userId : null, current_user_can(...))];
    }
}
