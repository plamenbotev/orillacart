<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

/**
 * One function the host offers a script: its dotted name (`http.post`, `objects.*.query` with `*` for a segment
 * the script names, `money` for a builtin), how many arguments it takes, what permission it needs, and what it
 * counts against. The callable gets the run's context, the named segments, then the script's arguments. A function
 * that reaches outside the shop (mail, an order placed) says what it does in an extension's own tests instead:
 * tests answer for whatever the extension declares, granted or not, so they must never send or place for real.
 * One that changes something and says nothing of tests does not run in them (ScriptTests): only the extension's own
 * records, which go with the test, are changed for real there, and say so.
 */
final readonly class HostFunction
{
    public const string CALL = 'call';
    public const string HTTP = 'http';
    public const string QUERY = 'query';
    public const string EMAIL = 'email';
    /** What a function `needs` that a test's own body alone may call: no extension can declare it. */
    public const string TESTS = 'tests';
    /** A job pushed: counted against the run's jobs. */
    public const string JOB = 'job';

    /**
     * @param \Closure                          $callable takes the run's Context, the named segments, then the script's arguments, all mixed
     * @param string|null                       $needs    a permission such as `orders:read`, `http`; null for none
     * @param self::CALL|self::HTTP|self::QUERY|self::EMAIL|self::JOB $counts
     * @param \Closure|null                     $inTests  takes what $callable takes, and stands in for it in tests
     * @param bool|null                         $writes   whether it changes something or reaches outside the shop
     *                                                    (a request that may only read refuses it); null, not
     *                                                    declared, counts as writing
     * @param \Closure|null                     $madeInTests takes what $callable takes, and stands in for it in a
     *                                                    test whose extension does not declare $needs: a function
     *                                                    that makes what the test needs (a customer, a product, an
     *                                                    order), undone with the test. Called in a test's body it
     *                                                    needs no permission; anywhere else it does.
     * @param bool                              $takesValues whether it takes the script's values as they are, `{}`
     *                                                    included (json.text writes it {}); others get `{}` as an
     *                                                    empty array where it is an argument itself
     * @param bool                              $helper   whether it only works a value out of its arguments (len,
     *                                                    str, a hash, a date): a step of the run, not one of its
     *                                                    calls, which are for what reaches the shop or past it
     * @param bool                              $undoneWithTests whether what it changes is the extension's own and is
     *                                                    taken back as a test ends (its records, its field values,
     *                                                    written in the transaction the test rolls back): such a
     *                                                    function runs in a test as it is
     */
    public function __construct(
        public string $name,
        public \Closure $callable,
        public int $leastArguments,
        public ?int $mostArguments,
        public string $summary,
        public ?string $needs = null,
        public string $counts = self::CALL,
        public ?\Closure $inTests = null,
        public ?bool $writes = null,
        public ?\Closure $madeInTests = null,
        public bool $takesValues = false,
        public bool $helper = false,
        public bool $undoneWithTests = false,
    ) {}

    /**
     * Whether a test may run it as it is: it only reads, or what it changes goes with the test. Any other needs a
     * stand-in ($inTests, $madeInTests, or one the tests bring themselves), and is refused in a test without one.
     */
    public function runsInTestsAsItIs(): bool
    {
        return $this->writes === false || $this->undoneWithTests;
    }

    /**
     * Functions that only work a value out (a namespace of builtins), declared as reading where they say nothing,
     * and as helpers: a loop may call one on every pass.
     *
     * @param list<self> $functions
     *
     * @return list<self>
     */
    public static function reading(array $functions): array
    {
        return array_map(static fn(self $f): self => $f->writes !== null ? $f : new self($f->name, $f->callable, $f->leastArguments, $f->mostArguments, $f->summary, $f->needs, $f->counts, $f->inTests, false, $f->madeInTests, $f->takesValues, $f->needs === null && $f->counts === self::CALL, $f->undoneWithTests), $functions);
    }
}
