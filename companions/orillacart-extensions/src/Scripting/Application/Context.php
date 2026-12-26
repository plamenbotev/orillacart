<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\NumberedMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * One run of a script: its budget, counted down by the program's nodes (design 82) at every loop iteration and call, and the
 * host it may call, each call checked against the permissions the extension was granted. Made per run; a script
 * never sees it, only the nodes the Engine made do.
 */
final class Context
{
    private int $steps = 0;
    /** The statements run, for the clock asked every so many. */
    private int $lines = 0;
    private int $calls = 0;
    private int $httpCalls = 0;
    private int $emails = 0;
    private int $jobs = 0;
    private int $queries = 0;
    private float $startedAt;

    /**
     * The functions running, outermost first, each with the line it is at (design 71): where an error happened
     * and what called it, in every run.
     *
     * @var list<array{fn: string, line: int, returned: bool, fromHost: bool}>
     */
    private array $frames = [];

    /** @var list<array{fn: string, line: int}>|null the stack as it was where an error left the innermost function */
    private ?array $failedAt = null;

    private ?Recorder $recorder = null;

    /** @var array<string, array<int, true>> the records this run made, by kind: what a test may go on to change */
    private array $made = [];

    public function __construct(
        private readonly HostCatalog $catalog,
        private readonly Budget $budget = new Budget(),
        public readonly Grant $grant = new Grant(),
        /** A payment gateway's run: what it spends of the extension's hour is counted apart from the visitors' pages. */
        public readonly bool $takesPayment = false,
    ) {
        $this->startedAt = hrtime(true) / 1e9;
        $this->heldAtStart = memory_get_usage();
        $this->turnedAt = $this->heldAtStart;
    }

    /** The memory PHP had in use when the run began: what the script holds is counted from here. */
    private int $heldAtStart;
    /** The memory the host took for its own work (a host function, a recording): the shop's, not the script's. */
    private int $outside = 0;
    /** Whether the host works now, not the script; and PHP's memory when the one last took over from the other. */
    private bool $hostWorks = false;
    private int $turnedAt;
    /** The most the run held at once. */
    private int $most = 0;

    /**
     * The bytes of values the run holds now: what it built and still keeps, by PHP's own count of its memory less
     * what the host took for its own work. A value it lets go of is no longer held, so a text or a list that grows
     * item by item in a loop costs what it is at the end, not every copy on the way. While the host works, the
     * script holds what it held when the host began.
     */
    private function held(): int
    {
        $held = max(0, ($this->hostWorks ? $this->turnedAt : memory_get_usage()) - $this->heldAtStart - $this->outside);
        $this->most = max($this->most, $held);

        return $held;
    }

    /** The bytes of what the shop handed the run as it began: its values, though not counted as held. */
    private int $handed = 0;

    /** Notes what the shop handed the run (a cart, an order), by its size. */
    public function handed(mixed ...$values): void
    {
        $this->handed = Ops::sizeUpTo($values, $this->budget->bytes + 1);
    }

    /** At most what the run's values take: what it made and what it was handed. */
    public function holding(): int
    {
        return $this->held() + $this->handed;
    }

    /** Stops the run when it holds more than its bytes, or would with so many more. */
    private function holds(int $more = 0): void
    {
        if ($this->held() + $more > $this->budget->bytes) {
            throw new BudgetExceeded(\sprintf('The script holds more than %d bytes of values', $this->budget->bytes));
        }
        if (Ops::serverHasLeft() < Ops::SPARE + $more) {
            throw new BudgetExceeded('The server has too little memory left for the script to go on');
        }
    }

    /** The host or the script takes over: the memory taken since the last turn is the one's that worked. */
    private function turn(bool $toHost): void
    {
        $now = memory_get_usage();
        if ($this->hostWorks) {
            $this->outside += $now - $this->turnedAt;
        }
        $this->turnedAt = $now;
        $this->hostWorks = $toHost;
    }

