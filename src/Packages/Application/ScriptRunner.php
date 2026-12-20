<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Packages\Application\Dto\LoadedPackage;
use OrillaCart\Packages\Domain\ExtensionRecording;
use OrillaCart\Packages\Domain\ExtensionRun;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Dto\RunSetup;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Recorder;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Scripting\Domain\BudgetExceeded;
use OrillaCart\Scripting\Domain\LimitReached;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Scripting\Domain\ScriptFailure;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\ReadOnlyRequest;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs one handler of an enabled extension for the shop: a fresh instance with the extension's grant and the
 * budget, the failures counted (ten in a row stop the extension), and what went wrong turned into one
 * HandlerFailed the adapters map to what their contract expects. The run is in no transaction of its own (a script
 * may call other sites); what it did is recorded after it, in one.
 */
final readonly class ScriptRunner
{
    public function __construct(
        private Scripts $scripts,
        private PackageService $packages,
        private LoggerInterface $logger,
        private Transactions $transactions,
        private ?RunLog $log = null,
        private ?ClockInterface $clock = null,
        private ?ReadOnlyRequest $readOnly = null,
        private ?Captures $captures = null,
        private ?Recordings $recordings = null,
        private ReadingRuns $reading = new ReadingRuns(),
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

    /** What a tool listed as reading may still do: keep its own notes for a while, which changes nothing of the shop's. */
    private const array OWN_NOTES = ['cache.set', 'cache.remember', 'cache.forget'];

    /**
     * @param list<mixed> $args
     * @param bool        $onlyReads the run is one the shop was told only reads (a tool listed as reading, a GET
     *                               route run as a tool): what changes the shop or reaches outside it refuses,
     *                               as for a read-only key, so nothing runs unasked on the extension's word
     *
     * @throws HandlerFailed
     */
    public function run(LoadedPackage $loaded, string $method, array $args, ?\Closure $spending = null, bool $onlyReads = false): mixed
    {
        // A run a reading one set off only reads too.
        $onlyReads = $this->reading->enter($onlyReads) || $onlyReads;
        $package = $loaded->package;
        $grant = new Grant($package->slug(), $package->granted(), $loaded->manifest->hosts(), $package->settings(), Debugging::secrets($package, $loaded->manifest));
        $script = null;
        $now = $this->clock?->now() ?? new \DateTimeImmutable();
        // A live capture armed for the extension records this run from its debug build (design 71).
        $recorder = $this->captures?->take($package->slug(), self::what($loaded, $method), $now) === true ? new Recorder(Debugging::secrets($package, $loaded->manifest)) : null;
        try {
            $host = $onlyReads || $this->readOnly?->readOnly() === true ? self::readingOnly($this->scripts->catalog(), $this->readOnly?->readOnly() === true ? [] : self::OWN_NOTES) : null;
            $script = $this->scripts->load($package->runningSource(), $package->slug(), RunSetup::granted($grant)->calling($host)->recordedBy($recorder)->spendingChecked($spending));
            $result = $script->run($method, ...$args);
        } catch (ScriptFailure $e) {
            // Saying "unavailable" or "refused" is an answer, not a failure of the extension.
            if ($e->kind === ScriptFailure::ERROR) {
                $this->packages->failed($package->slug(), $grant->hidden($e->getMessage()));
            }
            $this->record($loaded, $method, \in_array($e->kind, [ExtensionRun::REFUSED, ExtensionRun::UNAVAILABLE], true) ? $e->kind : ExtensionRun::ERROR, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed($e->kind, $grant->hidden($e->getMessage()), $grant->hiddenIn($e->data));
        } catch (LimitReached $e) {
            // A limit of the shop's across runs: the run is stopped where it was, as unavailable for a while; not
            // the extension's failure, so visitors over their limit never stop it.
            $this->record($loaded, $method, ExtensionRun::UNAVAILABLE, $grant->hidden($e->getMessage()), $script);
            $value = $e->value();

            throw new HandlerFailed($value['kind'], $grant->hidden($value['message']), $value['data']);
        } catch (BudgetExceeded $e) {
            $this->packages->failed($package->slug(), $grant->hidden($e->getMessage()));
            $this->record($loaded, $method, ExtensionRun::STOPPED, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed(HandlerFailed::ERROR, $grant->hidden($e->getMessage()));
        } catch (ScriptError $e) {
            $this->packages->failed($package->slug(), $grant->hidden($e->getMessage()));
            $this->record($loaded, $method, ExtensionRun::ERROR, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed(HandlerFailed::ERROR, $grant->hidden($e->getMessage()));
        } catch (\Throwable $e) {
            $this->logger->error('The extension "{extension}" broke the host in {method}: {message} ({at})', ['extension' => $package->slug(), 'method' => $method, 'message' => $grant->hidden($e->getMessage()), 'at' => $e::class . ' at ' . $e->getFile() . ':' . $e->getLine()]);
            $this->packages->failed($package->slug(), $grant->hidden($e->getMessage()));
            $this->record($loaded, $method, ExtensionRun::ERROR, $grant->hidden($e->getMessage()), $script);
            throw new HandlerFailed(HandlerFailed::ERROR, $grant->hidden($e->getMessage()));
        } finally {
            $this->reading->leave($onlyReads);
        }
        $this->packages->succeeded($package->slug());
        $this->record($loaded, $method, ExtensionRun::OK, null, $script);

        return $result;
    }

    private function record(LoadedPackage $loaded, string $method, string $outcome, ?string $message, ?\OrillaCart\Scripting\Application\CompiledScript $script): void
    {
        if (ExtensionTestRun::underway()) {
            // A run inside the extension's own test is in the test's report, not the live run log (PLAN 1144).
            return;
        }
        $used = [];
        $stack = [];
        $recorder = null;
        if ($script !== null) {
            $context = new \ReflectionProperty(\OrillaCart\Scripting\Application\CompiledScript::class, 'c')->getValue($script);
            if ($context instanceof Context) {
                $used = $context->used();
                if ($context->log() !== []) {
                    $used['log'] = $context->log();
                }
                $stack = $outcome === ExtensionRun::OK ? [] : $context->stack();
                $recorder = $context->recorder();
            }
        }
        $scripts = $loaded->package->runningScripts();
        $what = self::what($loaded, $method);
        $now = $this->clock?->now() ?? new \DateTimeImmutable();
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
            $head = \OrillaCart\Scripting\Application\Compiler::label($declaration['kind'], $declaration['words'], $declaration['name']);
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
        return class_exists($loaded->className, false) && method_exists($loaded->className, $method) ? new \ReflectionMethod($loaded->className, $method)->getNumberOfParameters() : 0;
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
        $refusing = [];
        foreach ($catalog->all() as $function) {
            if (self::writes($function) && !\in_array($function->name, $keep, true)) {
                $name = $function->name;
                $refuse = static fn(): never => throw new ScriptFailure(ScriptFailure::REFUSED, \sprintf('%s changes the shop or reaches outside it, and this request may only read (a read-only key, or a tool the extension lists as only reading: declare it as changing).', $name));
                $refusing[] = new HostFunction($name, $refuse, $function->leastArguments, $function->mostArguments, $function->summary, $function->needs, $function->counts, writes: true, madeInTests: $function->madeInTests === null ? null : $refuse);
            }
        }

        return $catalog->with($refusing);
    }
}
