<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Background\Every;
use OrillaCart\Extension\Background\GiveUp;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Background\Job;
use OrillaCart\Extension\Background\Jobs;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;
use Psr\Clock\ClockInterface;

/**
 * An extension's handlers in the background, as jobs of this plugin in the shop's queue: an `on <event>` handler after
 * the event, a `job "name"` handler the script pushed, an `every` schedule's turn. A job names the extension, the
 * handler by what it declares (kind, name, and which of those of that name), and the arguments: the handler is found in
 * the files that run when the job runs, so an update that adds or reorders functions does not hand the job to another
 * (PLAN 1004); one the files no longer declare fails the job. A handler that says unavailable is tried again later; one
 * that broke is a failure of the extension and the job fails.
 */
final readonly class ExtensionWork
{
    /** Runs a handler. */
    public const string RUN = 'extensions_run';
    /** Tells an extension that a person was erased: it holds their email, and is never kept as failed. */
    public const string ERASED = 'extensions_tell_erased';

    public function __construct(private PackageService $packages, private ScriptRunner $runner, private Jobs $jobs, private ClockInterface $clock) {}

    /**
     * What the job of a declaration's handler is given: run()'s arguments.
     *
     * @param array{kind: string, words: list<string>, name: ?string, handler: ?string} $declaration
     * @param list<mixed> $arguments the handler's
     *
     * @return array{string, string, array{string, string, int}, list<mixed>}
     */
    public static function given(LoadedPackage $extension, array $declaration, string $what, array $arguments): array
    {
        return [$extension->slug, $what, self::declared($extension->manifest, $declaration), $arguments];
    }

    /** The job's key in the queue: the extension's own, so one can neither merge with nor cancel another's. */
    public static function keyOf(string $extension, string $name, string $key = ''): string
    {
        return hash('sha256', (string) json_encode([$extension, $name, $key], \JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param string $what       for the jobs screen: "on order_paid"
     * @param array<mixed> $declared  the handler, as declared
     * @param array<mixed> $arguments
     */
    #[Job(self::RUN, shows: ['extension', 'what'])]
    public function run(string $extension, string $what, array $declared, array $arguments): void
    {
        $loaded = array_find($this->packages->loaded(), static fn(LoadedPackage $loaded): bool => $loaded->slug === $extension)
            ?? throw new GiveUp(\sprintf('The extension "%s" is gone.', $extension));
        // By its row: a worker reads the list of what runs once, and goes on for a while.
        if (!$loaded->package->state()->runs()) {
            throw new GiveUp(\sprintf('The extension "%s" is switched off.', $extension));
        }
        $method = self::handlerOf($loaded->manifest, $declared)
            ?? throw new GiveUp(\sprintf('The extension "%s" no longer has the handler this job was for (%s): it was changed since the job was queued.', $extension, $what));
        try {
            // Money a script packed for its job is money again, in its currency.
            $this->runner->run($loaded, $method, array_map(Ops::unpack(...), array_values($arguments)), static fn(mixed $answer): null => null);
        } catch (HandlerFailed $e) {
            // Who sees the shop's jobs may not see the extensions' runs, where the script's own words are.
            $said = \sprintf('The extension "%s" failed (%s): its runs on the Extensions screen say why.', $extension, $what);
            throw $e->kind === HandlerFailed::UNAVAILABLE ? new HandlerFailed(HandlerFailed::UNAVAILABLE, $said) : new GiveUp($said);
        }
    }

    /**
     * However it fails, it is not kept: the shop's log says which extension was not told, without the email.
     *
     * @param array<mixed> $declared
     * @param array<mixed> $arguments
     */
    #[Job(self::ERASED, shows: ['extension', 'what'], keepFailed: false)]
    public function tellErased(string $extension, string $what, array $declared, array $arguments): void
    {
        $this->run($extension, $what, $declared, $arguments);
    }

    /** `every "daily" fn()`: the extensions' schedules that are due. When each last ran is kept on the extension. */
    #[Every(Interval::Hourly)]
    public function schedules(): void
    {
        $now = $this->clock->now();
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('every') as $index => $declaration) {
                $recurrence = (string) $declaration['name'];
                $interval = Interval::tryFrom($recurrence);
                if ($interval === null || $declaration['handler'] === null) {
                    continue;
                }
                $key = $recurrence . '#' . $index;
                if ($this->packages->scheduleDue($loaded->slug, $key, $interval->seconds(), $now)) {
                    $this->jobs->push(self::RUN, self::given($loaded, $declaration, 'every ' . $recurrence, []), null, self::keyOf($loaded->slug, $key));
                }
            }
        }
    }

    /**
     * The handler of a declaration as the payload keeps it: its kind, its name (an event's: the event), and which of
     * the declarations of that kind and name it is.
     *
     * @param array{kind: string, words: list<string>, name: ?string, handler: ?string} $declaration
     *
     * @return array{string, string, int}
     */
    private static function declared(PackageManifest $manifest, array $declaration): array
    {
        $key = self::key($declaration);
        $nth = 0;
        foreach ($manifest->ofKind($declaration['kind']) as $other) {
            if (self::key($other) !== $key) {
                continue;
            }
            if ($other['handler'] === $declaration['handler']) {
                break;
            }
            ++$nth;
        }

        return [$declaration['kind'], $key, $nth];
    }

    /**
     * The method of the handler so declared in these files; null when they declare none.
     *
     * @param array<mixed> $declared
     */
    private static function handlerOf(PackageManifest $manifest, array $declared): ?string
    {
        if (!\is_string($declared[0] ?? null) || !\is_string($declared[1] ?? null) || !\is_int($declared[2] ?? null)) {
            return null;
        }
        $nth = 0;
        foreach ($manifest->ofKind($declared[0]) as $declaration) {
            if (self::key($declaration) === $declared[1] && $nth++ === $declared[2]) {
                return $declaration['handler'];
            }
        }

        return null;
    }

    /** @param array{words: list<string>, name: ?string} $declaration */
    private static function key(array $declaration): string
    {
        return $declaration['name'] ?? ($declaration['words'][0] ?? '');
    }
}