    /**
     * Runs what is the host's own work (a host function, a line of a recording): the memory it takes is not the
     * script's. A function of the script the host calls meanwhile (cache.remember's, a replacement's) is the
     * script's again: enter() and leave() turn it over and back.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function outside(\Closure $work): mixed
    {
        $was = $this->hostWorks;
        $this->turn(true);
        try {
            return $work();
        } finally {
            $this->turn($was);
        }
    }

    /**
     * Runs a host function. What it gives back is the script's from then on, held as any value it built: counted
     * by its size (Ops::size), within what the call took. An object it gives (an answer to send, a shipment
     * booked) is not measured by size: all the call took is the script's, since the object may keep any of it.
     *
     * @param \Closure(): mixed $work
     */
    private function given(\Closure $work): mixed
    {
        $before = $this->outside;
        $result = $this->outside($work);
        $took = $this->outside - $before;
        if ($took > 0) {
            $this->outside -= \is_object($result) && !$result instanceof NumberedMap ? $took : min($took, Ops::sizeUpTo($result, $took));
        }
        $this->holds();

        return $result;
    }

    /** The moment a test stands at (its `now`), when it gave one. */
    private ?\DateTimeImmutable $standsAt = null;

    /** A test's `now`: what counts from now in this run counts from here. */
    public function standAt(\DateTimeImmutable $now): void
    {
        $this->standsAt = $now;
    }

    /** Now for this run: the moment its test stands at, or the clock's. */
    public function now(\DateTimeImmutable $clock): \DateTimeImmutable
    {
        return $this->standsAt ?? $clock;
    }

    /** @var array<string, string|bool|null> settings the run saved, read as saved */
    private array $changedSettings = [];
    /** @var list<array{level: string, message: string}> */
    private array $log = [];
    public const int MOST_LOG_LINES = 20;
    /** How much of a line waits for the run's end: more than is shown, as hiding secrets shortens it. */
    private const int MOST_LOGGED = 4000;
    /** @var array{lines: int, problems: int} */
    private array $logDropped = ['lines' => 0, 'problems' => 0];

    /** One of the extension's settings as the run sees it: as it saved it, or as the manager did. */
    public function setting(string $key): string|bool|null
    {
        return \array_key_exists($key, $this->changedSettings) ? $this->changedSettings[$key] : ($this->grant->settings[$key] ?? null);
    }

    public function settingChanged(string $key, string|bool|null $value): void
    {
        $this->changedSettings[$key] = $value;
    }

    /**
     * A line the script logged, for the run's record: the first MOST_LOG_LINES of log.info, and as many of
     * log.warn and log.error beside them, so what a run told about does not push out what went wrong. Whether it
     * was kept. It is kept as said: log() hides the run's secrets in it, and those it learns only after this.
     */
    public function logged(string $level, string $message): bool
    {
        $problem = $level !== 'info';
        if (\count(array_filter($this->log, static fn(array $line): bool => ($line['level'] !== 'info') === $problem)) >= self::MOST_LOG_LINES) {
            ++$this->logDropped[$problem ? 'problems' : 'lines'];

            return false;
        }
        $this->log[] = ['level' => $level, 'message' => mb_substr($message, 0, self::MOST_LOGGED)];

        return true;
    }

    /** How many warnings and errors the run logged past the ones kept. */
    public function problemsNotKept(): int
    {
        return $this->logDropped['problems'];
    }

    /**
     * The lines kept, with every secret the run knows of by now hidden, and after them how many were not.
     *
     * @return list<array{level: string, message: string}>
     */
    public function log(): array
    {
        $dropped = $this->logDropped['lines'] + $this->logDropped['problems'];

        $lines = array_map(fn(array $line): array => ['level' => $line['level'], 'message' => self::shortened($this->grant->hidden($line['message']))], $this->log);

        return $dropped === 0 ? $lines : [...$lines, ['level' => 'warn', 'message' => \sprintf('%d more lines were logged and not kept: a run keeps %d of log.info and %2$d of log.warn and log.error.', $dropped, self::MOST_LOG_LINES)]];
    }

    /** A line as the logs keep it, once its secrets are hidden: cut before, half of one could stay. */
    public static function shortened(string $line): string
    {
        return mb_strimwidth($line, 0, 500, '…');
    }

    /** The currency of what the run was handed, where it says one: the currency its answers' amounts are in. */
    private ?string $currency = null;

    public function runsIn(string $currency): void
    {
        $this->currency = strtoupper($currency);
    }

