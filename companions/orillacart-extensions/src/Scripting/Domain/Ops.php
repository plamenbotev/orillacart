<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Domain;

use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;

/**
 * What the generated PHP does with values: every operator, member read, filter and test of the language is one of
 * these, so a script can do nothing PHP can that the language cannot. Values are null, bool, int, float, string,
 * Money, arrays (lists and maps alike, as PHP has them) and the empty map `{}` (EmptyMap); nothing else reaches a
 * script.
 *
 * Money with a number is money: `price + 1`, `price * 1.2`, `price / 3` are amounts, exact to four decimals and
 * rounded half away from zero; `price == 0` compares the amount. Money divided by money is the number of times one
 * goes into the other.
 *
 * Money a script holds knows its currency where it was told: `money("5", "USD")`, or an amount the host gave in a
 * map with a `currency` (a payment session, an order, a catalog page priced in the shopper's currency). The shop's
 * Money holds an amount only, so the currency is kept beside it, by the Money object (an amount is a new object
 * each time). Amounts in two currencies are never added, subtracted, compared or divided: that is the script's
 * error. An amount of no known currency goes with any, and the result takes the known one.
 */
final class Ops
{
    /** @var \WeakMap<Money, string>|null the currency each amount the script holds is in, where it is known */
    private static ?\WeakMap $currencies = null;

    /** The filters a script may use, Twig's names where Twig has them. */
    public const array FILTERS = [
        'abs', 'amount', 'capitalize', 'column', 'default', 'filter', 'find', 'first', 'group_by', 'intersect', 'join', 'json',
        'keys', 'last', 'length', 'lower', 'map', 'merge', 'number', 'reduce', 'replace', 'reverse', 'round', 'slice', 'sort',
        'sort_by', 'split', 'sum', 'title', 'trim', 'unique', 'upper', 'values', 'without',
    ];
    /** @var array<string, array{int, int}> the arguments each filter takes, at least and at most */
    public const array FILTER_ARGUMENTS = [
        'abs' => [0, 0], 'amount' => [0, 1], 'capitalize' => [0, 0], 'column' => [1, 1], 'default' => [0, 1],
        'filter' => [1, 1], 'find' => [1, 1], 'first' => [0, 0], 'group_by' => [1, 1], 'intersect' => [1, 1], 'join' => [0, 1], 'json' => [0, 0],
        'keys' => [0, 0], 'last' => [0, 0], 'length' => [0, 0], 'lower' => [0, 0], 'map' => [1, 1], 'merge' => [1, 1],
        'number' => [0, 3], 'reduce' => [1, 2], 'replace' => [1, 1], 'reverse' => [0, 0], 'round' => [0, 2],
        'slice' => [1, 2], 'sort' => [0, 1], 'sort_by' => [1, 2], 'split' => [0, 1], 'sum' => [0, 1], 'title' => [0, 0],
        'trim' => [0, 1], 'unique' => [0, 0], 'upper' => [0, 0], 'values' => [0, 0],
        'without' => [1, 1],
    ];
    /** @var array<string, array{int, int}> the arguments each test takes */
    public const array TEST_ARGUMENTS = ['has' => [1, 1]];
    /** About the bytes PHP takes for one short text in a list, past its letters: what a split into pieces costs. */
    private const int PIECE = 48;
    /** The bytes a filter may make when the caller does not say: the shop's ceiling for one run. */
    public const int ROOM = 16 * 1024 * 1024;
    /** How deep a value may nest for `json` and the host: deeper is a script's mistake, or a value built to blow up. */
    public const int DEPTH = 64;
    /** What reading JSON nested as deep as it may takes, whatever its length: the parser's own stack. */
    private const int JSON_NESTING = 65536;
    /** The bytes JSON writes escaped: the control characters, the quote and the backslash. */
    private const string JSON_ESCAPED = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\x0f\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1a\x1b\x1c\x1d\x1e\x1f\"\\";
    /** The decimals `number`, `amount` and `round` take, either way. */
    public const int DECIMALS = 20;
    /** The filters that give a list for a list and a map for a map. */
    private const array KEEP_THEIR_KIND = ['filter', 'intersect', 'map', 'reverse', 'slice', 'sort', 'sort_by', 'unique', 'without'];
    /** The tests a script may use. */
    public const array TESTS = ['defined', 'empty', 'even', 'has', 'iterable', 'list', 'map', 'money', 'null', 'number', 'odd', 'string'];

    /** The currency an amount is in, as a three-letter code; null where nobody said. */
    public static function currencyOf(Money $money): ?string
    {
        return self::$currencies[$money] ?? null;
    }

    /**
     * The amount in that currency: a new amount when it was another's already, so no value the script holds
     * changes its currency.
     */
    public static function inCurrency(Money $money, ?string $currency): Money
    {
        if ($currency === null) {
            return $money;
        }
        if (!Currency::isCode($currency)) {
            throw new ScriptError(\sprintf('"%s" is not a currency code such as EUR', $currency));
        }
        $known = self::currencyOf($money);
        if ($known === $currency) {
            return $money;
        }
        $tagged = $known === null ? $money : Money::fromTenThousandths($money->tenThousandths);
        self::$currencies ??= new \WeakMap();
        self::$currencies[$tagged] = $currency;

        return $tagged;
    }

    /**
     * Notes the currency of the amounts in a value the host gives a script: each amount under a map with a
     * `currency` code is in it (a session's amount and its items', an order's totals and lines). Returns the value.
     */
    public static function withCurrencies(mixed $value, ?string $currency = null, int $depth = 0): mixed
    {
        if ($value instanceof Money) {
            if ($currency === null || self::currencyOf($value) !== null) {
                return $value;
            }
            // An amount of its own, not the one given: money the script made and passed through a function
            // (debug(), error()) is still the script's, and does not change under it.
            $own = clone $value;
            self::$currencies ??= new \WeakMap();
            self::$currencies[$own] = $currency;

            return $own;
        }
        if ($value instanceof NumberedMap) {
            $items = self::withCurrencies($value->items, $currency, $depth);

            return self::$retagged && \is_array($items) ? self::mapOf($items) : $value;
        }
        if (\is_array($value) && $depth < self::DEPTH) {
            self::walked(\count($value));
            $own = $value['currency'] ?? null;
            if (\is_string($own) && Currency::isCode($own)) {
                $currency = $own;
            }
            foreach ($value as $key => $item) {
                if ($item instanceof Money || \is_array($item) || $item instanceof NumberedMap) {
                    $with = self::withCurrencies($item, $currency, $depth + 1);
                    if ($with instanceof Money ? $with !== $item : self::$retagged) {
                        $value[$key] = $with;
                        $changed = true;
                    }
                }
            }
            self::$retagged = $changed ?? false;

            return $value;
        }
        self::$retagged = false;

        return $value;
    }

    /** Whether the list or map withCurrencies() last walked came back changed: its unchanged ones are not copied. */
    private static bool $retagged = false;

    /**
     * The currency a host function is told for an amount: the one written, else the amount's own; the two must agree.
     */
    public static function currencyFor(mixed $amount, mixed $currency): ?string
    {
        $written = $currency === null ? null : strtoupper(self::text($currency));
        $own = $amount instanceof Money ? self::currencyOf($amount) : null;
        if ($written !== null && $own !== null && $written !== $own) {
            throw new ScriptError(\sprintf('The amount is in %s, not %s', $own, $written));
        }

        return $written ?? $own;
    }

    /** The currency two amounts share, or the one of them that has one; two different ones are the script's error. */
    private static function shared(Money $a, Money $b, string $op): ?string
    {
        $first = self::currencyOf($a);
        $second = self::currencyOf($b);
        if ($first !== null && $second !== null && $first !== $second) {
            throw new ScriptError(\sprintf('"%s" cannot take money in %s and money in %s: convert one first', $op, $first, $second));
        }

        return $first ?? $second;
    }

    /** `{}`: the empty map, which JSON writes as an object. */
    public static function emptyMap(): EmptyMap
    {
        return EmptyMap::value();
    }

    /**
     * A map the script made, as the value that stays one: `{}` with no keys, a NumberedMap while its keys are
     * 0, 1, 2…, the array itself otherwise.
     *
     * @param array<mixed> $map
     *
     * @return array<mixed>|EmptyMap|NumberedMap
     */
    public static function mapOf(array $map): array|EmptyMap|NumberedMap
    {
        return $map === [] ? EmptyMap::value() : (array_is_list($map) ? new NumberedMap($map) : $map);
    }

    /** Whether the value is a map: one of keys of its own, `{}`, or one whose keys are 0, 1, 2… */
    public static function isMap(mixed $value): bool
    {
        return $value instanceof EmptyMap || $value instanceof NumberedMap || \is_array($value) && !array_is_list($value);
    }

    /** A list's or a map's items as PHP's array, whichever way the map is kept; anything else as it is. */
    public static function items(mixed $value): mixed
    {
        return $value instanceof EmptyMap ? [] : ($value instanceof NumberedMap ? $value->items : $value);
    }

    public static function truthy(mixed $value): bool
    {
        if ($value instanceof Money) {
            return !$value->isZero();
        }
        if ($value instanceof EmptyMap) {
            return false;
        }

        // A text is false only when it is empty: "0" is a code, a postcode, an answer, and counts as one.
        if (\is_string($value)) {
            return $value !== '';
        }

        return \is_array($value) ? $value !== [] : (bool) $value;
    }

