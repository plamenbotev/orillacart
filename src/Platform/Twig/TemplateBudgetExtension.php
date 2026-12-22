<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\CoreExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The budget of an untrusted folder's templates, which run on the shop's pages: TemplateBudgetVisitor makes their
 * `range` and `..`, `number_format`, `format`, `replace` and `~` these capped ones, counts every loop turn, macro
 * call and arrow function call here, checks the memory after every `set`, and nests every template and block it
 * renders. One render (TwigRenderer's, with whatever it includes and the slots it reaches) has 100 000 turns,
 * 32 MB more memory, 2 seconds inside the untrusted folders' templates and templates and blocks nested 32 deep; past any
 * it stops with TemplateBudgetExceeded. What `~` and `replace` would make is predicted and is a text of at most
 * 1 MB, so a string doubled without a loop stops before the memory is spent, and no filter is handed a text it
 * would take seconds and many times the memory to turn over.
 * The shop's and the theme's templates are left alone.
 */
final class TemplateBudgetExtension extends AbstractExtension
{
    public const string PREFIX = 'extension_';
    /** How many numbers `range` and `..` make. */
    public const int RANGE = 10000;
    /** Loop turns, macro calls and arrow function calls in one render. */
    public const int TURNS = 100000;
    /** How much more memory one render may hold than it started with. */
    public const int MEMORY = 32 * 1024 * 1024;
    /** The longest text a template holds, joins, replaces in or hands to a filter, and the most a filter is handed to make a text of. */
    public const int TEXT = 1024 * 1024;
    /** The seconds one render may spend inside the untrusted folders' templates and blocks. */
    public const float SECONDS = 2.0;
    /** The decimals `number_format` takes. */
    public const int DECIMALS = 20;
    /** The widest field or precision `format` takes. */
    public const int WIDTH = 1000;
    /** How deep templates (included, embedded, extended) and blocks nest in one render. */
    public const int NESTING = 32;
    /** The loop turns a slot costs the untrusted template that fills it: a hundred slots a render. */
    private const int SLOT_TURNS = 1000;

    private int $depth = 0;
    private int $turns = 0;
    private int $nesting = 0;
    /** How many of the untrusted folders' templates and blocks began rendering, ever: ShopExtension reads whether one took part in a render. */
    private int $nests = 0;
    private int $memory;
    /** The seconds spent in the untrusted folders' templates so far, and when the one rendering now began. */
    private float $spent = 0.0;
    private ?float $since = null;
    /** @var list<int> How deep the untrusted folders' templates nested each time a slot began: what it runs is not theirs. */
    private array $slots = [];
    /** Filters that make one text of all they are handed: handed at most TEXT, counted through every list in it. */
    private const array MAKE_ONE_TEXT = ['json_encode', 'url_encode', 'json_data'];

    public function __construct()
    {
        $this->memory = memory_get_usage();
    }

    public function getFunctions(): array
    {
        return [new TwigFunction(self::PREFIX . 'range', self::range(...))];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter(self::PREFIX . 'number_format', $this->numberFormat(...), ['needs_environment' => true]),
            new TwigFilter(self::PREFIX . 'format', self::format(...)),
            new TwigFilter(self::PREFIX . 'replace', $this->replace(...)),
            new TwigFilter(self::PREFIX . 'join', $this->join(...)),
            new TwigFilter(self::PREFIX . 'batch', self::batch(...)),
            new TwigFilter(self::PREFIX . 'json_encode', $this->jsonEncode(...)),
            new TwigFilter(self::PREFIX . 'split', $this->split(...), ['needs_charset' => true]),
        ];
    }

    /** A render begins; the outermost one starts the count afresh. */
    public function enter(): void
    {
        if ($this->depth++ === 0) {
            $this->turns = 0;
            $this->nesting = 0;
            $this->spent = 0.0;
            $this->since = null;
            $this->slots = [];
            $this->memory = memory_get_usage();
        }
    }

    public function leave(): void
    {
        $this->depth = max(0, $this->depth - 1);
    }

    /** One loop turn, macro call or arrow function call; null, so the generated code can put it before a value with `??`. */
    public function tick(): null
    {
        if (++$this->turns > self::TURNS) {
            throw new TemplateBudgetExceeded(\sprintf('The untrusted template ran more than %d loop turns', self::TURNS));
        }
        $this->clock();

        return $this->memory();
    }

    /** The time, read at every turn, filter, print and `set`: a template with no loop in it is still on the clock. */
    private function clock(): void
    {
        if ($this->spent + ($this->since === null ? 0.0 : microtime(true) - $this->since) > self::SECONDS) {
            throw new TemplateBudgetExceeded(\sprintf('The untrusted template ran longer than %d seconds', (int) self::SECONDS));
        }
    }

    /**
     * What `in` is about to look through: a turn for every thousand items or bytes of it, so a row of searches
     * through one long list is counted as the loop it is, and the clock read. Gives the value back.
     */
    public function searched(mixed $value): mixed
    {
        $size = is_countable($value) ? \count($value) : (\is_string($value) ? \strlen($value) : 0);
        $this->turns += intdiv($size, 1000);

        $this->tick();

        return $value;
    }

    /** The time, read before an `if` is tested: a row of slow tests with no loop around them is on the clock. */
    public function watch(): void
    {
        $this->clock();
    }

    /**
     * What a filter or a function of that name is handed, or what is printed (the name empty): within the time and
     * the memory, a text of at most TEXT, and for the filters that make one text of a whole list, the list at most
     * TEXT through and through. Gives the value back, so the generated code hands it on.
     */
    public function taken(string $by, mixed $value): mixed
    {
        $this->clock();
        $this->memory();
        if (\in_array($by, self::MAKE_ONE_TEXT, true)) {
            $this->fits(self::weight($value, 0));
        } elseif (\is_string($value) || $value instanceof \Stringable) {
            $this->fits(\strlen((string) $value));
        }

        return $value;
    }

    /** After a `set`: what the name holds now is a text of at most TEXT, a captured one too. */
    public function holds(mixed $value): void
    {
        $this->taken('', $value);
    }

    /**
     * The bytes a value comes to as one text, at least: its texts, and 8 for whatever else it holds, through every
     * list in it. It stops counting past TEXT, so a list of lists of lists costs no more to refuse than to read.
     */
    private static function weight(mixed $value, int $before): int
    {
        if (\is_string($value) || $value instanceof \Stringable) {
            return $before + \strlen((string) $value);
        }
        if (!is_iterable($value)) {
            return $before + 8;
        }
        foreach ($value as $key => $item) {
            $before = self::weight($item, $before + (\is_string($key) ? \strlen($key) : 8));
            if ($before > self::TEXT) {
                break;
            }
        }

        return $before;
    }

    public function nests(): int
    {
        return $this->nests;
    }

    /** Whether one of the untrusted folders' templates is rendering now, a slot it reached aside. */
    public function inside(): bool
    {
        return $this->nesting > ($this->slots === [] ? 0 : $this->slots[\count($this->slots) - 1]);
    }

    /**
     * What a slot runs is the shop's and its add-ons', each on a budget of its own: the clock of the
     * template that reached the slot stands still meanwhile.
     *
     * @param \Closure(): string $slot
     */
    public function aside(\Closure $slot): string
    {
        // A slot an untrusted folder's template fills costs it turns: filled in a loop, the others' handlers would run for
        // as long as the loop goes, off its clock.
        if ($this->inside()) {
            $this->turns += self::SLOT_TURNS - 1;
            $this->tick();
        }
        if ($this->since !== null) {
            $this->spent += microtime(true) - $this->since;
            $this->since = null;
        }
        $this->slots[] = $this->nesting;
        try {
            return $slot();
        } finally {
            array_pop($this->slots);
            $this->since = $this->inside() ? microtime(true) : null;
        }
    }

    /** The memory check alone, after a `set`; null, as tick(). */
    public function memory(int $more = 0): null
    {
        if (memory_get_usage() - $this->memory + $more > self::MEMORY) {
            throw new TemplateBudgetExceeded(\sprintf('The untrusted template took more than %d MB', self::MEMORY / 1024 / 1024));
        }

        return null;
    }

    /** A template or block of an untrusted folder's begins rendering inside the others: at most NESTING deep. */
    public function nest(): void
    {
        if ($this->nesting >= self::NESTING) {
            throw new TemplateBudgetExceeded(\sprintf('The untrusted templates and blocks nest more than %d deep', self::NESTING));
        }
        $this->clock();
        ++$this->nesting;
        ++$this->nests;
        $this->since ??= microtime(true);
        $this->memory();
    }

    public function unnest(): void
    {
        $this->nesting = max(0, $this->nesting - 1);
        if (!$this->inside() && $this->since !== null) {
            $this->spent += microtime(true) - $this->since;
            $this->since = null;
        }
        // Read on the way out too: what ran last in a template (a slow test with nothing after it) is on the clock.
        $this->clock();
    }

    /** A text `~` or `replace` is about to make: of at most TEXT bytes, and within the memory left. */
    private function fits(int $bytes): void
    {
        if ($bytes > self::TEXT) {
            throw new TemplateBudgetExceeded(\sprintf('A text an untrusted template holds, joins or hands to a filter is at most %d MB', self::TEXT / 1024 / 1024));
        }
        $this->memory($bytes);
    }

    /** Twig's `~`, refused before it is made when the text would not fit in the memory left. */
    public function concat(mixed $left, mixed $right): string
    {
        $left = self::text($left);
        $right = self::text($right);
        $this->fits(\strlen($left) + \strlen($right));

        return $left . $right;
    }

    /**
     * Twig's replace, refused before it is made when the text would not fit in the memory left: each key may be
     * found as often as it occurs, and each time grow the text by what its replacement adds.
     */
    public function replace(mixed $text, mixed $from): string
    {
        $text = self::text($text);
        if (!is_iterable($from)) {
            throw new RuntimeError(\sprintf('The "replace" filter expects a sequence or a mapping, got "%s".', get_debug_type($from)));
        }
        $grows = 0;
        foreach ($from as $key => $to) {
            $key = self::text($key);
            if ($key !== '') {
                $grows += substr_count($text, $key) * max(0, \strlen(self::text($to)) - \strlen($key));
            }
        }
        $this->fits(\strlen($text) + $grows);

        return CoreExtension::replace($text, $from);
    }

    /** Twig's join, refused before it is made: the parts and the glue between them come to at most TEXT. */
    public function join(mixed $value, mixed $glue = '', mixed $and = null): string
    {
        $glue = self::text($glue);
        $and = $and === null ? null : self::text($and);
        // A text is itself, and anything else that is no list is nothing, as Twig's join has it.
        if (!is_iterable($value)) {
            return \is_scalar($value) ? (string) $value : '';
        }
        $this->fits(self::weight($value, 0) + (is_countable($value) ? \count($value) : iterator_count((static fn() => yield from $value)())) * max(\strlen($glue), \strlen($and ?? '')));

        return CoreExtension::join($value, $glue, $and);
    }

    /**
     * Twig's split, refused before it is made when its pieces would not fit in the memory left: a text of a
     * megabyte split at every character is a million pieces.
     *
     * @return array<mixed>
     */
    public function split(string $charset, mixed $value, mixed $delimiter, mixed $limit = null): array
    {
        $value = self::text($value);
        $delimiter = self::text($delimiter);
        $limit = is_numeric($limit) ? (int) $limit : null;
        $this->fits(\strlen($value));
        $pieces = $delimiter === '' ? intdiv(\strlen($value), max(1, $limit ?? 1)) + 1 : substr_count($value, $delimiter) + 1;
        // What PHP keeps for a piece beside its text.
        $this->memory($pieces * 64);

        return CoreExtension::split($charset, $value, $delimiter, $limit);
    }

    /** As PHP's `.` makes a text of a value. */
    private static function text(mixed $value): string
    {
        return match (true) {
            \is_array($value) => 'Array',
            \is_scalar($value), $value === null, $value instanceof \Stringable => (string) $value,
            default => throw new TemplateBudgetExceeded(\sprintf('A %s is not text', get_debug_type($value))),
        };
    }

    /**
     * PHP's range, as Twig's, of at most RANGE numbers.
     *
     * @return list<mixed>
     */
    public static function range(mixed $start, mixed $end, int|float $step = 1): array
    {
        if (is_numeric($start) && is_numeric($end) && ((float) $step === 0.0 || abs(((float) $end - (float) $start) / (float) $step) >= self::RANGE)) {
            throw new TemplateBudgetExceeded(\sprintf('A range holds at most %d numbers', self::RANGE));
        }
        if (\is_string($start) && \is_string($end) && !is_numeric($start) && !is_numeric($end)) {
            // Letters: `'a'..'z'`, never long.
            return range($start, $end);
        }
        if (!is_numeric($start) || !is_numeric($end)) {
            throw new TemplateBudgetExceeded('A range is of numbers or letters');
        }

        return range(0 + $start, 0 + $end, $step);
    }

    /** Twig's number_format with at most DECIMALS decimals. */
    public function numberFormat(\Twig\Environment $env, mixed $number, ?int $decimal = null, ?string $decimalPoint = null, ?string $thousandSep = null): string
    {
        if ($decimal !== null && ($decimal < 0 || $decimal > self::DECIMALS)) {
            throw new TemplateBudgetExceeded(\sprintf('number_format takes 0 to %d decimals', self::DECIMALS));
        }

        return $env->getExtension(CoreExtension::class)->formatNumber($number, $decimal, $decimalPoint, $thousandSep);
    }

    /**
     * Twig's batch with rows of at most RANGE: the last row is filled up to the size asked for, so a row of a
     * thousand million is that many values of one item.
     *
     * @return array<mixed>
     */
    public static function batch(mixed $items, mixed $size, mixed $fill = null, mixed $preserveKeys = true): array
    {
        $size = is_numeric($size) ? (int) ceil((float) $size) : 0;
        if ($size > self::RANGE) {
            throw new TemplateBudgetExceeded(\sprintf('batch makes rows of at most %d', self::RANGE));
        }

        if ($items instanceof \Traversable) {
            $items = iterator_to_array($items, (bool) $preserveKeys);
        }
        if (!\is_array($items)) {
            throw new RuntimeError(\sprintf('The "batch" filter expects a sequence or a mapping, got "%s".', get_debug_type($items)));
        }

        return CoreExtension::batch($items, $size, $fill, (bool) $preserveKeys);
    }

    /**
     * Twig's json_encode. Printed over lines (the option 128), each value is on a line of its own behind four
     * spaces for every list it is in: what that adds is weighed before the text is made.
     */
    public function jsonEncode(mixed $value, mixed $options = 0): string|false
    {
        $options = is_numeric($options) ? (int) $options : 0;
        if (($options & \JSON_PRETTY_PRINT) !== 0) {
            $this->fits(self::spread($value, 0, 0));
        }

        return json_encode($value, $options);
    }

    /** The bytes a value comes to printed over lines, at least: as weight(), with each value's line and its indent. */
    private static function spread(mixed $value, int $depth, int $before): int
    {
        $before += 4 * $depth + 2;
        if (!is_iterable($value)) {
            return $before + (\is_string($value) || $value instanceof \Stringable ? \strlen((string) $value) : 8);
        }
        foreach ($value as $key => $item) {
            $before = self::spread($item, $depth + 1, $before + (\is_string($key) ? \strlen($key) : 0));
            if ($before > self::TEXT) {
                break;
            }
        }

        return $before;
    }

    /** Twig's format (sprintf) with no field or precision wider than WIDTH. */
    public static function format(mixed $format, mixed ...$values): string
    {
        $format = \is_scalar($format) ? (string) $format : '';
        preg_match_all('/%[^a-zA-Z%]*/', $format, $specs);
        // Every place in the format can be filled with the longest value given, or padded to WIDTH.
        $longest = self::WIDTH;
        foreach ($values as $value) {
            $longest = max($longest, \is_string($value) || $value instanceof \Stringable ? \strlen((string) $value) : 0);
        }
        if (\strlen($format) + \count($specs[0]) * $longest > self::TEXT) {
            throw new TemplateBudgetExceeded(\sprintf('A text an untrusted template holds, joins or hands to a filter is at most %d MB', self::TEXT / 1024 / 1024));
        }
        foreach ($specs[0] as $spec) {
            // PHP reads a `*` as "the width is the next value": a width no format shows and no check here sees.
            if (str_contains($spec, '*')) {
                throw new TemplateBudgetExceeded(\sprintf('format takes its widths written in the format, at most %d: not as *', self::WIDTH));
            }
            preg_match_all('/\d+/', $spec, $numbers);
            foreach ($numbers[0] as $number) {
                if (\strlen($number) > 4 || (int) $number > self::WIDTH) {
                    throw new TemplateBudgetExceeded(\sprintf('format takes fields of at most %d characters', self::WIDTH));
                }
            }
        }

        return CoreExtension::sprintf($format, ...$values);
    }

    public function getNodeVisitors(): array
    {
        return [new TemplateBudgetVisitor()];
    }
}