    /**
     * An amount the run answers the shop with (a fee, a rate, an adjustment), as decimal text: money in another
     * currency than the one the run was handed is the script's error, not an amount taken as this currency's.
     */
    public function amount(mixed $amount): ?string
    {
        if ($amount === null) {
            return null;
        }
        $own = $amount instanceof Money ? Ops::currencyOf($amount) : null;
        if ($own !== null && $this->currency !== null && $own !== $this->currency) {
            throw new ScriptError(\sprintf('The amount is in %s, but the shop asked in %s: convert it first', $own, $this->currency));
        }

        if ($amount instanceof Money) {
            return $amount->toFixed();
        }
        // A number as money() takes it: 10 / 3 is 3.3333, rounded half away from zero.
        if (\is_float($amount)) {
            if (!is_finite($amount)) {
                throw new ScriptError('The amount is not a number');
            }
            $amount = number_format(round($amount, Money::DECIMALS), Money::DECIMALS, '.', '');
        }
        try {
            return Money::of(Ops::text($amount))->toFixed();
        } catch (Refusal $e) {
            throw new ScriptError($e->getMessage());
        }
    }

    /** @var \Closure(): void|null called once, before the run's first call that spends or writes */
    private ?\Closure $spending = null;

    /**
     * What to do before the run first spends what is counted by the hour or changes something: an HTTP call, an
     * email, a job, a write. A public route's anonymous visitor is counted there; over its limit it throws
     * LimitReached, which stops the run: the script cannot catch it and go on spending.
     *
     * @param \Closure(): void $spending
     */
    public function whenSpending(\Closure $spending): void
    {
        $this->spending = $spending;
    }

    /** Counts a loop iteration or a function call; stops the run when the steps or the time are used up. */
    public function step(): void
    {
        if (++$this->steps > $this->budget->steps) {
            throw new BudgetExceeded(\sprintf('The script ran more than %d steps', $this->budget->steps));
        }
        if (($this->steps & 63) === 0) {
            $this->clock();
            // What grows without a filter or a join (a map filled key by key, a deep recursion) is seen here.
            $this->holds();
        }
    }

    /**
     * Asked in the middle of a long walk through a value (Ops::walked): the run's time and memory, as a step
     * checks them, so one comparison or copy cannot outlast the budget.
     */
    public function watch(): void
    {
        $this->clock();
        $this->holds();
    }

    /** Stops the run when its seconds are over. */
    private function clock(): void
    {
        if (hrtime(true) / 1e9 - $this->startedAt > $this->budget->seconds) {
            throw new BudgetExceeded(\sprintf('The script ran longer than %s seconds', $this->budget->seconds));
        }
    }

    /** Records this run for its debugger (design 71); the script's debug build reports its variables. */
    public function record(Recorder $recorder): void
    {
        $this->recorder = $recorder;
    }

    public function recorder(): ?Recorder
    {
        return $this->recorder;
    }

    /** A function of the script starts: its name as the script wrote it, and its line. */
    public function enter(string $function, int $line): void
    {
        // Called by the host in the middle of its work (a callback): what it builds is the script's.
        $fromHost = $this->hostWorks;
        if ($fromHost) {
            $this->turn(false);
        }
        $this->frames[] = ['fn' => $function, 'line' => $line, 'returned' => false, 'fromHost' => $fromHost];
        if ($this->recorder !== null) {
            $this->outside(fn() => $this->recorder->enter($function, $line, \count($this->frames)));
        }
    }

    /**
     * The script is at a line; the debug build gives its variables there.
     *
     * @param array<string, mixed>|null $vars
     */
    public function at(int $line, ?array $vars = null): void
    {
        $top = \count($this->frames) - 1;
        if ($top >= 0) {
            $this->frames[$top]['line'] = $line;
        }
        // Past an error the script caught: it is no longer where the run failed.
        $this->failedAt = null;
        // Lines without a loop or a call are on the clock too: a long file of slow filters is a long run.
        if ((++$this->lines & 15) === 0) {
            $this->clock();
        }
        if ($vars !== null) {
            $this->outside(fn() => $this->recorder?->line($line, $top + 1, $vars));
        }
    }

    /** The line a test stands on (a while's, an elif's), which is run without a statement of its own: always true. */
    public function on(int $line): bool
    {
        $this->at($line);

        return true;
    }

    /** What the function returns, on its way out. */
    public function result(mixed $value): mixed
    {
        $top = \count($this->frames) - 1;
        if ($top >= 0) {
            $this->frames[$top]['returned'] = true;
        }
        if ($this->recorder !== null) {
            $this->outside(fn() => $this->recorder->returned($value, $top + 1));
        }

        return $value;
    }

