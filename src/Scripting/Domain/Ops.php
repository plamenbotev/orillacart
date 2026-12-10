<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Domain;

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

    /** The filters a script may use, Twig's names. */
    public const array FILTERS = [
        'abs', 'amount', 'capitalize', 'default', 'first', 'join', 'json', 'keys', 'last', 'length', 'lower', 'map', 'merge',
        'number', 'replace', 'reverse', 'round', 'slice', 'sort', 'split', 'title', 'trim', 'upper', 'values',
    ];
    /** The bytes a filter may make when the caller does not say: the shop's ceiling for one run. */
    public const int ROOM = 16 * 1024 * 1024;
    /** How deep a value may nest for `json` and the host: deeper is a script's mistake, or a value built to blow up. */
    public const int DEPTH = 64;
    /** The decimals `number`, `amount` and `round` take, either way. */
    public const int DECIMALS = 20;
    /** The tests a script may use. */
    public const array TESTS = ['defined', 'empty', 'even', 'iterable', 'list', 'map', 'money', 'null', 'number', 'odd', 'string'];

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
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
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
            if ($currency !== null && self::currencyOf($value) === null) {
                self::$currencies ??= new \WeakMap();
                self::$currencies[$value] = $currency;
            }

            return $value;
        }
        if (\is_array($value) && $depth < self::DEPTH) {
            $own = $value['currency'] ?? null;
            if (\is_string($own) && preg_match('/^[A-Z]{3}$/', $own) === 1) {
                $currency = $own;
            }
            foreach ($value as $item) {
                if ($item instanceof Money || \is_array($item)) {
                    self::withCurrencies($item, $currency, $depth + 1);
                }
            }
        }

        return $value;
    }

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

    public static function truthy(mixed $value): bool
    {
        if ($value instanceof Money) {
            return !$value->isZero();
        }
        if ($value instanceof EmptyMap) {
            return false;
        }

        return \is_array($value) ? $value !== [] : (bool) $value;
    }

    /** `a.name`, `a[key]`: null when there is no such member, as Twig without strict variables. */
    public static function get(mixed $object, mixed $key): mixed
    {
        if (\is_array($object)) {
            if (\is_int($key) || \is_string($key)) {
                return $object[$key] ?? null;
            }
            if (\is_float($key) && $key === floor($key)) {
                return $object[(int) $key] ?? null;
            }

            return null;
        }
        if (\is_string($object) && \is_int($key)) {
            return mb_substr($object, $key, 1) === '' ? null : mb_substr($object, $key, 1);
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
     * `a.b.c = value` on a copy of a: PHP's arrays are values, so the caller keeps the result.
     *
     * @param list<mixed> $path
     *
     * @return array<mixed>
     */
    public static function assign(mixed $root, array $path, mixed $value): array
    {
        if ($root instanceof EmptyMap) {
            $root = [];
        }
        if (!\is_array($root)) {
            throw new ScriptError('Only a list or a map takes a member');
        }
        $key = array_shift($path);
        if (!\is_int($key) && !\is_string($key)) {
            throw new ScriptError('A key is a string or a number');
        }
        if ($path === []) {
            $root[$key] = $value;

            return $root;
        }
        $root[$key] = self::assign($root[$key] ?? [], $path, $value);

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
        $a = $a instanceof EmptyMap ? [] : $a;
        $b = $b instanceof EmptyMap ? [] : $b;
        if (\is_array($a) && \is_array($b)) {
            if (\count($a) !== \count($b)) {
                return false;
            }
            foreach ($a as $key => $item) {
                if (!\array_key_exists($key, $b) || !self::eq($item, $b[$key])) {
                    return false;
                }
            }

            return true;
        }

        return $a === $b;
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

        return self::finite(self::number($a, '+') + self::number($b, '+'));
    }

    public static function sub(mixed $a, mixed $b): int|float|Money
    {
        if ($a instanceof Money || $b instanceof Money) {
            [$first, $second] = [self::asMoney($a, '-'), self::asMoney($b, '-')];

            return self::inCurrency(self::money(static fn(): Money => $first->subtract($second)), self::shared($first, $second, '-'));
        }

        return self::finite(self::number($a, '-') - self::number($b, '-'));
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

        return self::finite(self::number($a, '*') * self::number($b, '*'));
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
        $base = self::number($a, '**');
        $exponent = self::number($b, '**');
        if ((float) $base === 0.0 && $exponent < 0) {
            throw new ScriptError('Division by zero');
        }
        $result = $base ** $exponent;
        if (\is_float($result) && is_nan($result)) {
            throw new ScriptError(\sprintf('%s ** %s is not a number', self::text($base), self::text($exponent)));
        }

        return self::finite($result);
    }

    public static function intdiv(mixed $a, mixed $b): int
    {
        $divisor = self::number($b, '//');
        if ((float) $divisor === 0.0) {
            throw new ScriptError('Division by zero');
        }

        return (int) floor(self::number($a, '//') / $divisor);
    }

    public static function mod(mixed $a, mixed $b): int|float
    {
        $divisor = self::number($b, '%');
        if ((float) $divisor === 0.0) {
            throw new ScriptError('Division by zero');
        }

        $dividend = self::number($a, '%');

        return \is_int($dividend) && \is_int($divisor) ? $dividend % $divisor : fmod($dividend, $divisor);
    }

    public static function neg(mixed $a): int|float|Money
    {
        if ($a instanceof Money) {
            return self::inCurrency(Money::zero()->subtract($a), self::currencyOf($a));
        }

        return -self::number($a, '-');
    }

    /** `a ~ b`: strings; numbers and money by their text; null as nothing. */
    public static function concat(mixed $a, mixed $b): string
    {
        return self::text($a) . self::text($b);
    }

    public static function in(mixed $needle, mixed $haystack): bool
    {
        if ($haystack instanceof EmptyMap) {
            return false;
        }
        if (\is_array($haystack)) {
            foreach ($haystack as $item) {
                if (self::eq($needle, $item)) {
                    return true;
                }
            }

            return false;
        }
        if (\is_string($haystack)) {
            return str_contains($haystack, self::text($needle));
        }

        throw new ScriptError(\sprintf('"in" looks in a list, a map or a string, not %s', self::kind($haystack)));
    }

    public static function startsWith(mixed $a, mixed $b): bool
    {
        return str_starts_with(self::text($a), self::text($b));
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
        $from = (int) self::number($a, '..');
        $to = (int) self::number($b, '..');
        if (abs($to - $from) >= 10000) {
            throw new ScriptError('A range holds at most 10 000 numbers');
        }

        return range($from, $to);
    }

    /**
     * What `for` walks: a list or a map; null walks nothing.
     *
     * @return array<mixed>
     */
    public static function iterable(mixed $value): array
    {
        if ($value === null || $value instanceof EmptyMap) {
            return [];
        }
        if (!\is_array($value)) {
            throw new ScriptError(\sprintf('"for" walks a list or a map, not %s', self::kind($value)));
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
        $takes = new \ReflectionFunction($callable)->getNumberOfParameters();
        if (\count($args) !== $takes) {
            throw new ScriptError(\sprintf('The function takes %d argument%s, not %d', $takes, $takes === 1 ? '' : 's', \count($args)));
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
        $takes = new \ReflectionFunction($callback)->getNumberOfParameters();
        if ($takes > \count($args)) {
            throw new ScriptError(\sprintf('"%s" gives its function %d argument%s, not %d', $filter, \count($args), \count($args) === 1 ? '' : 's', $takes));
        }

        return $callback(...\array_slice($args, 0, $takes));
    }

    /** A map's key from an expression: a string or a whole number. */
    public static function key(mixed $value): int|string
    {
        if (\is_int($value) || \is_string($value)) {
            return $value;
        }
        if (\is_float($value) && $value === floor($value)) {
            return (int) $value;
        }

        throw new ScriptError(\sprintf('A key is a string or a number, not %s', self::kind($value)));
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
        if ($value instanceof EmptyMap && $name !== 'json' && $name !== 'default') {
            $value = [];
        }
        switch ($name) {
            case 'abs':
                return $value instanceof Money ? ($value->isNegative() ? self::neg($value) : $value) : abs(self::number($value, 'abs'));
            case 'capitalize':
                return mb_strtoupper(mb_substr(self::text($value), 0, 1)) . mb_strtolower(mb_substr(self::text($value), 1));
            case 'default':
                // As Twig: only what is empty takes the default; 0 and money(0) are values.
                return self::test('empty', $value, []) ? ($args[0] ?? '') : $value;
            case 'first':
                return \is_array($value) ? ($value === [] ? null : $value[array_key_first($value)]) : mb_substr(self::text($value), 0, 1);
            case 'join':
                $separator = self::text($args[0] ?? '');
                $items = self::iterable($value);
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
                return array_keys(self::iterable($value));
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
                foreach (self::iterable($value) as $key => $item) {
                    $mapped[$key] = self::callback($callback, [$item, $key], 'map');
                }

                return $mapped;
            case 'merge':
                // Lists are joined; a map takes the other's keys, its own replaced, numbers as keys kept (ids).
                $with = $args[0] ?? [];
                $first = self::iterable($value);
                $second = self::iterable($with);
                if (array_is_list($first) && array_is_list($second) && !$value instanceof EmptyMap && !$with instanceof EmptyMap) {
                    return array_merge($first, $second);
                }
                $merged = array_replace($first, $second);

                return $merged === [] ? EmptyMap::value() : $merged;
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

                    return $value->rounded($decimals)->format($decimals);
                }

                return number_format(self::number($value, 'amount'), self::decimals($args[0] ?? 2, 'amount', 0), '.', '');
            case 'replace':
                $text = self::text($value);
                $pairs = self::iterable($args[0] ?? []);
                $pairs = array_combine(array_map(strval(...), array_keys($pairs)), array_map(self::text(...), $pairs));
                // Each match is replaced once, so the text plus every match's replacement bounds what it makes.
                $size = \strlen($text);
                foreach ($pairs as $from => $to) {
                    if ($from !== '' && \strlen($to) > \strlen($from)) {
                        self::fits($size += substr_count($text, $from) * (\strlen($to) - \strlen($from)), $room);
                    }
                }

                return strtr($text, $pairs);
            case 'reverse':
                if (\is_array($value)) {
                    return array_reverse($value, !array_is_list($value));
                }
                $text = self::text($value);
                self::fits(mb_strlen($text) * 16 + \strlen($text), $room);

                return implode('', array_reverse(mb_str_split($text)));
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
                if ($method === 'common') {
                    return round($number, $precision);
                }
                $factor = 10 ** $precision;
                $rounded = ($method === 'ceil' ? ceil($number * $factor) : floor($number * $factor)) / $factor;

                return $precision <= 0 ? self::whole($rounded) : $rounded;
            case 'slice':
                $start = (int) self::number($args[0] ?? 0, 'slice');
                $length = isset($args[1]) ? (int) self::number($args[1], 'slice') : null;

                return \is_array($value) ? \array_slice($value, $start, $length, !array_is_list($value)) : mb_substr(self::text($value), $start, $length);
            case 'sort':
                $sorted = self::iterable($value);
                $callback = $args[0] ?? null;
                if ($callback instanceof \Closure) {
                    uasort($sorted, static fn(mixed $a, mixed $b): int => (int) self::number(self::callback($callback, [$a, $b], 'sort'), 'sort'));
                } else {
                    uasort($sorted, self::cmp(...));
                }

                return \is_array($value) && array_is_list($value) ? array_values($sorted) : $sorted;
            case 'split':
                $by = self::text($args[0] ?? '');
                $text = self::text($value);
                self::fits(($by === '' ? mb_strlen($text) : substr_count($text, $by) + 1) * 16 + \strlen($text), $room);

                return $by === '' ? mb_str_split($text) : explode($by, $text);
            case 'title':
                return mb_convert_case(self::text($value), MB_CASE_TITLE);
            case 'trim':
                // By characters, not bytes: trimming "é" never leaves half of one.
                return isset($args[0]) ? mb_trim(self::text($value), self::text($args[0])) : trim(self::text($value), " \n\r\t\v\0");
            case 'upper':
                return mb_strtoupper(self::text($value));
            case 'values':
                return array_values(self::iterable($value));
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
            'even' => (int) self::number($value, 'even') % 2 === 0,
            'odd' => (int) self::number($value, 'odd') % 2 !== 0,
            'iterable' => \is_array($value) || $value instanceof EmptyMap,
            'list' => \is_array($value) && array_is_list($value),
            'map' => \is_array($value) && !array_is_list($value) || $value instanceof EmptyMap,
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
        if (\is_int($value) || \is_float($value) || \is_string($value)) {
            return (string) $value;
        }
        if ($value instanceof Money) {
            return $value->toFixed();
        }

        throw new ScriptError(\sprintf('Cannot make text of %s', self::kind($value)));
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
     * A value as JSON text: `{}` an object, text that is not UTF-8 written with U+FFFD where it breaks (a byte
     * string from a provider), so writing JSON never fails on what a script holds.
     */
    public static function json(mixed $value, int $room = self::ROOM): string
    {
        try {
            return (string) json_encode(self::plain($value, $room), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ScriptError('Cannot write JSON: ' . $e->getMessage());
        }
    }

    /**
     * What a host function is given: the value as the script has it, but `{}` as an empty array at the top, where
     * a host reads arguments as arrays. Inside a value, `{}` stays itself, so JSON the host writes keeps it.
     */
    public static function argument(mixed $value): mixed
    {
        return $value instanceof EmptyMap ? [] : $value;
    }

    /**
     * The value JSON text holds, `{}` as the empty map.
     */
    public static function fromJson(string $text): mixed
    {
        try {
            return self::maps(json_decode($text, false, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING));
        } catch (\JsonException $e) {
            throw new ScriptError('Not JSON: ' . $e->getMessage());
        }
    }

    private static function maps(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $map = [];
            foreach (get_object_vars($value) as $key => $item) {
                $map[$key] = self::maps($item);
            }

            return $map === [] ? EmptyMap::value() : $map;
        }

        return \is_array($value) ? array_map(self::maps(...), $value) : $value;
    }

    /**
     * Adds a value's bytes to the size, as the run counts them (a string its length, a list 16 per item), and
     * stops at the room or the depth; it walks no further than the room, however large the value would be.
     */
    private static function measure(mixed $value, int $room, int &$size, int $depth): void
    {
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
        if (\is_array($value)) {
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
            $value instanceof EmptyMap => 'a map',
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
        if (\is_string($value) && is_numeric($value)) {
            return str_contains($value, '.') || stripos($value, 'e') !== false ? (float) $value : (int) $value;
        }
        if (\is_bool($value)) {
            return $value ? 1 : 0;
        }

        throw new ScriptError(\sprintf('"%s" needs a number, not %s', $op, self::kind($value)));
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
                throw new RuleViolation('The amount is larger than %s.', 'orillacart_amount_too_large', values: ['99999999999.9999']);
            }

            return Money::fromTenThousandths($number * 10000);
        }
        $units = round($number * 10000);
        if (!is_finite($units) || abs($units) > PHP_INT_MAX / 2) {
            throw new RuleViolation('The amount is larger than %s.', 'orillacart_amount_too_large', values: ['99999999999.9999']);
        }

        return Money::fromTenThousandths((int) $units);
    }

    /** Money against a number: by the amount, the number taken to the ten-thousandth. */
    private static function compareMoney(Money $money, int|float $number): int
    {
        if (abs($number) > 1e14) {
            return $number > 0 ? -1 : 1;
        }

        return $money->compare(self::asMoney($number, '=='));
    }

    /** A rounding of money as `round(decimals, method)` asks. */
    private static function roundMoney(Money $money, int $decimals, string $method): Money
    {
        if ($method === 'common') {
            return self::inCurrency($money->rounded($decimals), self::currencyOf($money));
        }
        $step = 10 ** (Money::DECIMALS - $decimals);
        $units = $money->tenThousandths;
        $down = intdiv($units, $step) * $step;
        if ($down !== $units && (($method === 'floor') === ($units < 0))) {
            $down += $units < 0 ? -$step : $step;
        }

        return self::inCurrency(Money::fromTenThousandths($down), self::currencyOf($money));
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
        if (\is_float($number) && is_infinite($number)) {
            throw new ScriptError('The number is too large');
        }

        return $number;
    }

    /** A whole float as an integer, where it fits: 6 / 3 is 2. */
    private static function whole(int|float $number): int|float
    {
        return \is_int($number) ? $number : ($number === floor($number) && abs($number) < PHP_INT_MAX ? (int) $number : $number);
    }
}
