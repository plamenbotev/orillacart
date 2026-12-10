<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\ExtensionCache;

/**
 * Extensions' kept values in WordPress transients: in the object cache where the site has one, in the options
 * table otherwise, gone after their time either way. A generation per extension, counted up when it is
 * uninstalled, leaves what it kept unread until it expires.
 */
final readonly class TransientExtensionCache implements ExtensionCache
{
    private const string PREFIX = 'orillacart_xc_';
    private const string GENERATIONS = 'orillacart_extension_cache_generations';

    public function get(string $extension, string $key): mixed
    {
        $kept = get_transient($this->name($extension, $key));

        return \is_array($kept) && \array_key_exists('v', $kept) ? $kept['v'] : null;
    }

    public function put(string $extension, string $key, mixed $value, int $seconds): void
    {
        set_transient($this->name($extension, $key), ['v' => $value], max(1, $seconds));
    }

    public function forget(string $extension, string $key): void
    {
        delete_transient($this->name($extension, $key));
    }

    public function forgetExtension(string $extension): void
    {
        $generations = self::generations();
        $generations[$extension] = ($generations[$extension] ?? 0) + 1;
        update_option(self::GENERATIONS, $generations, false);
    }

    private function name(string $extension, string $key): string
    {
        return self::PREFIX . md5($extension . "\0" . (self::generations()[$extension] ?? 0) . "\0" . $key);
    }

    /** @return array<string, int> */
    private static function generations(): array
    {
        $generations = get_option(self::GENERATIONS, []);
        $valid = [];
        foreach (\is_array($generations) ? $generations : [] as $extension => $generation) {
            if (\is_string($extension) && \is_int($generation)) {
                $valid[$extension] = $generation;
            }
        }

        return $valid;
    }
}