    /** The function ends, by its return or by an error going through it. */
    public function leave(): void
    {
        $frame = array_pop($this->frames);
        if ($frame !== null && !$frame['returned']) {
            // An error goes through: the stack is kept as it was where the error left the innermost function.
            $this->failedAt ??= array_map(static fn(array $f): array => ['fn' => $f['fn'], 'line' => $f['line']], [...$this->frames, $frame]);
            $this->outside(fn() => $this->recorder?->unwound(\count($this->frames) + 1));
        }
        if ($frame !== null && $frame['fromHost']) {
            $this->turn(true);
        }
    }

    /**
     * Where the run is, or where it failed: innermost first, each function with its line.
     *
     * @return list<array{fn: string, line: int}>
     */
    public function stack(): array
    {
        $frames = $this->failedAt ?? array_map(static fn(array $f): array => ['fn' => $f['fn'], 'line' => $f['line']], $this->frames);

        return array_reverse($frames);
    }

    /** The line the run is at, or failed at; 0 before the first. */
    public function line(): int
    {
        return $this->stack()[0]['line'] ?? 0;
    }

    /** What `debug(value)` marked: kept in a recording, nothing otherwise. */
    public function noted(mixed $value): mixed
    {
        $this->outside(fn() => $this->recorder?->noted($value, $this->line(), \count($this->frames)));

        return $value;
    }

    /**
     * Checks what the run holds once a string or a list was made; the nodes call it for what can grow
     * (`~`, filters, a range).
     *
     * @template T
     *
     * @param T $value
     *
     * @return T
     */
    public function bytes(mixed $value): mixed
    {
        // A filter is where a run's time goes when it is not in a loop.
        $this->clock();
        $this->holds();

        return $value;
    }

    /**
     * Counts queries a host function made beyond the one its call counts (a search reading what it found).
     */
    public function queried(int $more): void
    {
        if ($more > 0 && ($this->queries += $more) > $this->budget->queries) {
            throw new BudgetExceeded(\sprintf('The script made more than %d queries', $this->budget->queries));
        }
    }

    /**
     * What a host function is about to give the script, all of it (a search's results, an answer): the run stops
     * here when it would hold too much with it, before the host does more work for it.
     *
     * @template T
     *
     * @param T $value
     *
     * @return T
     */
    public function measured(mixed $value): mixed
    {
        $this->holds(Ops::sizeUpTo($value, $this->budget->bytes + 1));

        return $value;
    }

    /** The seconds the run has left, host calls' time included; stops the run when there are none. */
    public function secondsLeft(): float
    {
        $left = $this->budget->seconds - (hrtime(true) / 1e9 - $this->startedAt);
        if ($left <= 0) {
            throw new BudgetExceeded(\sprintf('The script ran longer than %s seconds', $this->budget->seconds));
        }

        return $left;
    }

    /** A text a host function is about to give the script, checked as measured() checks a value. */
    public function text(string $text): string
    {
        $this->holds(\strlen($text));

        return $text;
    }

    /** The bytes the run may still make: what a filter checks before it makes them. */
    public function room(): int
    {
        $left = Ops::serverHasLeft();

        // A filter's work takes a few times what it makes: a third of what the server has left, at most.
        return max(0, min($this->budget->bytes - $this->held(), $left === PHP_INT_MAX ? PHP_INT_MAX : intdiv($left - Ops::SPARE, 3)));
    }

    /**
     * Stops the run before a host function makes so many bytes: more than the run has room for (design 79). Asked
     * with what the output will take before it is built, or with what it took so far while it is built, never
     * only after it was: PHP ends the whole request when it runs out of memory, where no budget is counted.
     */
    public function makes(int $bytes): void
    {
        $room = $this->room();
        if ($bytes > $room) {
            throw new BudgetExceeded(\sprintf('The script would make more than its %d bytes of values', $room));
        }
    }

    /**
     * Calls a host function by its dotted name as the script wrote it.
     *
     * @param list<mixed> $args
     */
    public function call(string $name, array $args): mixed
    {
        $resolved = $this->catalog->resolve($name);
        if ($resolved === null) {
            throw new ScriptError(\sprintf('Unknown function "%s"', $name));
        }
        [$function, $captured] = $resolved;
        $this->allow($function);
        if ($this->spending !== null && ($function->writes === true || \in_array($function->counts, [HostFunction::HTTP, HostFunction::EMAIL, HostFunction::JOB], true))) {
            // Let go of only once it let the run spend: one that refused (LimitReached, which no `try` catches) is
            // asked again at the next call that spends, never skipped.
            ($this->spending)();
            $this->spending = null;
        }
        $this->count($function);
        $this->step();
        // The time host calls waited (HTTP, mail, queries) is the script's own: none starts once it is spent.
        $this->secondsLeft();
        if (!$function->takesValues) {
            $args = array_map(Ops::argument(...), $args);
        }
        // A recording keeps the calls that reach the shop or past it, not the language's own helpers.
        if ($this->recorder === null || ($function->needs === null && $function->counts === HostFunction::CALL && $function->writes !== true)) {
            return $this->invoke($function, $captured, $args);
        }
        try {
            $result = $this->invoke($function, $captured, $args);
        } catch (\Throwable $e) {
            $this->outside(fn() => $this->recorder->call($name, $args, null, $e->getMessage(), $this->line(), \count($this->frames)));

            throw $e;
        }
        $this->outside(fn() => $this->recorder->call($name, $args, $result, null, $this->line(), \count($this->frames)));

        return $result;
    }