    /** `a.name`, `a[key]`: null when there is no such member, as Twig without strict variables. */
    public static function get(mixed $object, mixed $key): mixed
    {
        // A map under 0, 1, 2… is read by its keys; only a list counts from its end.
        $list = \is_array($object) && array_is_list($object);
        $object = $object instanceof NumberedMap ? $object->items : $object;
        if (\is_array($object)) {
            if (\is_int($key) && $key < 0 && $list) {
                // A list counts from its end as text does: [1, 2, 3][-1] is 3.
                return $object[\count($object) + $key] ?? null;
            }
            if (\is_int($key) || \is_string($key)) {
                return $object[$key] ?? null;
            }
            if (\is_float($key) && $key === floor($key) && abs($key) < PHP_INT_MAX) {
                return $object[(int) $key] ?? null;
            }

            return null;
        }
        if (\is_string($object) && \is_int($key)) {
            // A place the text has not: before its first letter, counted from the end, as after its last.
            $length = mb_strlen($object);
            if ($key < -$length || $key >= $length) {
                return null;
            }

            return mb_substr($object, $key, 1);
        }
        if ($object instanceof Money && \is_string($key)) {
            return match ($key) {
                'amount' => $object->toFixed(),
                'currency' => self::currencyOf($object),
                default => null,
            };
        }

        return null;
    }

    /**
     * `a.b.c = value`: the variable's own list or map is changed where it stands and given back, so a list filled
     * item by item costs its items, not its length each time (a copy is made only of what another variable
     * also holds, as PHP's arrays do). What it cannot do it refuses before it changes anything.
     *
     * @param list<mixed> $path
     *
     * @return array<mixed>|EmptyMap|NumberedMap
     */
    public static function assign(mixed &$root, array $path, mixed $value): array|EmptyMap|NumberedMap
    {
        if (!$root instanceof NumberedMap && !$root instanceof EmptyMap) {
            return self::assigned($root, $path, $value);
        }
        // A map stays a map whatever its keys: its items are taken out (the variable let go of them, so they
        // are changed where they stand), changed as a map's, and kept again as the map they now are.
        $items = self::items($root);
        $was = $root instanceof EmptyMap ? $root : null;
        $root = null;
        try {
            self::assigned($items, $path, $value, false);
        } catch (\Throwable $e) {
            $root = $was ?? self::mapOf(\is_array($items) ? $items : []);

            throw $e;
        }

        return $root = self::mapOf(\is_array($items) ? $items : []);
    }

    /**
     * @param list<mixed> $path
     * @param bool|null   $list whether the root is a list; null when its array tells
     *
     * @return array<mixed>
     */
    private static function assigned(mixed &$root, array $path, mixed $value, ?bool $list = null): array
    {
        if (!\is_array($root)) {
            throw new ScriptError('Only a list or a map takes a member');
        }
        $list ??= array_is_list($root);
        $key = array_shift($path);
        if (!\is_int($key) && !\is_string($key)) {
            throw new ScriptError('A key is a string or a number');
        }
        if ($list && \is_string($key) && (string) (int) $key === $key) {
            $key = (int) $key;
        }
        if ($list && \is_int($key)) {
            // A list stays a list: its places are 0 to its last, counted from the end as reading counts them
            // (list[-1] = x changes the last), and the one after the last, which adds an item.
            $count = \count($root);
            $place = $key < 0 ? $key + $count : $key;
            if ($place < 0 || $place > $count) {
                throw new ScriptError(\sprintf('A list of %d item%s has no place %d: it takes its next item at %d (list[len(list)] = item); for values under numbers of your own, start from a map, {}', $count, $count === 1 ? '' : 's', $key, $count));
            }
            $key = $place;
        }
        if ($path === []) {
            $root[$key] = $value;

            return $root;
        }
        // The member is taken out while it is changed, so it too is changed where it stands; put back as it
        // was when the change is refused further in.
        $had = \array_key_exists($key, $root);
        // A member that is not there is made: a list when its first item goes to place 0, a map otherwise.
        $member = $had ? $root[$key] : (($path[0] ?? null) === 0 ? [] : EmptyMap::value());
        if ($had) {
            $root[$key] = null;
        }
        try {
            self::assign($member, $path, $value);
        } catch (\Throwable $e) {
            if ($had) {
                $root[$key] = $member;
            }

            throw $e;
        }
        $root[$key] = $member;

        return $root;
    }

    /**
     * `a == b`: money equals money or a number of the same amount; 1 equals 1.0; lists and maps are equal when they
     * hold equal values under the same keys (a list in the same order), `{}` and `[]` alike.
     */
    public static function eq(mixed $a, mixed $b): bool
    {
        if ($a instanceof Money || $b instanceof Money) {
            if ($a instanceof Money && $b instanceof Money) {
                $first = self::currencyOf($a);
                $second = self::currencyOf($b);

                return ($first === null || $second === null || $first === $second) && $a->equals($b);
            }
            $number = $a instanceof Money ? $b : $a;
            $money = $a instanceof Money ? $a : $b;

            return (\is_int($number) || \is_float($number)) && self::compareMoney($money, $number) === 0;
        }
        if (\is_int($a) && \is_float($b) || \is_float($a) && \is_int($b)) {
            return (float) $a === (float) $b;
        }
        [$a, $b] = [self::items($a), self::items($b)];
        if (\is_array($a) && \is_array($b)) {
            if (\count($a) !== \count($b)) {
                return false;
            }
            self::walked(\count($a));
            foreach ($a as $key => $item) {
                if (!\array_key_exists($key, $b) || !self::eq($item, $b[$key])) {
                    return false;
                }
            }

            return true;
        }

        if (\is_string($a) && \is_string($b) && \strlen($a) === \strlen($b)) {
            // Two long texts of one length are compared byte by byte: a list of them is a long time.
            self::walked(\strlen($a) >> 10);
        }

        return $a === $b;
    }

    /**
     * The most bytes one search of a text may compare at worst: PHP's search takes up to the text's length times
     * what it looks for (`a…a` searched for `a…ab`), in one call nothing interrupts, so a search that could take
     * more is refused before it starts.
     */
    public const int MOST_SEARCH = 1 << 29;

    /** Stops the run before a search of so many bytes for so many could outlast it (MOST_SEARCH). */
    public static function searchable(int $text, int $sought, string $what): void
    {
        if ($sought > 1 && $text > self::MOST_SEARCH / $sought) {
            throw new BudgetExceeded(\sprintf('%s would look for %d bytes in %d bytes, which may take longer than a script may run: look for less, or in a shorter text', $what, $sought, $text));
        }
    }

