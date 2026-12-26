<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCartExtensions\Packages\Application\ExtensionCache;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** What an extension keeps for a while (`cache.*`), over what keeps it: the extension's own, or a reading run's (ReadersCache). */
final readonly class CacheFunctions implements HostNamespace
{
    public function __construct(private ExtensionCache $cache) {}

    public function functions(): array
    {
        return [
            new HostFunction('cache.get', fn(Context $c, mixed $key): mixed => $c->measured(Ops::unpack($this->cache->get($c->grant->extension, HostRules::cacheKey($key)))), 1, 1, 'cache.get(key): the value kept under the key, or null when nothing is or it expired', null, HostFunction::QUERY, writes: false),
            new HostFunction('cache.set', function (Context $c, mixed $key, mixed $value, mixed $seconds): null {
                $this->cache->put($c->grant->extension, HostRules::cacheKey($key), HostRules::cacheValue($value), HostRules::cacheSeconds($seconds));

                return null;
            }, 3, 3, 'cache.set(key, value, seconds): keeps the value (64 KB at most as JSON; money stays money) for up to so many seconds (30 days at most); a value kept is the extension\'s own, every run reads it; what a run that only reads keeps, only such runs read; an extension keeps at most 1000 values and 8 MB at a time, and past that a new one takes the place of those that end soonest', null, HostFunction::QUERY, writes: true, takesValues: true),
            new HostFunction('cache.forget', function (Context $c, mixed $key): null {
                $this->cache->forget($c->grant->extension, HostRules::cacheKey($key));

                return null;
            }, 1, 1, 'cache.forget(key): drops the value kept under the key', null, HostFunction::QUERY, writes: true),
            new HostFunction('cache.remember', function (Context $c, mixed $key, mixed $seconds, mixed $make): mixed {
                $name = HostRules::cacheKey($key);
                // Checked before anything is read or made: seconds that are none are an error on every run,
                // not only on the one that finds nothing kept.
                $for = HostRules::cacheSeconds($seconds);
                $kept = $this->cache->get($c->grant->extension, $name);
                if ($kept !== null) {
                    return $c->measured(Ops::unpack($kept));
                }
                $value = Ops::invoke($make, []);
                if ($value !== null) {
                    $packed = HostRules::cacheValue($value);
                    $this->cache->put($c->grant->extension, $name, $packed, $for);

                    // What every later run reads: the value as it was kept.
                    return Ops::unpack($packed);
                }

                return $value;
            }, 3, 3, 'cache.remember(key, seconds, fn() { … }): the value kept under the key; when there is none, what the function gives, kept for so many seconds (null is not kept)', null, HostFunction::QUERY, writes: true),
        ];
    }
}
