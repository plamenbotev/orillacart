<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Plugin;

use OrillaCart\Extension\Data\Kind;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Domain\AddOnField;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;

/** The values of a plugin's fields: as the plugin gives and takes them, and as the store keeps them. */
final class PluginValues
{
    /** More whole digits than the store's number column takes, so no filter or order would find it right. */
    private const float TOO_LARGE = 1e15;

    /** What the store and the shop's screens call a kind. */
    public static function kind(Kind $kind): string
    {
        return match ($kind) {
            Kind::Bool => 'boolean',
            Kind::Date => 'datetime',
            Kind::Day => 'date',
            default => $kind->value,
        };
    }

    /**
     * A plugin's value as the store keeps it. Nothing is guessed at: a "5" is a text, not a number.
     *
     * @param list<string> $of      the texts of a choice
     * @param int          $longest the most characters of a text
     * @param bool         $indexed whether queries go by it, so a number must fit the column they compare
     *
     * @throws RecordRefused for a value the field does not take
     */
    public static function kept(string $field, Kind $kind, array $of, mixed $value, int $longest = FieldSpec::LONGEST_TEXT, bool $indexed = true): mixed
    {
        if ($value === null) {
            return null;
        }
        $kept = match ($kind) {
            Kind::Text => \is_string($value) ? self::text($field, $value, $longest) : null,
            Kind::Number => \is_int($value) || \is_float($value) ? self::number($field, $value, $indexed) : null,
            Kind::Bool => \is_bool($value) ? $value : null,
            Kind::Date => $value instanceof \DateTimeInterface ? self::moment($field, $value) : null,
            Kind::Day => \is_string($value) ? self::day($field, $value) : null,
            Kind::Money => \is_array($value) ? self::money($field, $value) : null,
            Kind::Choice => \is_string($value) ? self::choice($field, $of, $value) : null,
            Kind::List => \is_array($value) && array_is_list($value) ? self::plain($field, $value) : null,
            Kind::Map => \is_array($value) && ($value === [] || !array_is_list($value)) ? self::plain($field, $value) : null,
            Kind::Order, Kind::Product, Kind::Customer => \is_int($value) && $value > 0 ? ['$ref' => $kind->value, 'id' => $value] : null,
        };
        if ($kept === null) {
            throw new RecordRefused('The field "%s" takes %s, not %s.', values: [$field, self::what($kind), \is_int($value) ? (string) $value : get_debug_type($value)]);
        }

        return $kept;
    }

    /** What the store keeps, as the plugin takes it. */
    public static function given(Kind $kind, mixed $kept): mixed
    {
        return match ($kind) {
            Kind::Date => \is_string($kept) ? new \DateTimeImmutable($kept, new \DateTimeZone('UTC')) : null,
            Kind::Money => \is_array($kept) ? ['amount' => $kept[AddOnField::MONEY] ?? null, 'currency' => $kept['currency'] ?? null] : null,
            Kind::Order, Kind::Product, Kind::Customer => \is_array($kept) && \is_int($kept['id'] ?? null) ? $kept['id'] : null,
            default => $kept,
        };
    }

    private static function text(string $field, string $value, int $longest): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new RecordRefused('The field "%s" takes text in UTF-8.', values: [$field]);
        }

        return mb_strlen($value) <= $longest ? $value : throw new RecordRefused('The field "%s" takes up to %d characters.', values: [$field, $longest]);
    }

    private static function number(string $field, int|float $value, bool $indexed): int|float
    {
        if (!$indexed && is_finite($value)) {
            return $value;
        }
        // Said so that what is not a number (NAN) is refused as well.
        return abs($value) < self::TOO_LARGE ? $value : throw new RecordRefused('The field "%s" takes a number below 1 000 000 000 000 000.', values: [$field]);
    }

    private static function moment(string $field, \DateTimeInterface $value): string
    {
        $moment = \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'));
        $year = (int) $moment->format('Y');

        return $year >= 1000 && $year <= 9999 ? $moment->format(\DATE_ATOM) : throw new RecordRefused('The field "%s" takes a date from the year 1000 to 9999.', values: [$field]);
    }

    private static function day(string $field, string $value): string
    {
        $day = preg_match('/\A[1-9]\d{3}-\d{2}-\d{2}\z/', $value) === 1 ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC')) : false;

        // PHP reads 30 February as 2 March.
        return $day !== false && $day->format('Y-m-d') === $value ? $value : throw new RecordRefused('The field "%s" takes a day as 2026-12-24.', values: [$field]);
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<string, string|null> as the index and the shop's screens read money
     */
    private static function money(string $field, array $value): array
    {
        $amount = $value['amount'] ?? null;
        $currency = $value['currency'] ?? null;
        if (\count($value) !== 2 || !\array_key_exists('currency', $value) || !\is_string($amount) || !self::isAmount($amount) || ($currency !== null && !(\is_string($currency) && Currency::isCode($currency)))) {
            throw new RecordRefused('The field "%s" takes money as an amount and a currency, both texts: 12.50 and EUR.', values: [$field]);
        }

        return [AddOnField::MONEY => $amount, 'currency' => $currency];
    }

    /** Whether a text is an amount of money, "12.50". */
    public static function isAmount(string $text): bool
    {
        try {
            Money::of($text);
        } catch (RuleViolation) {
            return false;
        }

        return true;
    }

    /** @param list<string> $of */
    private static function choice(string $field, array $of, string $value): string
    {
        return \in_array($value, $of, true) ? $value : throw new RecordRefused('The field "%s" takes one of: %s.', values: [$field, implode(', ', $of)]);
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private static function plain(string $field, array $value): array
    {
        self::walk($field, $value);
        $json = json_encode($value);
        if ($json === false) {
            throw new RecordRefused('The field "%s" cannot be kept: %s.', values: [$field, json_last_error_msg()]);
        }

        return \strlen($json) <= FieldSpec::MOST_BYTES ? $value : throw new RecordRefused('The field "%s" holds at most %d bytes as JSON, not %d: keep long lists in objects of their own.', values: [$field, FieldSpec::MOST_BYTES, \strlen($json)]);
    }

    /**
     * Plain values only, of names that mean nothing to the store ($ref names a record).
     *
     * @param array<mixed> $value
     */
    private static function walk(string $field, array $value): void
    {
        foreach ($value as $name => $one) {
            if (str_starts_with((string) $name, '$')) {
                throw new RecordRefused('The field "%s" takes no name that begins with a $.', values: [$field]);
            }
            if (\is_array($one)) {
                self::walk($field, $one);
            } elseif ($one !== null && !\is_scalar($one)) {
                throw new RecordRefused('The field "%s" holds plain values, not %s.', values: [$field, get_debug_type($one)]);
            }
        }
    }

    private static function what(Kind $kind): string
    {
        return match ($kind) {
            Kind::Text, Kind::Choice => 'a text',
            Kind::Number => 'a number',
            Kind::Day => 'a day as a text',
            Kind::Money => 'an amount with its currency',
            Kind::Bool => 'true or false',
            Kind::Date => 'a DateTimeImmutable',
            Kind::List => 'a list',
            Kind::Map => 'an array by name',
            Kind::Order, Kind::Product, Kind::Customer => 'the id of ' . ($kind === Kind::Order ? 'an ' : 'a ') . $kind->value,
        };
    }
}
