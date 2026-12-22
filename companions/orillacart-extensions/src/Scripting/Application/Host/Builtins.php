<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;

/**
 * The functions every script has without a namespace: values (money, the error values `fail` takes), sizes,
 * and JSON.
 */
final readonly class Builtins implements HostNamespace
{
    public function functions(): array
    {
        // Each only works a value out: none changes the shop or reaches outside it.
        return HostFunction::reading([
            new HostFunction('money', static function (Context $c, mixed $amount, mixed $currency = null): Money {
                try {
                    $money = $amount instanceof Money ? $amount : Money::of(self::decimal($amount));
                } catch (Refusal $e) {
                    throw new ScriptError($e->getMessage());
                }

                return $currency === null ? $money : Ops::inCurrency($money, Ops::text($currency));
            }, 1, 2, 'money(amount, currency?): a money value from a number or a decimal string, exact to four decimals (a number with more is rounded half away from zero), in the currency given ("USD"); amounts the host gives with a currency are in it. Amounts in two currencies are never added, subtracted, compared or divided: amount.currency says which it is'),
            new HostFunction('unavailable', self::errorValue(ScriptFailure::UNAVAILABLE), 1, 2, 'unavailable(message, data?): the error value of a provider that cannot be reached; the shop tries again later'),
            new HostFunction('refused', self::errorValue(ScriptFailure::REFUSED), 1, 2, 'refused(message, data?): the error value of an answer to show whoever asked'),
            new HostFunction('error', self::errorValue(ScriptFailure::ERROR), 1, 2, 'error(message, data?): the error value of a problem to log'),
            new HostFunction('len', static fn(Context $c, mixed $value): int => \is_array($value) ? \count($value) : mb_strlen(Ops::text($value)), 1, 1, 'len(value): how many items a list or map has, or characters a string'),
            new HostFunction('keys', static fn(Context $c, mixed $value): array => array_keys(Ops::iterable($value, 'keys')), 1, 1, 'keys(map): its keys as a list'),
            new HostFunction('values', static fn(Context $c, mixed $value): array => array_values(Ops::iterable($value, 'values')), 1, 1, 'values(map): its values as a list'),
            new HostFunction('min', static fn(Context $c, mixed ...$values): mixed => self::extreme($values, -1), 1, null, 'min(a, b, …) or min(list): the least'),
            new HostFunction('max', static fn(Context $c, mixed ...$values): mixed => self::extreme($values, 1), 1, null, 'max(a, b, …) or max(list): the greatest'),
            new HostFunction('str', static fn(Context $c, mixed $value): string => Ops::text($value), 1, 1, 'str(value): the value as text'),
            new HostFunction('num', static function (Context $c, mixed $value): int|float {
                if (\is_int($value) || \is_float($value)) {
                    return $value;
                }
                $text = Ops::text($value);
                if (!is_numeric($text)) {
                    throw new ScriptError(\sprintf('"%s" is not a number', $text));
                }

                return Ops::numeric($text);
            }, 1, 1, 'num(value): the number a text says ("3", "2.5", "1e3"), or the amount of money as a number; a text is no number in arithmetic until num() makes it one'),
            new HostFunction('json.parse', static fn(Context $c, mixed $text): mixed => Ops::fromJson(Ops::text($text)), 1, 1, 'json.parse(text): the value the JSON text holds; {} is an empty map, whole numbers too large for a number are strings'),
            new HostFunction('settings.get', static function (Context $c, mixed $key): string|bool|null {
                return $c->setting(Ops::text($key));
            }, 1, 1, 'settings.get(key): the value of one of the extension\'s settings, as the manager saved it (or settings.set in this run); null when none'),
            new HostFunction('json.text', static fn(Context $c, mixed $value): string => $c->text(Ops::json($value, $c->room())), 1, 1, 'json.text(value): the value as JSON; {} an object', takesValues: true),
            new HostFunction('debug', static fn(Context $c, mixed $value): mixed => $c->noted($value), 1, 1, 'debug(value): marks the value in a debugger\'s recording (design 71) and answers it; does nothing in a run not recorded, so it may stay in', takesValues: true),
        ]);
    }

    /** A number as money takes it: a float to the ten-thousandth, rounded half away from zero (0.1 + 0.2 is 0.3). */
    private static function decimal(mixed $amount): string
    {
        if (\is_float($amount)) {
            if (!is_finite($amount)) {
                throw new ScriptError('The amount is not a number');
            }

            return number_format(round($amount, Money::DECIMALS), Money::DECIMALS, '.', '');
        }

        return Ops::text($amount);
    }

    private static function errorValue(string $kind): \Closure
    {
        return static fn(Context $c, mixed $message, mixed $data = null): array => ['kind' => $kind, 'message' => Ops::text($message), 'data' => $data];
    }

    /**
     * @param array<mixed> $values
     */
    private static function extreme(array $values, int $sign): mixed
    {
        if (\count($values) === 1 && \is_array($values[0])) {
            $values = array_values($values[0]);
        }
        if ($values === []) {
            return null;
        }
        $extreme = $values[0];
        foreach ($values as $value) {
            if (Ops::cmp($value, $extreme) * $sign > 0) {
                $extreme = $value;
            }
        }

        return $extreme;
    }
}
