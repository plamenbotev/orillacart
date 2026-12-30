<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Background\Jobs;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\ExtensionWork;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * `jobs.push(name, payload?, options?)` runs one of the extension's `job "name" fn(payload)` handlers in the
 * background and gives the job's id; `jobs.cancel(id)` takes a pending one back, and
 * `jobs.forget(name, values)` those that were given these values.
 *
 * Bounded three ways, as a job that pushes itself would otherwise grow the queue without end: JOBS_PER_RUN
 * pushes in a run (the run's budget), the extension's hourly allowance (`extension_jobs`, all its runs together),
 * and a payload of at most 64 KB as JSON (HostRules). A `key` makes the job one of a kind: pushed again while it
 * waits, it is the same job with the newer payload, due at the sooner of the two moments; pushed by itself while it runs, at the moment given. Money in the payload
 * reaches the job as money, in its currency.
 */
final readonly class JobFunctions implements HostNamespace
{
    public function __construct(private Jobs $jobs, private PackageService $packages, private HourlyQuota $quota, private ClockInterface $clock) {}

    public function functions(): array
    {
        return [
            new HostFunction('jobs.push', function (Context $c, mixed $name, mixed $payload = null, mixed $options = null): string {
                $name = Ops::text($name);
                [$loaded, $declaration] = $this->declared($c->grant->extension, $name) ?? throw new ScriptError(\sprintf('The extension declares no job "%s": add `job "%s" fn(payload) { … }`.', $name, $name));
                [$at, $key] = HostRules::jobOptions(Ops::argument($options), $c->now($this->clock->now()));
                $packed = HostRules::jobPayload($payload);
                $this->quota->take($c, HourlyQuota::JOBS, 'jobs');
                $id = $key ?? bin2hex(random_bytes(12));
                $this->jobs->push(ExtensionWork::RUN, ExtensionWork::given($loaded, $declaration, 'job ' . $name, [$packed]), $at, ExtensionWork::keyOf($c->grant->extension, $name, $id));

                return $name . ':' . $id;
            }, 1, 3, 'jobs.push(name, payload?, { at?, key? }): runs the extension\'s job of that name later, in the background, with the payload (at most 64 KB as JSON; money stays money); not before `at` (a moment within 90 days, in the shop\'s timezone unless it names one; a text alone is `at`); one job per `key` while it waits, pushed again it takes the newer payload. Gives the job\'s id, for jobs.cancel', writes: true, counts: HostFunction::JOB, takesValues: true),
            new HostFunction('jobs.cancel', function (Context $c, mixed $id): bool {
                $id = Ops::text($id);
                $at = strpos($id, ':');
                if ($at === false) {
                    throw new ScriptError(\sprintf('"%s" is not a job id jobs.push gave', $id));
                }

                return $this->jobs->cancel(ExtensionWork::RUN, ExtensionWork::keyOf($c->grant->extension, substr($id, 0, $at), substr($id, $at + 1)));
            }, 1, 1, 'jobs.cancel(id): takes back the job jobs.push gave this id, unless it runs now; whether it was waiting', writes: true, counts: HostFunction::QUERY),
            new HostFunction('jobs.forget', function (Context $c, mixed $name, mixed $having): int {
                $name = Ops::text($name);
                $this->declared($c->grant->extension, $name) ?? throw new ScriptError(\sprintf('The extension declares no job "%s"', $name));
                if (!\is_array($having) || $having === [] || array_is_list($having)) {
                    throw new ScriptError('jobs.forget takes a map of what the jobs were given: jobs.forget("remind", { email: event.person })');
                }

                return $this->jobs->forgetWith(ExtensionWork::RUN, ['extension' => $c->grant->extension, 'what' => 'job ' . $name, 'arguments' => [HostRules::jobPayload($having)]]);
            }, 2, 2, 'jobs.forget(name, { key: value }): takes back every job of that name whose payload has these values, waiting or failed, as when the person in them is erased; how many', writes: true, counts: HostFunction::QUERY, takesValues: true),
        ];
    }

    /**
     * The extension and its declaration of the job; null when it declares no such job.
     *
     * @return array{LoadedPackage, array{kind: string, words: list<string>, name: ?string, handler: ?string}}|null
     */
    private function declared(string $extension, string $name): ?array
    {
        foreach ($this->packages->loaded() as $loaded) {
            if ($loaded->slug !== $extension) {
                continue;
            }
            foreach ($loaded->manifest->ofKind('job') as $declaration) {
                if ($declaration['name'] === $name && $declaration['handler'] !== null) {
                    return [$loaded, $declaration];
                }
            }
        }

        return null;
    }
}
