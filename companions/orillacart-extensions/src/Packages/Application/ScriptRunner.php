<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\Host\CacheFunctions;
use OrillaCartExtensions\Packages\Domain\ExtensionRecording;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Recorder;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs one handler of an enabled extension for the shop: a fresh instance with the extension's grant and the
 * budget, its failures kept for the owner to see, and what went wrong turned into one
 * HandlerFailed the adapters map to what their contract expects. Whoever runs one says how its answer is read, which is
 * part of the run: an answer of another kind than was asked for is the extension's failure, as any mistake in it is,
 * and never breaks what asked. The run is in no transaction of its own (a script
 * may call other sites); what it did is recorded after it, in one.
 */
final readonly class ScriptRunner
{
    public function __construct(
        private Scripts $scripts,
        private PackageService $packages,
        private LoggerInterface $logger,
        private Transactions $transactions,
        private ClockInterface $clock,
        private ?RunLog $log = null,
        private ?Shop $shop = null,
        private ?Captures $captures = null,
        private ?Recordings $recordings = null,
        private ReadingRuns $reading = new ReadingRuns(),
        private ?ReadersCache $notes = null,
    ) {}

    /**
     * Whether a host function changes something or reaches someone: refused on a read-only request, whatever the
     * extension says its route or tool does. Each function declares it where it is made; one that does not is
     * taken to write. `http.get` writes: its URL carries whatever the script puts in it to a host outside the shop.
     */
    public static function writes(HostFunction $function): bool
    {
        return $function->writes ?? true;
    }

    /** What a tool listed as reading may still do: keep its own notes for a while, where only such runs see them (ReadersCache). */
    private const array OWN_NOTES = ['cache.set', 'cache.remember', 'cache.forget'];

    /**
     * @template T
     *
     * @param list<mixed>        $args
     * @param \Closure(mixed): T $read makes of the script's answer what the shop takes; throws ScriptError for any other
     *
     * @return T
     *
     * @throws HandlerFailed
     */
    public function run(LoadedPackage $loaded, string $method, array $args, \Closure $read, RunTerms $terms = new RunTerms()): mixed
    {
        return $this->ran($loaded, $method, $args, $read, $terms);
    }

    /**
     * As run(), inside the shop's transaction, which waits for it and saves what it writes with the rest: no other
     * server is called there.
     *
     * @template T
     *
     * @param list<mixed>        $args
     * @param \Closure(mixed): T $read as for run()
     *
     * @return T
     *
     * @throws HandlerFailed
     */
    public function runWithin(LoadedPackage $loaded, string $method, array $args, \Closure $read): mixed
    {
        return $this->ran($loaded, $method, $args, $read, new RunTerms(), callsOut: false);
    }

    /**
     * @template T
     *
     * @param list<mixed>        $args
     * @param \Closure(mixed): T $read
     *
     * @return T
     *
     * @throws HandlerFailed
     */
    private function ran(LoadedPackage $loaded, string $method, array $args, \Closure $read, RunTerms $terms, bool $callsOut = true): mixed
    {
        try {
            $package = $loaded->package;
        } catch (PackageNotFound $e) {
            // Deleted since this request read what runs: the page or the order it was asked for goes on without it.
            throw new HandlerFailed(HandlerFailed::UNAVAILABLE, $e->getMessage());
        }
        if (!$package->state()->runs()) {
            // Switched off since, or changed past the shop: what it has now is files nobody approved.
            if ($package->state() === PackageState::Unapproved) {
                $this->packages->couldNotStart($package->slug(), PackageService::NOT_APPROVED);
            }
            throw new HandlerFailed(HandlerFailed::UNAVAILABLE, \sprintf('The extension "%s" is switched off.', $package->slug()));
        }
        // A run a reading one set off only reads too.
        $onlyReads = $this->reading->enter($terms->onlyReads) || $terms->onlyReads;
        $grant = new Grant($package->slug(), $package->granted(), $loaded->manifest->hosts(), $package->settings(), [...Debugging::secrets($package, $loaded->manifest), ...$terms->secrets], Debugging::secretKeys($package, $loaded->manifest));
        $script = null;
        $now = $this->clock->now();
        // A live capture armed for the extension records this run from its debug build (design 71).
        $recorder = $this->captures?->take($package->slug(), self::what($loaded, $method), $now) === true ? new Recorder($grant->secrets) : null;
        try {
            $host = $onlyReads || $this->shop?->isReadOnly() === true ? $this->reading() : null;
            if (!$callsOut) {
                $host = self::staying($host ?? $this->scripts->catalog());
            }
            $script = $this->scripts->load($package->runningSource(), $package->slug(), RunSetup::granted($grant, Budget::about($terms->items))->calling($host)->recordedBy($recorder)->spendingChecked($terms->spending)->takingPayment($terms->takesPayment));
            $result = $read($script->run($method, ...$args));
        } catch (ScriptFailure $e) {
            // Saying "unavailable" or "refused" is an answer, not a failure of the extension.
            if ($e->kind === ScriptFailure::ERROR) {
                $this->packages->failed($package->slug(), self::what($loaded, $method), $grant->hidden($e->getMessage()));
            }
            $this->record($loaded, $method, \in_array($e->kind, [ExtensionRun::REFUSED, ExtensionRun::UNAVAILABLE], true) ? $e->kind : ExtensionRun::ERROR, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed($e->kind, $grant->hidden($e->getMessage()), $grant->hiddenIn($e->data));
        } catch (LimitReached $e) {
            // A limit of the shop's across runs: the run is stopped where it was, as unavailable for a while; not
            // the extension's failure.
            $this->record($loaded, $method, ExtensionRun::UNAVAILABLE, $grant->hidden($e->getMessage()), $script);
            $value = $e->value();

            throw new HandlerFailed($value['kind'], $grant->hidden($value['message']), $value['data']);
        } catch (BudgetExceeded $e) {
            $this->packages->failed($package->slug(), self::what($loaded, $method), $grant->hidden($e->getMessage()));
            $this->record($loaded, $method, ExtensionRun::STOPPED, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed(HandlerFailed::ERROR, $grant->hidden($e->getMessage()));
        } catch (ScriptError $e) {
            $this->packages->failed($package->slug(), self::what($loaded, $method), $grant->hidden($e->getMessage()));
            $this->record($loaded, $method, ExtensionRun::ERROR, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed(HandlerFailed::ERROR, $grant->hidden($e->getMessage()));
        } catch (\Throwable $e) {
            $this->logger->error('The extension "{extension}" broke the host in {method}: {message} ({at})', ['extension' => $package->slug(), 'method' => $method, 'message' => $grant->hidden($e->getMessage()), 'at' => $e::class . ' at ' . $e->getFile() . ':' . $e->getLine()]);
            $this->packages->failed($package->slug(), self::what($loaded, $method), $grant->hidden($e->getMessage()));
            $this->record($loaded, $method, ExtensionRun::ERROR, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed(HandlerFailed::ERROR, $grant->hidden($e->getMessage()));
        } finally {
            $this->reading->leave($onlyReads);
        }
        $this->record($loaded, $method, ExtensionRun::OK, null, $script);

        return $result;
    }

    /** The host of a run that may only read: with a read-only key not even notes. */
    private function reading(): HostCatalog
    {
        $catalog = $this->scripts->catalog();

        return $this->notes === null || $this->shop?->isReadOnly() === true
            ? self::readingOnly($catalog)
            : self::readingOnly($catalog->with(new CacheFunctions($this->notes)->functions()), self::OWN_NOTES);
    }

    private function record(LoadedPackage $loaded, string $method, string $outcome, ?string $message, ?\OrillaCartExtensions\Scripting\Application\CompiledScript $script): void
    {
        if (ExtensionTestRun::underway()) {
            // A run inside the extension's own test is in the test's report, not the live run log (PLAN 1144).
            return;
        }
        $used = [];
        $stack = [];
        $recorder = null;
        if ($script !== null) {
            $context = $script->context();
            $used = $context->used();
            if ($context->log() !== []) {
                $used['log'] = $context->log();
            }
            $stack = $outcome === ExtensionRun::OK ? [] : $context->stack();
            $recorder = $context->recorder();
        }
        $scripts = $loaded->package->runningScripts();
        $what = self::what($loaded, $method);
        $now = $this->clock->now();
        // An error says where it happened; a refusal or "unavailable" is an answer, said as the script said it.
        $located = $message !== null && \in_array($outcome, [ExtensionRun::ERROR, ExtensionRun::STOPPED], true) ? Debugging::located($message, $scripts, $stack) : $message;
        $recordings = $this->recordings;
        $recording = null;
        if ($recorder !== null && $recordings !== null) {
            if ($message !== null && $outcome !== ExtensionRun::OK) {
                $recorder->failed($message, $stack[0]['line'] ?? 0, \count($stack));
            }
            $recording = new ExtensionRecording($loaded->slug, ExtensionRecording::LIVE, mb_substr($what, 0, ExtensionRun::MAX_WHAT_LENGTH), $outcome, $message === null ? null : $recorder->clean($message), Debugging::recording($recorder, $scripts, $what, $outcome, $message, $stack), $now);
        }
        // Kept whatever becomes of the work the run was part of (PLAN 1144): a run that made the shop refuse an order
        // is in its log, though the order's transaction rolled back.
        $this->transactions->afterwards(function () use ($loaded, $what, $outcome, $located, $used, $now, $recordings, $recording): void {
            $this->transactions->run(fn() => $this->log?->record($loaded->slug, $what, $outcome, $located, $used, $now));
            if ($recordings === null || $recording === null) {
                return;
            }
            try {
                $this->transactions->run(static fn() => $recordings->save($recording));
            } catch (\Throwable $e) {
                // A recording is the developer's; the shop's run goes on without it, and keeps its log line.
                $this->logger->warning('The capture of "{extension}" could not be saved: {message}', ['extension' => $loaded->slug, 'message' => $e->getMessage()]);
            }
        });
    }

    /** What the method is in the script's own words: `shipping_method dpd: rates`, `on order_placed`, `job remind`, or the method. */
    public static function what(LoadedPackage $loaded, string $method): string
    {
        foreach ($loaded->manifest->all() as $declaration) {
            $head = \OrillaCartExtensions\Scripting\Application\Compiler::label($declaration['kind'], $declaration['words'], $declaration['name']);
            if ($declaration['handler'] === $method) {
                return $head;
            }
            foreach ($declaration['functions'] as $name => $candidate) {
                if ($candidate === $method) {
                    return $head . ': ' . $name;
                }
            }
        }

        return str_starts_with($method, 'fn_') ? 'fn ' . substr($method, 3) : $method;
    }

    /**
     * How many arguments a function of the script takes: what an adapter that came to pass more (a site block's
     * `render(settings, context)`, design 73) gives one written to take fewer.
     */
    public static function takes(LoadedPackage $loaded, string $method): int
    {
        return $loaded->program->arity($method)[1] ?? 0;
    }

    /**
     * Whether a declaration has the function; adapters answer for what is not declared.
     *
     * @param array{functions: array<string, string>, ...} $declaration
     */
    public static function has(array $declaration, string $function): bool
    {
        return isset($declaration['functions'][$function]);
    }

    /**
     * The method of a declaration's function.
     *
     * @param array{functions: array<string, string>, ...} $declaration
     */
    public static function method(array $declaration, string $function): string
    {
        return $declaration['functions'][$function] ?? throw new HandlerFailed(HandlerFailed::ERROR, \sprintf('The extension declares no "%s" function here.', $function));
    }

    /**
     * The host with every function that writes refusing: for a request that may only read. The functions named in
     * $keep stay as they are: a test's stand-ins that only record.
     *
     * @param list<string> $keep
     */
    public static function readingOnly(HostCatalog $catalog, array $keep = []): HostCatalog
    {
        return self::refusing($catalog, static fn(HostFunction $function): bool => self::writes($function) && !\in_array($function->name, $keep, true), static fn(string $name): never => throw new ScriptFailure(ScriptFailure::REFUSED, \sprintf('%s changes the shop or reaches outside it, and this request may only read (a read-only key, or a tool the extension lists as only reading: declare it as changing).', $name)));
    }

    /** The host for a run the shop's transaction waits for: a call to another server would hold its rows, and could not be taken back. */
    private static function staying(HostCatalog $catalog): HostCatalog
    {
        return self::refusing($catalog, static fn(HostFunction $function): bool => $function->counts === HostFunction::HTTP, static fn(string $name): never => throw new ScriptError(\sprintf('%s cannot be called while an order is being placed: push a job, which runs once it is.', $name)));
    }

    /**
     * @param \Closure(HostFunction): bool $which
     * @param \Closure(string): never     $why
     */
    private static function refusing(HostCatalog $catalog, \Closure $which, \Closure $why): HostCatalog
    {
        $refusing = [];
        foreach ($catalog->all() as $function) {
            if ($which($function)) {
                $name = $function->name;
                $refuse = static fn(): never => $why($name);
                $refusing[] = new HostFunction($name, $refuse, $function->leastArguments, $function->mostArguments, $function->summary, $function->needs, $function->counts, writes: true, madeInTests: $function->madeInTests === null ? null : $refuse);
            }
        }

        return $catalog->with($refusing);
    }
}
