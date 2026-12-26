<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What an extension keeps of its own (`cache.*`, `settings.set`), kept for one run alone and nowhere else: for its
 * tests, and for a console run of files nobody approved.
 */
final class KeptForARun
{
    /**
     * @param list<string> $declaredSettings
     *
     * @return list<HostFunction>
     */
    public static function functions(array $declaredSettings): array
    {
        $functions = [];
        /** @var array<string, mixed> $kept */
        $kept = [];
        // Counted as the shop counts them (a query each), and kept as the shop keeps them: as JSON, so what is
        // read back is a copy, money still money, and what JSON cannot hold is refused when it is set.
        $stored = static fn(mixed $value): mixed => json_decode((string) json_encode(HostRules::cacheValue($value)), true);
        $functions[] = new HostFunction('cache.get', static function (Context $c, mixed $key) use (&$kept): mixed {
            return Ops::unpack($kept[HostRules::cacheKey($key)] ?? null);
        }, 1, 1, '', null, HostFunction::QUERY, writes: false);
        $functions[] = new HostFunction('cache.set', static function (Context $c, mixed $key, mixed $value, mixed $seconds) use (&$kept, $stored): null {
            $packed = $stored($value);
            HostRules::cacheSeconds($seconds);
            $kept[HostRules::cacheKey($key)] = $packed;

            return null;
        }, 3, 3, '', null, HostFunction::QUERY, writes: true, takesValues: true);
        $functions[] = new HostFunction('cache.forget', static function (Context $c, mixed $key) use (&$kept): null {
            unset($kept[HostRules::cacheKey($key)]);

            return null;
        }, 1, 1, '', null, HostFunction::QUERY, writes: true);
        $functions[] = new HostFunction('cache.remember', static function (Context $c, mixed $key, mixed $seconds, mixed $make) use (&$kept, $stored): mixed {
            $name = HostRules::cacheKey($key);
            HostRules::cacheSeconds($seconds);
            if (isset($kept[$name])) {
                return Ops::unpack($kept[$name]);
            }
            $value = Ops::invoke($make, []);
            if ($value !== null) {
                $kept[$name] = $stored($value);

                return Ops::unpack($kept[$name]);
            }

            return $value;
        }, 3, 3, '', null, HostFunction::QUERY, writes: true);
        $functions[] = new HostFunction('settings.set', static function (Context $c, mixed $key, mixed $value) use ($declaredSettings): null {
            if (!\in_array(Ops::text($key), $declaredSettings, true)) {
                throw new ScriptError(\sprintf('"%s" is not a setting the extension declares: add it to its settings { … }.', Ops::text($key)));
            }
            $c->settingChanged(Ops::text($key), $value === null ? null : (\is_bool($value) ? $value : Ops::text($value)));

            return null;
        }, 2, 2, '', writes: true);

        return $functions;
    }
}
