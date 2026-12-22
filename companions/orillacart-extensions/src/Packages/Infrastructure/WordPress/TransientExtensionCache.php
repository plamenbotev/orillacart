<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\CacheRoom;
use OrillaCart\Packages\Application\ExtensionCache;
use OrillaCart\Shared\Privacy\HeldEmail;
use OrillaCart\Shared\WordPress\Transients;
use Psr\Clock\ClockInterface;

/**
 * Extensions' kept values in WordPress transients: in the object cache where the site has one, in the options
 * table otherwise, gone after their time either way. A generation per extension, counted up when it is
 * uninstalled, leaves what it kept unread until it expires. Beside the values, a ledger per extension of its keys
 * (CacheRoom) holds all it keeps to a bound; two requests writing at once may each miss the other's key in it,
 * which the next write that prunes it forgives.
 */
final readonly class TransientExtensionCache implements ExtensionCache
{
    private const string PREFIX = 'orillacart_xc_';
    private const string GENERATIONS = 'orillacart_extension_cache_generations';
    private const string LEDGER = 'orillacart_xc_ledger_';

    public function __construct(private ClockInterface $clock) {}

    public function get(string $extension, string $key): mixed
    {
        $kept = get_transient($this->name($extension, $key));

        return \is_array($kept) && \array_key_exists('v', $kept) ? $kept['v'] : null;
    }

    public function put(string $extension, string $key, mixed $value, int $seconds): void
    {
        $name = $this->name($extension, $key);
        $seconds = max(1, $seconds);
        $now = $this->clock->now()->getTimestamp();
        $ledger = CacheRoom::taken(CacheRoom::read(get_option($this->ledger($extension), [])), substr($name, -32), \strlen(serialize($value)), $now + $seconds, $now);
        update_option($this->ledger($extension), $ledger, false);
        // The key beside the value: `cache.set("points:" ~ email, 420)` names the person in the key alone, and an
        // erasure looks through both.
        Transients::keep($name, ['v' => $value, 'k' => $key], $seconds);
    }

    public function forget(string $extension, string $key): void
    {
        $name = $this->name($extension, $key);
        delete_transient($name);
        $ledger = CacheRoom::read(get_option($this->ledger($extension), []));
        if (isset($ledger[substr($name, -32)])) {
            unset($ledger[substr($name, -32)]);
            update_option($this->ledger($extension), $ledger, false);
        }
    }

    public function forgetMentioning(string $extension, string $email): void
    {
        $ledger = CacheRoom::read(get_option($this->ledger($extension), []));
        $forgotten = false;
        foreach (array_keys($ledger) as $hash) {
            $kept = get_transient(self::PREFIX . $hash);
            // What JSON cannot write (bytes that are no text) is read as PHP writes it.
            $text = \is_array($kept) ? wp_json_encode($kept, \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE) : false;
            if (\is_array($kept) && HeldEmail::in(\is_string($text) ? $text : serialize($kept), $email)) {
                delete_transient(self::PREFIX . $hash);
                unset($ledger[$hash]);
                $forgotten = true;
            }
        }
        if ($forgotten) {
            update_option($this->ledger($extension), $ledger, false);
        }
    }

    public function forgetExtension(string $extension): void
    {
        $generations = self::generations();
        $generations[$extension] = ($generations[$extension] ?? 0) + 1;
        update_option(self::GENERATIONS, $generations, false);
        delete_option($this->ledger($extension));
    }

    private function ledger(string $extension): string
    {
        return self::LEDGER . md5($extension);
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