    /**
     * Calls the host function. What the shop refuses of the script's input (a rule of the shop's, an amount too
     * large, JSON it cannot read, a value PHP refuses) is the script's error, which it may catch; anything else is
     * the host's and goes on as it is.
     *
     * @param list<string> $captured
     * @param list<mixed>  $args
     */
    private function invoke(HostFunction $function, array $captured, array $args): mixed
    {
        try {
            // An amount the host gives in a map with a currency is in that currency (Ops::withCurrencies).
            // Work on large values is not begun where the server has too little memory left for it.
            Ops::spare(...$args);

            return Ops::withCurrencies($this->given(fn(): mixed => ($function->callable)($this, ...$captured, ...$args)));
        } catch (\DomainException|\JsonException|\ValueError $e) {
            throw new ScriptError($e->getMessage(), 0, $e);
        }
    }

    /**
     * A host function that sends mail as well as what it counts as (an order placed with the customer emailed):
     * the extension needs `email:send`, and the mail counts against the run's emails as shop.email.send's does.
     */
    public function mails(string $name): void
    {
        if (!$this->grant->allows('email:send')) {
            throw new ScriptError(\sprintf('"%s" emails only with the permission "email:send", which the extension was not granted', $name));
        }
        if (++$this->emails > $this->budget->emails) {
            throw new BudgetExceeded(\sprintf('The script sent more than %d emails', $this->budget->emails));
        }
    }

    private function allow(HostFunction $function): void
    {
        if ($function->needs !== null && !$this->grant->allows($function->needs)) {
            throw new ScriptError(\sprintf('"%s" needs the permission "%s", which the extension was not granted', $function->name, $function->needs));
        }
    }

    private function count(HostFunction $function): void
    {
        if ($function->helper) {
            // A helper works a value out of its arguments: the step call() counts is all it costs.
            return;
        }
        if (++$this->calls > $this->budget->calls) {
            throw new BudgetExceeded(\sprintf('The script made more than %d calls', $this->budget->calls));
        }
        if ($function->counts === HostFunction::HTTP && ++$this->httpCalls > $this->budget->httpCalls) {
            throw new BudgetExceeded(\sprintf('The script made more than %d HTTP calls', $this->budget->httpCalls));
        }
        if ($function->counts === HostFunction::EMAIL && ++$this->emails > $this->budget->emails) {
            throw new BudgetExceeded(\sprintf('The script sent more than %d emails', $this->budget->emails));
        }
        if ($function->counts === HostFunction::JOB && ++$this->jobs > $this->budget->jobs) {
            throw new BudgetExceeded(\sprintf('The script pushed more than %d jobs', $this->budget->jobs));
        }
        if ($function->counts === HostFunction::QUERY && ++$this->queries > $this->budget->queries) {
            throw new BudgetExceeded(\sprintf('The script made more than %d queries', $this->budget->queries));
        }
    }

    /** Notes a record this run made (a test's product), which a function may let it change where others it may not. */
    public function made(string $kind, int $id): void
    {
        $this->made[$kind][$id] = true;
    }

    public function didMake(string $kind, int $id): bool
    {
        return isset($this->made[$kind][$id]);
    }

    /** @return array{steps: int, calls: int, http_calls: int, queries: int, emails: int, bytes: int, seconds: float} */
    public function used(): array
    {
        return ['steps' => $this->steps, 'calls' => $this->calls, 'http_calls' => $this->httpCalls, 'queries' => $this->queries, 'emails' => $this->emails, 'bytes' => max($this->most, $this->held()), 'seconds' => round(hrtime(true) / 1e9 - $this->startedAt, 4)];
    }
}
