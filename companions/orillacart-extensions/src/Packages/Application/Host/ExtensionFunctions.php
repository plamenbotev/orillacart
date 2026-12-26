<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * What an extension keeps in its settings and says about its runs: `settings.set` (a setting the script keeps, as a renewed token), and `log.*` (lines in the run's record; a
 * warning or an error in the shop's log too, where the shop manager sees problems).
 */
final readonly class ExtensionFunctions implements HostNamespace
{
    /** The most bytes of a logged value's JSON written for its line, which shows 500 characters of it. */
    private const int LOGGED_DATA = 4096;

    public function __construct(
        private LoggerInterface $logger,
        /** The package service, built when first asked for: config/services.php hands the closure over. */
        private \Closure $packages,
    ) {}

    public function functions(): array
    {
        return [
            new HostFunction('settings.set', function (Context $c, mixed $key, mixed $value): null {
                $name = Ops::text($key);
                $saved = $value === null ? null : (\is_bool($value) ? $value : Ops::text($value));
                $packages = ($this->packages)();
                \assert($packages instanceof PackageService);
                try {
                    $packages->setSetting($c->grant->extension, $name, $saved);
                } catch (PackageRuleViolation $e) {
                    throw new ScriptError($e->getMessage());
                }
                $c->settingChanged($name, $saved);
                // A renewed token is hidden from the rest of the run as the one it replaced was: in its log lines,
                // its errors and its recording.
                if (\is_string($saved) && $c->grant->namesASecret($name)) {
                    $c->grant->secrets->learn($saved);
                }

                return null;
            }, 2, 2, 'settings.set(key, value): saves one of the extension\'s declared settings, as a manager would (a renewed token, a date it last synchronised); null clears it; settings.get gives the new value at once', null, HostFunction::QUERY, writes: true),
            ...array_map(fn(string $level): HostFunction => new HostFunction('log.' . $level, function (Context $c, mixed $message, mixed $data = null) use ($level): null {
                // The extension's secrets never reach the run's record or the shop's log, whole or cut (PLAN 1006).
                // The data is written only where it is short enough to show: the line keeps 500 characters (PLAN 1161).
                $shown = $data === null ? '' : ' ' . (Ops::jsonOver($data, self::LOGGED_DATA) ? \sprintf('(%s too long to show)', Ops::kind($data)) : Ops::json($data));
                $text = Ops::text($message) . $shown;
                // Only the lines the run's record keeps reach the shop's log: a loop that logs cannot fill it. The
                // first one past them is said once, so the shop knows there was more.
                $kept = $c->logged($level, $text);
                if ($kept && $level !== 'info') {
                    $this->logger->log($level === 'warn' ? LogLevel::WARNING : LogLevel::ERROR, 'Extension {extension}: {message}', ['extension' => $c->grant->extension, 'message' => Context::shortened($c->grant->hidden($text))]);
                } elseif (!$kept && $level !== 'info' && $c->problemsNotKept() === 1) {
                    $this->logger->warning('Extension {extension} logged more warnings and errors in one run than the {kept} a run keeps: the rest are not written.', ['extension' => $c->grant->extension, 'kept' => Context::MOST_LOG_LINES]);
                }

                return null;
            }, 1, 2, \sprintf('log.%s(message, data?): a line in the run\'s record, with the data as JSON (500 characters at most, a value too long to show named instead; a run keeps 20 lines of log.info and 20 of log.warn and log.error)%s', $level, $level === 'info' ? '' : '; also in the shop\'s log, where the shop manager sees problems'), null, writes: false, takesValues: true), ['info', 'warn', 'error']),
        ];
    }
}
