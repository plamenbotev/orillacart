<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Host;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Packages\Application\Dto\LoadedPackage;
use OrillaCart\Packages\Application\ExtensionJobHandler;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Application\Host\TimeFunctions;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * `jobs.push(name, payload?, options?)` runs one of the extension's `job "name" fn(payload)` handlers in the
 * background and gives the job's id; `jobs.cancel(id)` takes a pending one back.
 *
 * Bounded three ways, as a job that pushes itself would otherwise grow the queue without end: JOBS_PER_RUN
 * pushes in a run (the run's budget), the extension's hourly allowance (`extension_jobs`, all its runs together),
 * and a payload of at most PAYLOAD_BYTES as JSON. A `key` makes the job one of a kind: pushed again while it
 * waits, it is the same job with the newer payload, due at the sooner of the two moments. Money in the payload
 * reaches the job as money, in its currency.
 */
final readonly class JobFunctions implements HostNamespace
{
    public const int PAYLOAD_BYTES = 65536;

    public function __construct(private Jobs $jobs, private PackageService $packages, private HourlyQuota $quota, private ClockInterface $clock) {}

    public function functions(): array
    {
        return [
            new HostFunction('jobs.push', function (Context $c, mixed $name, mixed $payload = null, mixed $options = null): string {
                $name = Ops::text($name);
                $method = $this->method($c->grant->extension, $name) ?? throw new ScriptError(\sprintf('The extension declares no job "%s": add `job "%s" fn(payload) { … }`.', $name, $name));
                [$at, $key] = $this->options($options);
                $packed = Ops::pack($payload);
                $bytes = \strlen(Ops::json($payload));
                if ($bytes > self::PAYLOAD_BYTES) {
                    throw new ScriptError(\sprintf('A job\'s payload is at most %d bytes as JSON, not %d: keep ids in it and look the rest up in the job', self::PAYLOAD_BYTES, $bytes));
                }
                $this->quota->take($c, HourlyQuota::JOBS, 'jobs');
                $id = $key ?? bin2hex(random_bytes(12));
                $this->jobs->push(ExtensionJobHandler::TYPE, ['extension' => $c->grant->extension, 'method' => $method, 'arguments' => [$packed], 'what' => 'job ' . $name], self::uniqueKey($c->grant->extension, $name, $id), $at);

                return $name . ':' . $id;
            }, 1, 3, 'jobs.push(name, payload?, { at?, key? }): runs the extension\'s job of that name later, in the background, with the payload (at most 64 KB as JSON; money stays money); not before `at` (a moment, in the shop\'s timezone unless it names one; a text alone is `at`); one job per `key` while it waits, pushed again it takes the newer payload. Gives the job\'s id, for jobs.cancel', writes: true, counts: HostFunction::JOB),
            new HostFunction('jobs.cancel', function (Context $c, mixed $id): bool {
                $id = Ops::text($id);
                $at = strpos($id, ':');
                if ($at === false) {
                    throw new ScriptError(\sprintf('"%s" is not a job id jobs.push gave', $id));
                }

                return $this->jobs->cancel(ExtensionJobHandler::TYPE, self::uniqueKey($c->grant->extension, substr($id, 0, $at), substr($id, $at + 1)));
            }, 1, 1, 'jobs.cancel(id): takes back the job jobs.push gave this id, unless it runs now; whether it was waiting', writes: true, counts: HostFunction::QUERY),
        ];
    }

    /** The job's key in the queue: the extension's, so one extension can neither merge with nor cancel another's. */
    private static function uniqueKey(string $extension, string $name, string $key): string
    {
        return 'ext:' . $extension . ':' . $name . ':' . $key;
    }

    /**
     * @return array{?\DateTimeImmutable, ?string}
     */
    private function options(mixed $options): array
    {
        if ($options === null) {
            return [null, null];
        }
        if (\is_string($options)) {
            $options = ['at' => $options];
        }
        if (!\is_array($options)) {
            throw new ScriptError('jobs.push takes its options as { at: moment, key: text }');
        }
        $unknown = array_diff(array_map(strval(...), array_keys($options)), ['at', 'key']);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('jobs.push takes no option "%s": only at and key', reset($unknown)));
        }
        $at = ($options['at'] ?? null) === null ? null : TimeFunctions::momentIn(Ops::text($options['at']), $this->clock->now()->getTimezone(), $this->clock->now());
        $key = ($options['key'] ?? null) === null ? null : Ops::text($options['key']);
        if ($key !== null && ($key === '' || mb_strlen($key) > 100)) {
            throw new ScriptError('A job\'s key is 1 to 100 characters');
        }

        return [$at, $key];
    }

    private function method(string $extension, string $name): ?string
    {
        foreach ($this->packages->loaded() as $loaded) {
            if ($loaded->package->slug() !== $extension) {
                continue;
            }

            return self::jobMethod($loaded, $name);
        }

        return null;
    }

    public static function jobMethod(LoadedPackage $loaded, string $name): ?string
    {
        foreach ($loaded->manifest->ofKind('job') as $declaration) {
            if ($declaration['name'] === $name && $declaration['handler'] !== null) {
                return $declaration['handler'];
            }
        }

        return null;
    }
}