    /** For `<`, `>`, `<=`, `>=`: numbers with numbers, strings with strings, money with money or a number. */
    public static function cmp(mixed $a, mixed $b): int
    {
        if ($a instanceof Money && $b instanceof Money) {
            self::shared($a, $b, 'compare');

            return $a->compare($b);
        }
        if ($a instanceof Money && (\is_int($b) || \is_float($b))) {
            return self::compareMoney($a, $b);
        }
        if ($b instanceof Money && (\is_int($a) || \is_float($a))) {
            return -self::compareMoney($b, $a);
        }
        if ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b))) {
            return $a <=> $b;
        }
        if (\is_string($a) && \is_string($b)) {
            return strcmp($a, $b);
        }

        throw new ScriptError(\sprintf('Cannot compare %s with %s', self::kind($a), self::kind($b)));
    }

    /** `a + b`: numbers, or money with money or a number (an amount of money). */
    public static function add(mixed $a, mixed $b): int|float|Money
    {
        if ($a instanceof Money || $b instanceof Money) {
            [$first, $second] = [self::asMoney($a, '+'), self::asMoney($b, '+')];

            return self::inCurrency(self::money(static fn(): Money => $first->add($second)), self::shared($first, $second, '+'));
        }

        [$x, $y] = [self::number($a, '+'), self::number($b, '+')];

        return self::wholeOnly($x, $y, '+', self::finite($x + $y));
    }

    public static function sub(mixed $a, mixed $b): int|float|Money
    {
        if ($a instanceof Money || $b instanceof Money) {
            [$first, $second] = [self::asMoney($a, '-'), self::asMoney($b, '-')];

            return self::inCurrency(self::money(static fn(): Money => $first->subtract($second)), self::shared($first, $second, '-'));
        }

        [$x, $y] = [self::number($a, '-'), self::number($b, '-')];

        return self::wholeOnly($x, $y, '-', self::finite($x - $y));
    }

    public static function mul(mixed $a, mixed $b): int|float|Money
    {
        if ($a instanceof Money && $b instanceof Money) {
            throw new ScriptError('Money times money is no amount: multiply money by a number');
        }
        if ($a instanceof Money) {
            return self::scaled($a, self::number($b, '*'), false);
        }
        if ($b instanceof Money) {
            return self::scaled($b, self::number($a, '*'), false);
        }

        [$x, $y] = [self::number($a, '*'), self::number($b, '*')];

        return self::wholeOnly($x, $y, '*', self::finite($x * $y));
    }

    /** `a / b`: money by a number is money; money by money is how many times one goes into the other. */
    public static function div(mixed $a, mixed $b): int|float|Money
    {
        if ($b instanceof Money && !$a instanceof Money) {
            throw new ScriptError('A number cannot be divided by money: divide money by a number, or by money');
        }
        $divisor = $b instanceof Money ? $b->tenThousandths : self::number($b, '/');
        if ((float) $divisor === 0.0) {
            throw new ScriptError('Division by zero');
        }
        if ($a instanceof Money) {
            if ($b instanceof Money) {
                self::shared($a, $b, '/');

                return self::whole($a->tenThousandths / $divisor);
            }

            return self::scaled($a, $divisor, true);
        }

        return self::whole(self::finite(self::number($a, '/') / $divisor));
    }

    /** `a ** b`: a to the power of b. */
    public static function pow(mixed $a, mixed $b): int|float
    {
        self::noMoney($a, $b, '**');
        $base = self::number($a, '**');
        $exponent = self::number($b, '**');
        if ((float) $base === 0.0 && $exponent < 0) {
            throw new ScriptError('Division by zero');
        }
        $result = $base ** $exponent;
        if (\is_float($result) && is_nan($result)) {
            throw new ScriptError(\sprintf('%s ** %s is not a number', self::text($base), self::text($exponent)));
        }

        return self::wholeOnly($base, $exponent >= 0 ? $exponent : 0.5, '**', self::finite($result));
    }

    /** `a // b`: how many whole times b goes into a, rounded down (-7 // 2 is -4); whole numbers exactly, whatever their size. */
    public static function intdiv(mixed $a, mixed $b): int
    {
        self::noMoney($a, $b, '//');
        $divisor = self::number($b, '//');
        if ((float) $divisor === 0.0) {
            throw new ScriptError('Division by zero');
        }
        $dividend = self::number($a, '//');
        if (\is_int($dividend) && \is_int($divisor)) {
            if ($divisor === -1) {
                $negated = self::neg($dividend);
                \assert(\is_int($negated));

                return $negated;
            }
            $quotient = intdiv($dividend, $divisor);

            return $dividend % $divisor !== 0 && ($dividend < 0) !== ($divisor < 0) ? $quotient - 1 : $quotient;
        }
        $quotient = floor($dividend / $divisor);
        if (!is_finite($quotient) || abs($quotient) >= PHP_INT_MAX) {
            throw new ScriptError('The number is too large');
        }

        return (int) $quotient;
    }

    /** `a % b`: what `//` leaves over, so a == (a // b) * b + a % b: it has the sign of b (-7 % 2 is 1). */
    public static function mod(mixed $a, mixed $b): int|float
    {
        self::noMoney($a, $b, '%');
        $divisor = self::number($b, '%');
        if ((float) $divisor === 0.0) {
            throw new ScriptError('Division by zero');
        }

        $dividend = self::number($a, '%');
        if (\is_int($dividend) && \is_int($divisor)) {
            $rest = $divisor === -1 ? 0 : $dividend % $divisor;

            return $rest !== 0 && ($rest < 0) !== ($divisor < 0) ? $rest + $divisor : $rest;
        }
        $rest = self::finite(fmod($dividend, $divisor));

        return $rest !== 0.0 && ($rest < 0) !== ($divisor < 0) ? $rest + $divisor : $rest;
    }

    /** `%`, `//` and `**` are of numbers: money in them would come out a plain number, its currency and its cents' exactness gone without a word. */
    private static function noMoney(mixed $a, mixed $b, string $operator): void
    {
        if ($a instanceof Money || $b instanceof Money) {
            throw new ScriptError(\sprintf('"%s" takes numbers, not money: money is added, subtracted, multiplied and divided; num(price.amount) is its amount as a number', $operator));
        }
    }

    public static function neg(mixed $a): int|float|Money
    {
        if ($a instanceof Money) {
            return self::inCurrency(Money::zero()->subtract($a), self::currencyOf($a));
        }

        $number = self::number($a, '-');

        return self::wholeOnly($number, 0, '-', self::finite(-$number));
    }

    /** `a ~ b`: strings; numbers and money by their text; null as nothing. */
    public static function concat(mixed $a, mixed $b): string
    {
        $a = self::text($a);
        $b = self::text($b);
        if (\strlen($a) + \strlen($b) > self::LARGE) {
            self::spare($a, $b);
        }

        return $a . $b;
    }

    /** Asked now and then in the middle of a walk through a value: the run's own check of its time and memory. */
    private static ?\Closure $watch = null;
    private static int $walked = 0;

    /**
     * Sets who is asked in the middle of long walks, and gives who was: a run sets its own check as it starts and
     * puts the earlier one back as it ends.
     */
    public static function watched(?\Closure $watch): ?\Closure
    {
        $was = self::$watch;
        self::$watch = $watch;

        return $was;
    }

    /** @var (\Closure(): int)|null says how many bytes the running script's values take at most; null outside a run */
    private static ?\Closure $holding = null;

    /** Sets who says what the run's values take at most, and gives who did: set and put back as watched() is. */
    /**
     * @param (\Closure(): int)|null $holding
     *
     * @return (\Closure(): int)|null
     */
    public static function held(?\Closure $holding): ?\Closure
    {
        $was = self::$holding;
        self::$holding = $holding;

        return $was;
    }

    /**
     * Counts the items a walk through a value passed (comparing, copying, telling apart) and asks the run's check
     * every so many. A list may hold itself twice, and that one twice again: sixty steps make a value of 2^60
     * items that takes no memory, and a walk through it must be able to end.
     */
    public static function walked(int $items): void
    {
        if ((self::$walked += $items + 1) >= 1 << 13) {
            self::$walked = 0;
            if (self::$watch !== null) {
                (self::$watch)();
            }
        }
    }

    /** From so many bytes or items on, a value's work is checked against what the server has left. */
    private const int LARGE = 1 << 18;
    /** The memory left to PHP that a run keeps clear of: running into PHP's own limit ends the whole request. */
    public const int SPARE = 4 * 1024 * 1024;

    /** PHP's memory_limit as last read, and the bytes it says: read again when the setting changes. */
    private static ?string $limitRead = null;
    private static int $limit = PHP_INT_MAX;

    /** The bytes PHP may still take before its memory_limit, which no script's budget may outrun. */
    public static function serverHasLeft(): int
    {
        $written = trim((string) \ini_get('memory_limit'));
        if ($written !== self::$limitRead) {
            self::$limitRead = $written;
            $number = (int) $written;
            self::$limit = $number <= 0 ? PHP_INT_MAX : $number * match (strtolower(substr($written, -1))) {
                'g' => 1024 ** 3,
                'm' => 1024 ** 2,
                'k' => 1024,
                default => 1,
            };
        }

        // What PHP took from the system, not only what is in use: its limit counts the first.
        return self::$limit === PHP_INT_MAX ? PHP_INT_MAX : self::$limit - memory_get_usage(true);
    }

    /**
     * Stops the run before work that may take up to so many bytes while it runs (PHP's own work, made in one call:
     * reading JSON, the groups of a match), when PHP has not that much left beside what it keeps clear. What the
     * work gives is counted against the run's bytes after; this keeps the request alive until then.
     */
    public static function mayTake(int $bytes): void
    {
        $left = self::serverHasLeft();
        if ($left !== PHP_INT_MAX && $bytes > $left - self::SPARE) {
            throw new BudgetExceeded('The server has too little memory left for the script to go on');
        }
    }

    /**
     * Stops the run before work on large values could take PHP past its own memory: a sort, a merge or a join
     * takes a few times what its values hold while it works, and PHP ends the whole request when it has no more.
     * Small values are not looked at, so this costs nothing where there is no risk.
     */
    public static function spare(mixed ...$values): void
    {
        $left = self::serverHasLeft();
        if ($left === PHP_INT_MAX) {
            return;
        }
        $most = intdiv(max(0, $left - self::SPARE), 3);
        // Nothing the script works on is larger than all it holds, which the run knows without a walk: asked on
        // every call and every filter, this must cost nothing where there is room.
        $held = self::$holding !== null ? (self::$holding)() : memory_get_usage();
        if ($held <= $most) {
            return;
        }
        $bytes = 0;
        // A text held in many places is one text: told by its length and its ends, which is enough for a guess
        // that errs towards letting the work begin (the run's own budget still counts what it makes).
        $seen = [];
        foreach ($values as $value) {
            $value = $value instanceof NumberedMap ? $value->items : $value;
            if (\is_string($value) && \strlen($value) > self::LARGE) {
                $bytes += \strlen($value);
            } elseif (\is_array($value) && \count($value) > self::LARGE >> 6) {
                // Walked only as far as it takes to know it is too much: a list holding itself over and over is
                // small in memory and endless to walk.
                $walk = [$value];
                while ($walk !== [] && $bytes <= $most) {
                    $list = array_pop($walk);
                    $bytes += \count($list) * self::PIECE;
                    foreach ($list as $item) {
                        if (\is_string($item)) {
                            $length = \strlen($item);
                            if ($length <= 64) {
                                $bytes += $length;
                            } elseif (!isset($seen[$mark = $length . ':' . substr($item, 0, 16) . substr($item, -16)])) {
                                $seen[$mark] = true;
                                $bytes += $length;
                            }
                        } elseif (\is_array($item)) {
                            $walk[] = $item;
                        } elseif ($item instanceof NumberedMap) {
                            $walk[] = $item->items;
                        }
                    }
                }
            }
        }
        // Nothing the script holds is larger than all PHP holds.
        if (min($bytes, $held) > $most) {
            throw new BudgetExceeded('The server has too little memory left for the script to go on');
        }
    }

    public static function in(mixed $needle, mixed $haystack): bool
    {
        $haystack = self::items($haystack);
        if (\is_array($haystack)) {
            foreach ($haystack as $item) {
                if (self::eq($needle, $item)) {
                    return true;
                }
            }

            return false;
        }
        if (\is_string($haystack)) {
            // Nothing is in no text: null would otherwise be the empty text, which every text holds.
            if ($needle === null) {
                return false;
            }
            $sought = self::text($needle);
            self::searchable(\strlen($haystack), \strlen($sought), '"in"');

            return str_contains($haystack, $sought);
        }

        throw new ScriptError(\sprintf('"in" looks in a list, a map or a string, not %s', self::kind($haystack)));
    }

    public static function startsWith(mixed $a, mixed $b): bool
    {
        return str_starts_with(self::text($a), self::text($b));
    }

    /** `text matches "/pattern/flags"`: whether the regular expression finds something in the text. */
    public static function matches(mixed $text, mixed $pattern): bool
    {
        $subject = self::text($text);

        return self::regex(static fn(string $php): int|false => preg_match($php, $subject), $pattern, $subject, true) === 1;
    }

    /**
     * Runs a PCRE function with the script's pattern, made safe: written as `/pattern/flags` with only the flags
     * i, m, s, x (and u, always on: patterns and texts are UTF-8), and with a ceiling on the work it may do, so a
     * pattern that backtracks without end (`/(a+)+$/`) is the script's error rather than a stalled request.
     *
     * That ceiling counts backtracking, not time: a pattern that looks ahead over a long run of letters from every
     * place in the text (`/(?=(a*)[bc])/`) backtracks little and takes the square of the text's length, in one
     * PCRE call that nothing interrupts (PLAN 1086). So a long text is first tried by halves: the pattern runs on
     * its start, then on twice as much, and each time it is timed; once what the next try would take, at the
     * growth seen so far (at least twice, at most eight times as long for twice the text), is more than the run
     * has left, the run stops there, before the call that would outlast it.
     *
     * @template T
     *
     * @param \Closure(string): T $run
     * @param string              $subject the text it searches, to try first when it is long
     * @param bool                $first   whether it stops at the first match (a search) or goes through the text
     *
     * @return T
     */
    public static function regex(\Closure $run, mixed $pattern, string $subject, bool $first = false): mixed
    {
        $written = self::text($pattern);
        if (preg_match('~^/(.*)/([imsxu]*)$~s', $written, $parts) !== 1 || \strlen($written) > 1000) {
            throw new ScriptError(\sprintf('A pattern is written "/…/" with the flags i, m, s, x, at most 1000 characters, not %s', mb_strimwidth($written, 0, 60, '…')));
        }
        $php = '/' . $parts[1] . '/' . str_replace('u', '', $parts[2]) . 'u';
        $limits = [\ini_get('pcre.backtrack_limit'), \ini_get('pcre.recursion_limit')];
        ini_set('pcre.backtrack_limit', '100000');
        ini_set('pcre.recursion_limit', '10000');
        $warning = null;
        try {
            set_error_handler(static function (int $level, string $message) use (&$warning): bool {
                $warning = preg_replace('/^\w+\(\): /', '', $message);

                return true;
            });
            try {
                if ($warning === null) {
                    self::tried($php, $written, $subject, $first);
                }
                $result = $run($php);
            } finally {
                restore_error_handler();
            }
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limits[0]);
            ini_set('pcre.recursion_limit', (string) $limits[1]);
        }
        if ($warning !== null) {
            throw new ScriptError(\sprintf('%s is not a pattern: %s', $written, $warning));
        }
        $error = preg_last_error();
        if ($error !== PREG_NO_ERROR) {
            throw new ScriptError(\sprintf($error === PREG_BAD_UTF8_ERROR ? 'The text is not UTF-8 for %s' : 'The pattern %s took too long on the text: %s', $written, preg_last_error_msg()));
        }

        return $result;
    }

    /** From so many bytes on, a text is tried by halves before a pattern runs on it whole (Ops::regex). */
    public const int TRIED_FROM = 512;

    /** @var (\Closure(): float)|null says the seconds the running script has left; null outside a run */
    private static ?\Closure $left = null;

    /**
     * Sets who says the seconds the run has left, and gives who did: set and put back as watched() is.
     *
     * @param (\Closure(): float)|null $left
     *
     * @return (\Closure(): float)|null
     */
    public static function timed(?\Closure $left): ?\Closure
    {
        $was = self::$left;
        self::$left = $left;

        return $was;
    }

    /**
     * Tries a pattern on a long text's start, then on twice as much, timing each, and stops the run when the next
     * try (the whole text last) would take longer than it has left. A try that fails (a pattern PCRE refuses, a
     * text that is not UTF-8) ends the tries: the whole call then says why.
     */
    private static function tried(string $php, string $written, string $subject, bool $first): void
    {
        $length = \strlen($subject);
        $left = self::$left;
        if ($left === null || $length <= self::TRIED_FROM) {
            return;
        }
        $before = null;
        for ($size = self::TRIED_FROM; $size < $length; $size *= 2) {
            $start = self::startOf($subject, $size);
            $at = hrtime(true);
            $found = $first ? preg_match($php, $start) : preg_match_all($php, $start);
            $took = (hrtime(true) - $at) / 1e9;
            if ($found === false) {
                return;
            }
            $growth = $before === null || $before <= 0.0 ? 4.0 : max(2.0, min(8.0, $took / $before));
            $next = min($size * 2, $length);
            if ($took * $growth ** log($next / $size, 2) > $left()) {
                throw new BudgetExceeded(\sprintf('The pattern %s would take longer on a text of %d bytes than the script has left', mb_strimwidth($written, 0, 60, '…'), $length));
            }
            $before = $took;
        }
    }

    /** The text's first bytes, at most so many, ending where a character ends. */
    private static function startOf(string $subject, int $bytes): string
    {
        while ($bytes > 0 && (\ord($subject[$bytes]) & 0xC0) === 0x80) {
            --$bytes;
        }

        return substr($subject, 0, $bytes);
    }

    public static function endsWith(mixed $a, mixed $b): bool
    {
        return str_ends_with(self::text($a), self::text($b));
    }

    /**
     * `a..b`: the integers from a to b, either way; at most 10 000 of them.
     *
     * @return list<int>
     */
    public static function range(mixed $a, mixed $b): array
    {
        $from = self::int($a, '..');
        $to = self::int($b, '..');
        if (abs($to - $from) >= 10000) {
            throw new ScriptError('A range holds at most 10 000 numbers');
        }

        return range($from, $to);
    }

    /**
     * What `for` walks: a list or a map; null walks nothing.
     *
     * @param string|null $taker the filter or function that takes it, named in the error instead of `for`
     *
     * @return array<mixed>
     */
    public static function iterable(mixed $value, ?string $taker = null): array
    {
        if ($value === null) {
            return [];
        }
        $value = self::items($value);
        if (!\is_array($value)) {
            throw new ScriptError($taker === null
                ? \sprintf('"for" walks a list or a map, not %s', self::kind($value))
                : \sprintf('"%s" takes a list or a map, not %s', $taker, self::kind($value)));
        }

        return $value;
    }

    /**
     * `f(args)` where f is a value: a function the script made.
     *
     * @param list<mixed> $args
     */
    public static function invoke(mixed $callable, array $args): mixed
    {
        if (!$callable instanceof \Closure) {
            throw new ScriptError(\sprintf('Cannot call %s', self::kind($callable)));
        }
        [$needs, $takes] = self::arity($callable);
        if (\count($args) < $needs || \count($args) > $takes) {
            throw new ScriptError($needs === $takes
                ? \sprintf('The function takes %d argument%s, not %d', $takes, $takes === 1 ? '' : 's', \count($args))
                : \sprintf('The function takes %d to %d arguments, not %d', $needs, $takes, \count($args)));
        }

        return $callable(...$args);
    }

    /**
     * A function a filter calls (`map`, `sort`): with as many of the arguments as it takes, so `map(fn(v) { … })`
     * and `map(fn(v, k) { … })` both work.
     *
     * @param list<mixed> $args
     */
    private static function callback(\Closure $callback, array $args, string $filter): mixed
    {
        [$needs, $takes] = self::arity($callback);
        if ($needs > \count($args)) {
            throw new ScriptError(\sprintf('"%s" gives its function %d argument%s, not %d', $filter, \count($args), \count($args) === 1 ? '' : 's', $needs));
        }

        return $callback(...\array_slice($args, 0, $takes));
    }

    /** @var \WeakMap<\Closure, array{int, int}>|null the functions scripts made, with how many arguments each takes */
    private static ?\WeakMap $made = null;

    /**
     * A function a script made (the Engine's): it takes its arguments as a list, so how many it takes, at least and
     * at most, is kept beside it for invoke() and the filters that call it.
     */
    public static function made(\Closure $function, int $least, int $most): \Closure
    {
        self::$made ??= new \WeakMap();
        self::$made[$function] = [$least, $most];

        return $function;
    }

    /**
     * How many arguments a function takes, at least and at most: a script's as it was made, the host's own as PHP
     * declares them.
     *
     * @return array{int, int}
     */
    private static function arity(\Closure $function): array
    {
        if (self::$made !== null && isset(self::$made[$function])) {
            return self::$made[$function];
        }
        $reflection = new \ReflectionFunction($function);

        return [$reflection->getNumberOfRequiredParameters(), $reflection->isVariadic() ? \PHP_INT_MAX : $reflection->getNumberOfParameters()];
    }

    /**
     * What a function `sort` was given answered, as an order: below zero, zero or above, however small the
     * difference (0.2 - 0.5 is before, not equal). A boolean is no order: a < b says nothing of which is after.
     */
    private static function order(mixed $answer): int
    {
        if ($answer instanceof Money) {
            return $answer->isNegative() ? -1 : ($answer->isZero() ? 0 : 1);
        }
        if (!\is_int($answer) && !\is_float($answer)) {
            throw new ScriptError(\sprintf('"sort" takes a function that answers a number, negative when the first goes before, zero when they are equal, positive when it goes after (as a - b), not %s', self::kind($answer)));
        }

        return $answer <=> 0;
    }

    /** The function a filter was given, or the script's error. */
    private static function fn(mixed $callback, string $filter): \Closure
    {
        return $callback instanceof \Closure ? $callback : throw new ScriptError(\sprintf('"%s" takes a function', $filter));
    }

    /** What an item is grouped or sorted by: its value of a key, or what a function gives for it. */
    private static function by(mixed $by, mixed $item, string $filter): mixed
    {
        if ($by instanceof \Closure) {
            return self::callback($by, [$item], $filter);
        }
        if (\is_string($by) || \is_int($by)) {
            return self::get($item, $by);
        }

        throw new ScriptError(\sprintf('"%s" takes a key or a function', $filter));
    }

    /** A text that is the same for equal values: 1 and 1.0 alike, money by amount and currency, lists and maps deeply. */
    private static function identity(mixed $value, int $depth = 0): string
    {
        if ($value instanceof Money) {
            return 'm' . $value->tenThousandths . ':' . (self::currencyOf($value) ?? '');
        }
        if (\is_float($value)) {
            // A decimal by every digit it has, as == compares it: 0.1 + 0.2 is not 0.3 here either.
            return $value === floor($value) && abs($value) < PHP_INT_MAX ? 'int:' . (int) $value : 'float:' . \sprintf('%.17g', $value);
        }
        $value = self::items($value);
        if (\is_array($value)) {
            if ($depth >= self::DEPTH) {
                throw new ScriptError(\sprintf('A value nested more than %d levels deep cannot be told from another', self::DEPTH));
            }
            $items = $value;
            self::walked(\count($items));
            if (!array_is_list($items)) {
                ksort($items);
            }

            return (array_is_list($items) ? 'l' : 'h') . serialize(array_map(static fn(mixed $item): string => self::identity($item, $depth + 1), $items));
        }
        if (\is_string($value)) {
            // A long text is read through to tell it apart: time, as a walk through a list is.
            self::walked(\strlen($value) >> 10);
        }

        return get_debug_type($value) . ':' . self::text($value);
    }

    /** A map's key from an expression: a string or a whole number. */
    public static function key(mixed $value): int|string
    {
        if (\is_int($value) || \is_string($value)) {
            return $value;
        }
        if (\is_float($value) && $value === floor($value) && abs($value) < PHP_INT_MAX) {
            return (int) $value;
        }

        throw new ScriptError(\is_float($value) ? \sprintf('A key is a string or a whole number, not %s', self::text($value)) : \sprintf('A key is a string or a number, not %s', self::kind($value)));
    }

    /** `fail x`: x an error value from unavailable(), refused() or error(), or a message. */
    /** `assert test, message`: a failure of kind `assertion`, naming the line, when the test is false. */
    public static function assert(mixed $test, mixed $message, int $line): void
    {
        if (!self::truthy($test)) {
            throw new ScriptFailure(ScriptFailure::ASSERTION, $message === null ? \sprintf('Assertion failed at line %d', $line) : self::text($message), ['line' => $line]);
        }
    }

    public static function failure(mixed $value): ScriptFailure
    {
        if (\is_array($value) && \is_string($value['kind'] ?? null) && \is_string($value['message'] ?? null)) {
            return new ScriptFailure($value['kind'], $value['message'], $value['data'] ?? null);
        }

        return new ScriptFailure(ScriptFailure::ERROR, self::text($value));
    }

    /**
     * A filter. What it would make is predicted first where it can grow past its input (`json`, `join`, `split`,
     * `reverse`, `replace`, `number`), so a run out of room stops before the memory is spent, not after.
     *
     * @param list<mixed> $args
     * @param int         $room the bytes the run may still make
     */
    public static function filter(string $name, mixed $value, array $args, int $room = self::ROOM): mixed
    {
        self::spare($value, ...$args);
        $map = self::isMap($value);
        $result = self::filtered($name, $name === 'json' || $name === 'default' ? $value : self::items($value), $args, $room, $map);

        // What is left of a map is still a map, whatever keys it has left: {} with none, never a list.
        return $map && \is_array($result) && \in_array($name, self::KEEP_THEIR_KIND, true) ? self::mapOf($result) : $result;
    }

    /**
     * @param list<mixed> $args
     */
    private static function filtered(string $name, mixed $value, array $args, int $room, bool $map): mixed
    {
        switch ($name) {
            case 'abs':
                if ($value instanceof Money) {
                    return $value->isNegative() ? self::neg($value) : $value;
                }
                $number = self::number($value, 'abs');

                return self::wholeOnly($number, 0, 'abs', self::finite(abs($number)));
            case 'capitalize':
                return mb_strtoupper(mb_substr(self::text($value), 0, 1)) . mb_strtolower(mb_substr(self::text($value), 1));
            case 'default':
                // As Twig: only what is empty takes the default; 0 and money(0) are values.
                return self::test('empty', $value, []) ? ($args[0] ?? '') : $value;
            case 'first':
                return \is_array($value) ? ($value === [] ? null : $value[array_key_first($value)]) : mb_substr(self::text($value), 0, 1);
            case 'join':
                $separator = self::text($args[0] ?? '');
                $items = self::iterable($value, $name);
                self::fits(max(0, \count($items) - 1) * \strlen($separator), $room);
                $size = 0;
                $texts = [];
                foreach ($items as $item) {
                    $texts[] = $text = self::text($item);
                    self::fits($size += \strlen($text), $room);
                }

                return implode($separator, $texts);
            case 'json':
                return self::json($value, $room);
            case 'keys':
                return array_keys(self::iterable($value, $name));
            case 'last':
                return \is_array($value) ? ($value === [] ? null : $value[array_key_last($value)]) : mb_substr(self::text($value), -1);
            case 'length':
                return \is_array($value) ? \count($value) : mb_strlen(self::text($value));
            case 'lower':
                return mb_strtolower(self::text($value));
            case 'map':
                $callback = $args[0] ?? null;
                if (!$callback instanceof \Closure) {
                    throw new ScriptError('"map" takes a function');
                }

                $mapped = [];
                foreach (self::iterable($value, $name) as $key => $item) {
                    $mapped[$key] = self::callback($callback, [$item, $key], 'map');
                }

                return $mapped;
            case 'merge':
                // Lists are joined; a map takes the other's keys, its own replaced, numbers as keys kept (ids).
                $with = $args[0] ?? [];
                $first = self::iterable($value, $name);
                $second = self::iterable($with, $name);
                if (!$map && !self::isMap($with)) {
                    return array_merge($first, $second);
                }

                return self::mapOf(array_replace($first, $second));
            case 'number':
                $number = self::number($value, 'number');
                $decimals = self::decimals($args[0] ?? 0, 'number', 0);
                [$point, $thousands] = [self::text($args[1] ?? '.'), self::text($args[2] ?? ',')];
                // The separators are the script's and may be long: a thousands one goes between every three digits.
                $digits = \strlen(number_format(abs($number), 0, '', ''));
                self::fits(($number < 0 ? 1 : 0) + $digits + intdiv(max(0, $digits - 1), 3) * \strlen($thousands) + ($decimals > 0 ? \strlen($point) + $decimals : 0), $room);

                return number_format($number, $decimals, $point, $thousands);
            case 'amount':
                // Money (or a number) as decimal text for an API or a form: "1450.00", no thousands separator.
                if ($value instanceof Money) {
                    // Exact: the amount rounded as the shop rounds, never through a float.
                    $decimals = self::decimals($args[0] ?? 2, 'amount', 0, Money::DECIMALS);

                    return self::money(static fn(): Money => $value->rounded($decimals))->format($decimals);
                }

                return number_format(self::number($value, 'amount'), self::decimals($args[0] ?? 2, 'amount', 0), '.', '');
            case 'replace':
                $text = self::text($value);
                $pairs = $args[0] ?? [];
                if (!\is_array($pairs) && !self::isMap($pairs)) {
                    throw new ScriptError(\sprintf('"replace" takes a map of what to replace with what, as {"a": "b"}, not %s', self::kind($pairs)));
                }
                $pairs = self::iterable($pairs);
                $pairs = array_combine(array_map(strval(...), array_keys($pairs)), array_map(self::text(...), $pairs));
                // PHP tries every length of what to replace at each place in the text.
                self::searchable(\strlen($text), array_sum(array_unique(array_map(strlen(...), array_keys($pairs)))), '"replace"');
                // Each match is replaced once, so the text plus every match's replacement bounds what it makes.
                $size = \strlen($text);
                foreach ($pairs as $from => $to) {
                    // A list's places are numbers again as keys: "0" and "1" are the texts replaced.
                    $from = (string) $from;
                    if ($from === '') {
                        // Nothing to look for: PHP would warn of it and go on.
                        unset($pairs[$from]);
                        continue;
                    }
                    // Each pair is a pass over the text: a long text and many pairs are a long time.
                    self::walked(\strlen($text) >> 10);
                    if (\strlen($to) > \strlen($from)) {
                        self::fits($size += substr_count($text, $from) * (\strlen($to) - \strlen($from)), $room);
                    }
                }

                return strtr($text, $pairs);
            case 'reverse':
                if (\is_array($value)) {
                    return array_reverse($value, $map);
                }
                $text = self::text($value);
                self::fits(2 * \strlen($text), $room);
                // A stretch at a time: a list of every letter of a long text would take many times the text.
                $reversed = '';
                foreach (array_reverse(mb_str_split($text, 4096)) as $stretch) {
                    $reversed .= implode('', array_reverse(mb_str_split($stretch)));
                }

                return $reversed;
            case 'round':
                // As Twig: round(precision, "common"|"ceil"|"floor").
                $method = self::text($args[1] ?? 'common');
                if (!\in_array($method, ['common', 'ceil', 'floor'], true)) {
                    throw new ScriptError(\sprintf('"round" rounds "common", "ceil" or "floor", not "%s"', $method));
                }
                if ($value instanceof Money) {
                    return self::roundMoney($value, self::decimals($args[0] ?? 0, 'round', 0, Money::DECIMALS), $method);
                }
                $precision = self::decimals($args[0] ?? 0, 'round', -self::DECIMALS);
                $number = self::number($value, 'round');
                if (\is_int($number) && $precision >= 0) {
                    // A whole number is at every decimal place already, and stays whole.
                    return $number;
                }
                if ($method === 'common') {
                    return $precision <= 0 ? self::whole(self::finite(round($number, $precision))) : round($number, $precision);
                }
                $factor = 10 ** $precision;
                $scaled = $number * $factor;
                // 0.07 * 100 is 7.000000000000001 to a computer: what is a whole number but for the last digit
                // a decimal can hold is that whole number, and is not rounded up or down from it.
                $near = round($scaled);
                $rounded = self::finite((abs($scaled - $near) <= abs($scaled) * 1e-14 ? $near : ($method === 'ceil' ? ceil($scaled) : floor($scaled))) / $factor);

                return $precision <= 0 ? self::whole($rounded) : $rounded;
            case 'slice':
                $start = self::place(self::int($args[0] ?? 0, 'slice'));
                $length = isset($args[1]) ? self::place(self::int($args[1], 'slice')) : null;

                return \is_array($value) ? \array_slice($value, $start, $length, $map) : mb_substr(self::text($value), $start, $length);
            case 'sort':
                $sorted = self::iterable($value, $name);
                $callback = $args[0] ?? null;
                if ($callback instanceof \Closure) {
                    uasort($sorted, static fn(mixed $a, mixed $b): int => self::order(self::callback($callback, [$a, $b], 'sort')));
                } elseif ($callback !== null) {
                    // A key or a direction given here was passed over, and the list came back in its own order.
                    throw new ScriptError(\sprintf('"sort" takes a function of two items, and was given %s: sort(fn(a, b) { return a.price - b.price }), or sort_by("price") to sort by a key', self::kind($callback)));
                } else {
                    uasort($sorted, static function (mixed $a, mixed $b): int {
                        self::walked(1);

                        return self::cmp($a, $b);
                    });
                }

                return $map ? $sorted : array_values($sorted);
            case 'split':
                $by = self::text($args[0] ?? '');
                $text = self::text($value);
                self::searchable(\strlen($text), \strlen($by), '"split"');
                self::fits(($by === '' ? mb_strlen($text) : substr_count($text, $by) + 1) * self::PIECE + \strlen($text), $room);

                return $by === '' ? mb_str_split($text) : explode($by, $text);
            case 'title':
                return mb_convert_case(self::text($value), MB_CASE_TITLE);
            case 'trim':
                // By characters, not bytes: trimming "é" never leaves half of one.
                return isset($args[0]) ? mb_trim(self::text($value), self::text($args[0])) : trim(self::text($value), " \n\r\t\v\0");
            case 'upper':
                return mb_strtoupper(self::text($value));
            case 'values':
                return array_values(self::iterable($value, $name));
            case 'filter':
                // The items the function says yes to: fn(value, key). A list stays a list.
                $kept = [];
                $test = self::fn($args[0] ?? null, 'filter');
                foreach (self::iterable($value, $name) as $key => $item) {
                    if (self::truthy(self::callback($test, [$item, $key], 'filter'))) {
                        $kept[$key] = $item;
                    }
                }

                return $map ? $kept : array_values($kept);
            case 'find':
                // The first item the function says yes to, or null.
                $test = self::fn($args[0] ?? null, 'find');
                foreach (self::iterable($value, $name) as $key => $item) {
                    if (self::truthy(self::callback($test, [$item, $key], 'find'))) {
                        return $item;
                    }
                }

                return null;
            case 'reduce':
                // fn(carry, value, key) over the items, from the initial value, or from the first item when none is given.
                $items = self::iterable($value, $name);
                $join = self::fn($args[0] ?? null, 'reduce');
                $carry = $args[1] ?? null;
                if (\count($args) < 2 && $items !== []) {
                    // No start given: the first item is the start, and the function joins the rest to it.
                    $first = array_key_first($items);
                    $carry = $items[$first];
                    unset($items[$first]);
                }
                foreach ($items as $key => $item) {
                    $carry = self::callback($join, [$carry, $item, $key], 'reduce');
                }

                return $carry;
            case 'sum':
                // Numbers, or money in one currency; of a key of each item when one is named.
                $total = 0;
                foreach (self::iterable($value, $name) as $item) {
                    $total = self::add($total, isset($args[0]) ? self::get($item, $args[0]) ?? 0 : $item ?? 0);
                }

                return $total;
            case 'column':
                // Each item's value of the key (null where it has none), as a list.
                return array_values(array_map(static fn(mixed $item): mixed => self::get($item, $args[0] ?? null), self::iterable($value, $name)));
            case 'unique':
                // The items once each, the first of equal ones kept: 1 and 1.0 are one, money by amount and currency.
                $seen = [];
                $unique = [];
                foreach (self::iterable($value, $name) as $key => $item) {
                    $identity = self::identity($item);
                    if (!isset($seen[$identity])) {
                        $seen[$identity] = true;
                        $unique[$key] = $item;
                    }
                }

                return $map ? $unique : array_values($unique);
            case 'intersect':
            case 'without':
                // The items that are (intersect) or are not (without) among the other's, equal as `unique` tells
                // them. The other's are looked up by their identity, so the work grows with the two lengths added,
                // not multiplied.
                $other = $args[0] ?? null;
                if (!\is_array($other) && !self::isMap($other)) {
                    throw new ScriptError(\sprintf('"%s" takes a list or a map, not %s', $name, self::kind($other)));
                }
                $among = [];
                foreach (self::iterable($other) as $item) {
                    $among[self::identity($item)] = true;
                }
                $kept = [];
                foreach (self::iterable($value, $name) as $key => $item) {
                    if (isset($among[self::identity($item)]) === ($name === 'intersect')) {
                        $kept[$key] = $item;
                    }
                }

                return $map ? $kept : array_values($kept);
            case 'group_by':
                // A map from each key (an item's value of it, or what fn(item) gives) to the list of its items.
                $by = $args[0] ?? null;
                $groups = [];
                foreach (self::iterable($value, $name) as $item) {
                    $group = self::key(self::by($by, $item, 'group_by') ?? '');
                    $groups[$group][] = $item;
                }

                return self::mapOf($groups);
            case 'sort_by':
                // By an item's value of a key, or what fn(item) gives; "desc" the other way. Equal ones keep their order.
                $direction = self::text($args[1] ?? 'asc');
                if ($direction !== 'asc' && $direction !== 'desc') {
                    throw new ScriptError(\sprintf('"sort_by" sorts "asc" or "desc", not "%s"', $direction));
                }
                $items = self::iterable($value, $name);
                $keys = [];
                foreach ($items as $key => $item) {
                    $keys[$key] = self::by($args[0] ?? null, $item, 'sort_by');
                }
                $order = array_keys($items);
                $position = array_flip($order);
                usort($order, static function (int|string $a, int|string $b) use ($keys, $position, $direction): int {
                    // Items without the key go last, whichever way.
                    if ($keys[$a] === null || $keys[$b] === null) {
                        $nulls = ($keys[$a] === null) <=> ($keys[$b] === null);

                        return $nulls !== 0 ? $nulls : $position[$a] <=> $position[$b];
                    }
                    self::walked(1);
                    $compared = self::cmp($keys[$a], $keys[$b]);

                    $compared = $direction === 'desc' ? -$compared : $compared;

                    return $compared !== 0 ? $compared : $position[$a] <=> $position[$b];
                });
                $sorted = [];
                foreach ($order as $key) {
                    $sorted[$key] = $items[$key];
                }

                return $map ? $sorted : array_values($sorted);
        }

        throw new ScriptError(\sprintf('Unknown filter "%s"', $name));
    }

    /**
     * @param list<mixed> $args
     */
    public static function test(string $name, mixed $value, array $args): bool
    {
        return match ($name) {
            'defined' => $value !== null,
            // As Twig: null, "", false, an empty list or map; not 0, not money(0).
            'empty' => $value === null || $value === '' || $value === false || $value === [] || $value instanceof EmptyMap,
            'even' => self::rest($value, 'even') === 0.0,
            // `map is has("key")`: whether a map (or a list, by index) holds the key, even when its value is null.
            'has' => \is_array($value) && \array_key_exists(self::key($args[0] ?? null), $value),
            'odd' => self::rest($value, 'odd') === 1.0,
            'iterable' => \is_array($value) || self::isMap($value),
            'list' => \is_array($value) && array_is_list($value),
            'map' => self::isMap($value),
            'money' => $value instanceof Money,
            'null' => $value === null,
            'number' => \is_int($value) || \is_float($value),
            'string' => \is_string($value),
            default => throw new ScriptError(\sprintf('Unknown test "%s"', $name)),
        };
    }

    /** A value as text: for `~`, messages and keys. */
    public static function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (\is_float($value)) {
            return self::decimal($value);
        }
        if (\is_int($value) || \is_string($value)) {
            return (string) $value;
        }
        if ($value instanceof Money) {
            return $value->toFixed();
        }

        throw new ScriptError(\sprintf('Cannot make text of %s', self::kind($value)));
    }

    /**
     * A decimal as text: the fewest digits that read back as the same number (0.1 is "0.1", 0.1 + 0.2 is
     * "0.30000000000000004", 5.0 is "5"), as JSON writes it, on every server: PHP's own text of a decimal follows
     * a setting of the server (`precision`), and a script must not.
     */
    private static function decimal(float $value): string
    {
        if (!is_finite($value)) {
            return (string) $value;
        }
        $text = '0';
        foreach ([15, 16, 17] as $digits) {
            // H is G without the server's locale: a point, never a comma.
            $text = \sprintf("%.{$digits}H", $value);
            if ((float) $text === $value) {
                break;
            }
        }

        return $text === '-0' ? '0' : $text;
    }

    /**
     * A value as JSON takes it: money as its amount's text, closures refused. Its size is counted first, as the
     * run counts bytes, since a list holding itself twice over is small until it is copied out.
     *
     * @param int $room the bytes the copy may take
     */
    public static function plain(mixed $value, int $room = self::ROOM): mixed
    {
        $size = 0;
        self::measure($value, $room, $size, 0);

        return self::copy($value);
    }

    /**
     * A value kept for a later run (a job's payload, a cached value): plain data in which money stays money, with
     * its currency, as `{"$money": "5.0000", "currency": "EUR"}`, which unpack() turns back.
     */
    public static function pack(mixed $value, int $room = self::ROOM): mixed
    {
        $size = 0;
        self::measure($value, $room, $size, 0);

        return self::packed($value);
    }

    private static function packed(mixed $value): mixed
    {
        if ($value instanceof Money) {
            return ['$money' => $value->toFixed(), 'currency' => self::currencyOf($value)];
        }
        if ($value instanceof EmptyMap || $value instanceof NumberedMap) {
            // Kept as a map: what is read back is {} or a map under 0, 1, 2…, not a list.
            return ['$map' => array_map(self::packed(...), self::iterable($value))];
        }
        if (\is_array($value)) {
            self::walked(\count($value));
            $packed = array_map(self::packed(...), $value);

            // A map of the script's own that reads as one of pack()'s marks is kept escaped, to come back as it was.
            return self::marked($value) ? ['$esc' => $packed] : $packed;
        }

        return self::copy($value);
    }

    /**
     * Whether a map's keys are those of a mark pack() writes: money, a numbered map, an escaped map.
     *
     * @param array<mixed> $value
     */
    private static function marked(array $value): bool
    {
        $keys = array_keys($value);

        return $keys === ['$map'] || $keys === ['$esc'] || \array_key_exists('$money', $value) && array_diff($keys, ['$money', 'currency']) === [];
    }

    /** What pack() kept, as the script had it: money again money, in its currency. */
    public static function unpack(mixed $value, int $depth = 0): mixed
    {
        if (!\is_array($value) || $depth > self::DEPTH) {
            return $value;
        }
        if (array_keys($value) === ['$esc'] && \is_array($value['$esc'])) {
            self::walked(\count($value['$esc']));

            return array_map(static fn(mixed $item): mixed => self::unpack($item, $depth + 1), $value['$esc']);
        }
        if (isset($value['$money']) && \is_string($value['$money']) && array_diff(array_keys($value), ['$money', 'currency']) === []) {
            try {
                $money = Money::of($value['$money']);
            } catch (RuleViolation) {
                return $value;
            }

            try {
                return \is_string($value['currency'] ?? null) ? self::inCurrency($money, $value['currency']) : $money;
            } catch (ScriptError) {
                // Not a currency: kept data that was never money comes back as it was kept.
                return $value;
            }
        }

        self::walked(\count($value));
        $items = array_map(static fn(mixed $item): mixed => self::unpack($item, $depth + 1), $value);

        return array_keys($items) === ['$map'] && \is_array($items['$map']) ? self::mapOf($items['$map']) : $items;
    }

    /**
     * A value as JSON text: `{}` an object, text that is not UTF-8 written with U+FFFD where it breaks (a byte
     * string from a provider), so writing JSON never fails on what a script holds.
     */
    public static function json(mixed $value, int $room = self::ROOM): string
    {
        // A decimal by the fewest digits that read back the same, whatever the server's setting says.
        $precision = ini_set('serialize_precision', '-1');
        try {
            // The text JSON writes is longer than the value: quotes, keys, and escapes (a control character takes
            // six bytes): counted before it is written, so it is never made past the room.
            $size = 0;
            self::measure($value, $room, $size, 0);
            $length = 0;
            self::jsonLength($value, $room, $length, 0);

            return (string) json_encode(self::plain($value, $room), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ScriptError('Cannot write JSON: ' . $e->getMessage());
        } finally {
            if (\is_string($precision)) {
                ini_set('serialize_precision', $precision);
            }
        }
    }

    /**
     * Stops the run when the value, written as JSON, could take more than the room: checked before what is handed
     * on to be written so (a route's answer) is made, by a walk that writes nothing.
     */
    public static function jsonFits(mixed $value, int $room): void
    {
        $length = 0;
        self::jsonLength($value, $room, $length, 0);
    }

    /**
     * Whether the value, written as JSON, certainly takes more than $most bytes, found by a walk that writes
     * nothing and stops a little past what could still fit (a number may be counted 33 times what it writes). A
     * value kept with a cap (a cached value, a job's payload, a record's field) is refused so before it is written,
     * whatever its size (PLAN 1161); false says only that writing it is cheap, and the caller measures what it wrote.
     */
    public static function jsonOver(mixed $value, int $most): bool
    {
        $ceiling = 33 * $most + 64;
        $length = 0;
        try {
            self::jsonLength($value, $ceiling, $length, 0);
        } catch (BudgetExceeded $e) {
            if ($length <= $ceiling) {
                // Too deep, not too long: the run's own limit.
                throw $e;
            }

            return true;
        }

        return false;
    }

    /**
     * Adds the most bytes the value takes as JSON to the length, and stops at the room or the depth, walking no
     * further than the room: a text its quotes and escapes (six bytes for a control character, three for a byte
     * that is no UTF-8), a key the same with its colon, a number or another value at most 32, each item a comma.
     */
    private static function jsonLength(mixed $value, int $room, int &$length, int $depth): void
    {
        if ($value instanceof NumberedMap) {
            $value = $value->items;
        }
        if (\is_string($value)) {
            self::fits($length += self::jsonTextLength($value), $room);
        } elseif (\is_array($value)) {
            if ($depth >= self::DEPTH) {
                throw new BudgetExceeded(\sprintf('A value nests deeper than %d levels', self::DEPTH));
            }
            self::fits($length += 2 + \count($value), $room);
            self::walked(\count($value));
            foreach ($value as $key => $item) {
                if (\is_string($key)) {
                    self::fits($length += 1 + self::jsonTextLength($key), $room);
                }
                self::jsonLength($item, $room, $length, $depth + 1);
            }
        } else {
            self::fits($length += 32, $room);
        }
    }

    /** The most bytes a text takes as a JSON string: its quotes, and each escape the encoder may write. */
    private static function jsonTextLength(string $text): int
    {
        $length = \strlen($text);
        if (strcspn($text, self::JSON_ESCAPED) === $length && ($length < 128 ? preg_match('//u', $text) === 1 : mb_check_encoding($text, 'UTF-8'))) {
            return 2 + $length;
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            // Each byte that breaks it may be written as U+FFFD, and a control character as six.
            return 2 + 6 * $length;
        }

        return 2 + $length + 5 * (int) preg_match_all('/[\x00-\x1f]/', $text) + substr_count($text, '"') + substr_count($text, '\\');
    }

    /**
     * What a host function is given: the value as the script has it, but `{}` as an empty array at the top, where
     * a host reads arguments as arrays. Inside a value, `{}` stays itself, so JSON the host writes keeps it.
     */
    public static function argument(mixed $value): mixed
    {
        return self::items($value);
    }

    /**
     * The value JSON text holds, `{}` as the empty map.
     */
    public static function fromJson(string $text): mixed
    {
        // PHP reads JSON in one call that takes many times the text while it works (a list of `[1]` about a hundred
        // and twenty times): what it may take, from what the text holds, is asked of the server first.
        self::mayTake(self::JSON_NESTING + \strlen($text) + 1024 * substr_count($text, '{') + 512 * substr_count($text, '[') + 64 * (substr_count($text, ',') + substr_count($text, ':')) + 48 * substr_count($text, '"'));
        self::fewMembers($text);
        try {
            return self::maps(json_decode($text, false, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING));
        } catch (\JsonException $e) {
            throw new ScriptError('Not JSON: ' . $e->getMessage());
        }
    }

    /** The most members a JSON object a script reads may have (Ops::fewMembers). */
    public const int MOST_MEMBERS = 10_000;

    /**
     * Refuses JSON with an object of more than MOST_MEMBERS members before PHP reads it: names made to share one
     * hash make each member cost as many as came before it, in one call nothing interrupts. Only a text with that
     * many `:` at all is looked through, by its marks alone (`{`, `[`, `:`, `]`, `}`), the strings left out.
     */
    private static function fewMembers(string $text): void
    {
        if (substr_count($text, ':') <= self::MOST_MEMBERS) {
            return;
        }
        $marks = preg_replace(['/"(?:[^"\\\\]++|\\\\.)*+"/s', '/[^{}\[\]:]++/'], '', $text);
        if (!\is_string($marks)) {
            // Not text PCRE can read: json_decode says what is wrong with it.
            return;
        }
        $members = [];
        $length = \strlen($marks);
        for ($at = 0; $at < $length; ++$at) {
            $mark = $marks[$at];
            if ($mark === '{' || $mark === '[') {
                $members[] = 0;
            } elseif ($mark === '}' || $mark === ']') {
                array_pop($members);
            } elseif ($members !== [] && ++$members[array_key_last($members)] > self::MOST_MEMBERS) {
                throw new ScriptError(\sprintf('Not JSON a script can read: an object in it has more than %d members', self::MOST_MEMBERS));
            }
        }
    }

    private static function maps(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $map = [];
            foreach (get_object_vars($value) as $key => $item) {
                $map[$key] = self::maps($item);
            }

            return self::mapOf($map);
        }

        if (\is_float($value) && !is_finite($value)) {
            // 1e999 is JSON, and no number a script can work with.
            throw new ScriptError('Not JSON a script can read: a number in it is too large');
        }

        return \is_array($value) ? array_map(self::maps(...), $value) : $value;
    }

    /**
     * Adds a value's bytes to the size, as the run counts them (a string its length, a list 16 per item), and
     * stops at the room or the depth; it walks no further than the room, however large the value would be.
     */
    private static function measure(mixed $value, int $room, int &$size, int $depth): void
    {
        $value = $value instanceof NumberedMap ? $value->items : $value;
        if (\is_string($value)) {
            self::fits($size += \strlen($value), $room);
        } elseif (\is_array($value)) {
            if ($depth >= self::DEPTH) {
                throw new BudgetExceeded(\sprintf('A value nests deeper than %d levels', self::DEPTH));
            }
            self::fits($size += \count($value) * 16, $room);
            foreach ($value as $item) {
                self::measure($item, $room, $size, $depth + 1);
            }
        }
    }

    /**
     * About the bytes a value takes, counted no further than $most: a list that holds itself over and over is
     * small in memory and endless to walk, so whoever only asks "is it more than this" asks here.
     */
    public static function sizeUpTo(mixed $value, int $most): int
    {
        $value = $value instanceof NumberedMap ? $value->items : $value;
        if (\is_string($value)) {
            return \strlen($value);
        }
        if (!\is_array($value)) {
            return 0;
        }
        $size = 0;
        $walk = [$value];
        while ($walk !== [] && $size < $most) {
            $list = array_pop($walk);
            $size += \count($list) * 16;
            foreach ($list as $item) {
                if (\is_string($item)) {
                    $size += \strlen($item);
                } elseif (\is_array($item)) {
                    $walk[] = $item;
                } elseif ($item instanceof NumberedMap) {
                    $walk[] = $item->items;
                }
            }
        }

        return $size;
    }

    /** Stops the run when what a filter would make is more than the bytes it has left. */
    private static function fits(int $size, int $room): void
    {
        if ($size > $room) {
            throw new BudgetExceeded(\sprintf('The script would make more than its %d bytes of values', $room));
        }
    }

    /** The decimals a filter was given, within its bounds. */
    private static function decimals(mixed $value, string $filter, int $least, int $most = self::DECIMALS): int
    {
        $decimals = self::number($value, $filter);
        if ($decimals < $least || $decimals > $most) {
            throw new ScriptError(\sprintf('"%s" takes %d to %d decimals', $filter, $least, $most));
        }

        return (int) $decimals;
    }

    private static function copy(mixed $value): mixed
    {
        if ($value instanceof Money) {
            return $value->toFixed();
        }
        if ($value instanceof EmptyMap) {
            return new \stdClass();
        }
        if ($value instanceof NumberedMap) {
            self::walked(\count($value->items));

            // JSON writes it an object ({"0": …}), and a template walks it and reads its keys as a map's.
            return new \ArrayObject(array_map(self::copy(...), $value->items));
        }
        if (\is_array($value)) {
            self::walked(\count($value));

            return array_map(self::copy(...), $value);
        }
        if ($value instanceof \Closure) {
            throw new ScriptError('A function cannot be made into data');
        }

        return $value;
    }

    /** For messages: "a string", "a list", "money". */
    public static function kind(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            \is_bool($value) => 'a boolean',
            \is_int($value), \is_float($value) => 'a number',
            \is_string($value) => 'a string',
            $value instanceof Money => 'money',
            \is_array($value) => array_is_list($value) ? 'a list' : 'a map',
            $value instanceof EmptyMap, $value instanceof NumberedMap => 'a map',
            $value instanceof \Closure => 'a function',
            default => 'a value',
        };
    }

    private static function number(mixed $value, string $op): int|float
    {
        if (\is_int($value) || \is_float($value)) {
            return $value;
        }
        if ($value instanceof Money) {
            return (float) $value->toFixed();
        }
        // A text is no number, whatever it says ("100" > "20" compares texts, so "100" - "20" does not count
        // them), and neither is true or false: num() makes a number of a text that says one.
        if (\is_string($value) && is_numeric($value)) {
            throw new ScriptError(\sprintf('"%s" needs a number, not the text "%s": num() makes a number of it', $op, mb_strimwidth($value, 0, 40, '…')));
        }

        throw new ScriptError(\sprintf('"%s" needs a number, not %s', $op, self::kind($value)));
    }

    /**
     * The number a numeric text says: "12" whole, "1.5" and "1e3" decimals. One PHP cannot hold (a whole number
     * past 9223372036854775807, a decimal past 1.8e308) is the script's error, never the nearest it can.
     */
    public static function numeric(string $text): int|float
    {
        $decimal = (float) $text;
        if (!is_finite($decimal)) {
            throw new ScriptError('The number is too large');
        }
        if (str_contains($text, '.') || stripos($text, 'e') !== false) {
            return $decimal;
        }
        // Near the largest whole number a decimal cannot tell: the digits themselves say whether it fits.
        $written = ltrim((string) preg_replace('/^(\s*)([+-]?)0*(?=\d)/', '$2', $text), '+');
        if (abs($decimal) >= 9.2e18 && (string) (int) $text !== trim($written)) {
            throw new ScriptError(\sprintf('%s is larger than the largest whole number, %d: keep it as text, or write it as a decimal', trim($text), PHP_INT_MAX));
        }

        return (int) $text;
    }

    /**
     * Money times or divided by a number: exact for whole numbers, else to the ten-thousandth, rounded half away
     * from zero; past the largest amount it is the script's error, which it may catch.
     */
    private static function scaled(Money $money, int|float $factor, bool $divide): Money
    {
        return self::inCurrency(self::money(static function () use ($money, $factor, $divide): Money {
            if (!$divide && \is_int($factor)) {
                return $money->times($factor);
            }
            if ($divide && \is_int($factor) && $money->tenThousandths % $factor === 0) {
                return Money::fromTenThousandths(intdiv($money->tenThousandths, $factor));
            }
            $units = $divide ? $money->tenThousandths / $factor : $money->tenThousandths * $factor;
            if (!is_finite($units) || abs($units) > PHP_INT_MAX / 2) {
                throw new RuleViolation('The amount is larger than %s.', 'orillacart_amount_too_large', values: ['99999999999.9999']);
            }

            return Money::fromTenThousandths((int) round($units));
        }), self::currencyOf($money));
    }

    /** Money from a number written as an amount: 1.5 is 1.5000; more decimals are rounded half away from zero. */
    private static function asMoney(mixed $value, string $op): Money
    {
        if ($value instanceof Money) {
            return $value;
        }
        $number = self::number($value, $op);
        if (\is_int($number)) {
            if (abs($number) > intdiv(PHP_INT_MAX, 10000)) {
                throw new ScriptError('The amount is larger than 99999999999.9999.');
            }

            return self::money(static fn(): Money => Money::fromTenThousandths($number * 10000));
        }
        $units = round($number * 10000);
        if (!is_finite($units) || abs($units) > PHP_INT_MAX / 2) {
            throw new ScriptError('The amount is larger than 99999999999.9999.');
        }

        return self::money(static fn(): Money => Money::fromTenThousandths((int) $units));
    }

    /** Money against a number: by the amount, the number taken to the ten-thousandth. */
    private static function compareMoney(Money $money, int|float $number): int
    {
        // Past the largest amount there is nothing to round to: every amount is below it, or above its negative.
        if (abs($number) >= 1e11) {
            return $number > 0 ? -1 : 1;
        }

        return $money->compare(self::asMoney($number, '=='));
    }

    /** A rounding of money as `round(decimals, method)` asks. */
    private static function roundMoney(Money $money, int $decimals, string $method): Money
    {
        if ($method === 'common') {
            return self::inCurrency(self::money(static fn(): Money => $money->rounded($decimals)), self::currencyOf($money));
        }
        $step = 10 ** (Money::DECIMALS - $decimals);
        $units = $money->tenThousandths;
        $down = intdiv($units, $step) * $step;
        if ($down !== $units && (($method === 'floor') === ($units < 0))) {
            $down += $units < 0 ? -$step : $step;
        }

        return self::inCurrency(self::money(static fn(): Money => Money::fromTenThousandths($down)), self::currencyOf($money));
    }

    /**
     * Runs money arithmetic, its rule violations (an amount past the largest) the script's errors.
     *
     * @param \Closure(): Money $work
     */
    private static function money(\Closure $work): Money
    {
        try {
            return $work();
        } catch (RuleViolation $e) {
            throw new ScriptError($e->getMessage());
        }
    }

    /** A result too large for a number is the script's error, not INF carried on. */
    private static function finite(int|float $number): int|float
    {
        if (\is_float($number) && !is_finite($number)) {
            throw new ScriptError('The number is too large');
        }

        return $number;
    }

    /**
     * Whole numbers stay whole: past the largest one (9223372036854775807) PHP would carry on in a float, losing
     * the last digits of a count or an id without a word, so it is the script's error instead.
     */
    private static function wholeOnly(mixed $a, mixed $b, string $operator, int|float $result): int|float
    {
        if (\is_int($a) && \is_int($b) && \is_float($result)) {
            throw new ScriptError(\sprintf('"%s" makes a whole number larger than %d: work in decimals (1.0 * a) if that is meant', $operator, PHP_INT_MAX));
        }

        return $result;
    }

    /**
     * A whole number a function of the shop is given: an id, a limit, a count of days. 12, 12.0 and "12" are;
     * "12abc", 1.9, "soon" and true are the script's error, never 12, 1 or 0. Nothing given (null) is 0.
     */
    public static function integer(mixed $value): int
    {
        if ($value === null) {
            return 0;
        }
        if (\is_int($value)) {
            return $value;
        }
        if (\is_float($value) && $value === floor($value) && abs($value) < PHP_INT_MAX) {
            return (int) $value;
        }
        if (\is_string($value) && preg_match('/^\s*-?\d{1,18}\s*$/', $value) === 1) {
            return (int) $value;
        }

        throw new ScriptError(\sprintf('A whole number is expected here, not %s', \is_scalar($value) ? '"' . mb_strimwidth(self::text($value), 0, 40, '…') . '"' : self::kind($value)));
    }

    /**
     * A yes or no a function of the shop is given (paid, featured, test): true or false, and nothing else. "false"
     * and 0 are the script's error, never a yes or a no guessed from them.
     */
    public static function flag(mixed $value, string $what): bool
    {
        if (\is_bool($value)) {
            return $value;
        }

        throw new ScriptError(\sprintf('%s is true or false, not %s', $what, \is_scalar($value) ? '"' . mb_strimwidth(self::text($value), 0, 40, '…') . '"' : self::kind($value)));
    }

    /** What a number leaves over two: a whole number counted exactly, however large. */
    private static function rest(mixed $value, string $test): float
    {
        $number = self::number($value, $test);

        return \is_int($number) ? (float) abs($number % 2) : abs(fmod($number, 2.0));
    }

    /** A number as a whole one, cut at its point; one too large to be a whole number is the script's error. */
    private static function int(mixed $value, string $op): int
    {
        $number = self::number($value, $op);
        if (\is_float($number) && (!is_finite($number) || abs($number) >= PHP_INT_MAX)) {
            throw new ScriptError(\sprintf('"%s" takes a whole number, and %s is too large to be one', $op, self::text($number)));
        }

        return (int) $number;
    }

    /** A place in a text or a list, within what PHP's own functions count to. */
    private static function place(int $at): int
    {
        return max(-2147483647, min(2147483647, $at));
    }

    /** A whole float as an integer, where it fits: 6 / 3 is 2. */
    private static function whole(int|float $number): int|float
    {
        return \is_int($number) ? $number : ($number === floor($number) && abs($number) < PHP_INT_MAX ? (int) $number : $number);
    }
}
