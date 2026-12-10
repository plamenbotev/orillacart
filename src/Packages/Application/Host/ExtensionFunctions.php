<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Host;

use OrillaCart\Packages\Application\Dto\SavePackageSettings;
use OrillaCart\Packages\Application\ExtensionCache;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Domain\PackageRuleViolation;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * What an extension keeps of its own between runs and says about them: `cache.*` (values for a while),
 * `settings.set` (a setting the script keeps, as a renewed token), and `log.*` (lines in the run's record; a
 * warning or an error in the shop's log too, where the shop manager sees problems).
 */
final readonly class ExtensionFunctions implements HostNamespace
{
    /** The longest a value is kept: thirty days. */
    public const int LONGEST = 2592000;
    /** The most a kept value holds, as JSON. */
    public const int MOST_BYTES = 65536;

    public function __construct(
        private ExtensionCache $cache,
        private LoggerInterface $logger,
        #[AutowireServiceClosure(PackageService::class)]
        private \Closure $packages,
    ) {}

    public function functions(): array
    {
        return [
            new HostFunction('cache.get', fn(Context $c, mixed $key): mixed => $c->measured(Ops::unpack($this->cache->get($c->grant->extension, self::key($key)))), 1, 1, 'cache.get(key): the value kept under the key, or null when nothing is or it expired', null, HostFunction::QUERY, writes: false),
            new HostFunction('cache.set', function (Context $c, mixed $key, mixed $value, mixed $seconds): null {
                $this->cache->put($c->grant->extension, self::key($key), self::packed($value), self::seconds($seconds));

                return null;
            }, 3, 3, 'cache.set(key, value, seconds): keeps the value (64 KB at most as JSON; money stays money) for up to so many seconds (30 days at most); a value kept is the extension\'s own, every run reads it', null, HostFunction::QUERY, writes: true),
            new HostFunction('cache.forget', function (Context $c, mixed $key): null {
                $this->cache->forget($c->grant->extension, self::key($key));

                return null;
            }, 1, 1, 'cache.forget(key): drops the value kept under the key', null, HostFunction::QUERY, writes: true),
            new HostFunction('cache.remember', function (Context $c, mixed $key, mixed $seconds, mixed $make): mixed {
                $name = self::key($key);
                $kept = $this->cache->get($c->grant->extension, $name);
                if ($kept !== null) {
                    return $c->measured(Ops::unpack($kept));
                }
                $value = Ops::invoke($make, []);
                if ($value !== null) {
                    $this->cache->put($c->grant->extension, $name, self::packed($value), self::seconds($seconds));
                }

                return $value;
            }, 3, 3, 'cache.remember(key, seconds, fn() { … }): the value kept under the key; when there is none, what the function gives, kept for so many seconds (null is not kept)', null, HostFunction::QUERY, writes: true),
            new HostFunction('settings.set', function (Context $c, mixed $key, mixed $value): null {
                $name = Ops::text($key);
                $saved = $value === null ? false : (\is_bool($value) ? $value : Ops::text($value));
                $packages = ($this->packages)();
                \assert($packages instanceof PackageService);
                try {
                    $packages->saveSettings($c->grant->extension, new SavePackageSettings([$name => $saved]));
                } catch (PackageRuleViolation $e) {
                    throw new ScriptError($e->getMessage());
                }
                $c->settingChanged($name, $value === null ? null : $saved);

                return null;
            }, 2, 2, 'settings.set(key, value): saves one of the extension\'s declared settings, as a manager would (a renewed token, a date it last synchronised); null clears it; settings.get gives the new value at once', null, HostFunction::QUERY, writes: true),
            ...array_map(fn(string $level): HostFunction => new HostFunction('log.' . $level, function (Context $c, mixed $message, mixed $data = null) use ($level): null {
                $text = mb_strimwidth(Ops::text($message) . ($data === null ? '' : ' ' . Ops::json($data)), 0, 500, '…');
                $c->logged($level, $text);
                if ($level !== 'info') {
                    $this->logger->log($level === 'warn' ? LogLevel::WARNING : LogLevel::ERROR, 'Extension {extension}: {message}', ['extension' => $c->grant->extension, 'message' => $text]);
                }

                return null;
            }, 1, 2, \sprintf('log.%s(message, data?): a line in the run\'s record, with the data as JSON (500 characters at most, 20 lines a run)%s', $level, $level === 'info' ? '' : '; also in the shop\'s log, where the shop manager sees problems'), null, writes: false, takesValues: true), ['info', 'warn', 'error']),
        ];
    }

    private static function key(mixed $key): string
    {
        $text = Ops::text($key);
        if ($text === '' || mb_strlen($text) > 200) {
            throw new ScriptError('A key is 1 to 200 characters');
        }

        return $text;
    }

    private static function packed(mixed $value): mixed
    {
        if ($value === null) {
            throw new ScriptError('null is not kept: cache.forget(key) drops a value');
        }
        $packed = Ops::pack($value);
        $bytes = \strlen((string) json_encode($packed));
        if ($bytes > self::MOST_BYTES) {
            throw new ScriptError(\sprintf('A kept value is at most %d bytes as JSON, not %d', self::MOST_BYTES, $bytes));
        }

        return $packed;
    }

    private static function seconds(mixed $seconds): int
    {
        $number = (int) Ops::text($seconds);
        if ($number < 1 || $number > self::LONGEST) {
            throw new ScriptError(\sprintf('A value is kept for 1 to %d seconds (30 days)', self::LONGEST));
        }

        return $number;
    }
}
