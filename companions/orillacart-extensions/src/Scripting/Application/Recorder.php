<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Domain\Money;

/**
 * Records one run of a script for its debugger (design 71): every line it reached with the variables there, the
 * functions it entered and what they returned, each host call with its arguments and answer, what `debug()`
 * marked, and where it failed. A recording is made only when asked for (a test or console run debugged, a live
 * capture) from the script's debug build; it never changes what the script does.
 *
 * Bounded: at most MAX_EVENTS events and MAX_BYTES of values, after which it says it was cut and records no more
 * while the run goes on. Values are shaped for reading: long texts cut, long lists and maps their first items,
 * deep ones their top levels. Secrets never reach it: the extension's secret settings' values and anything under
 * a key that names a password, a token or a key show as REDACTED. A secret met late in the run (a token in an
 * answer's JSON after its raw body, one saved with settings.set) is hidden in what was recorded before it too:
 * events() hides every secret the run learned over the whole record.
 *
 * Lines are the compiled source's, the extension's files joined; the package layer tells them by file.
 */
final class Recorder
{
    public const int MAX_EVENTS = 10000;
    public const int MAX_BYTES = 4_000_000;
    public const int MAX_TEXT = 200;
    public const int MAX_ITEMS = 50;
    public const int MAX_DEPTH = 4;
    public const string REDACTED = SecretText::DOTS;

    /** Keys whose values are secrets wherever they appear. */
    private const string SECRET_KEY = '/pass(word)?|secret|token|api[_-]?key|auth|bearer|credential|signature|[_-]sig\s*$|private|cookie|^key\s*$/iD';
    /** `"access_token": "…"`, `access_token=…`: a value in a text under a name; the name may say it is a secret. */
    private const string NAMED_IN_TEXT = '~([A-Za-z0-9_.-]{1,64})["\']?\s*[:=]\s*["\']?([^"\'&\s,;}]{8,})~';
    /** The host functions whose first argument is the name the value they keep or give is kept under. */
    private const array KEPT_BY_NAME = ['cache.get', 'cache.set', 'cache.remember', 'settings.get', 'settings.set'];

    /** @var list<array<string, mixed>> */
    private array $events = [];
    private int $bytes = 0;
    private bool $cut = false;

    private RunSecrets $secrets;

    /**
     * @param list<string>|RunSecrets $secrets values never shown: the extension's secret settings, or the run's
     *                                         list of them, which the recorder adds to what it learns
     */
    public function __construct(array|RunSecrets $secrets = [])
    {
        $this->secrets = $secrets instanceof RunSecrets ? $secrets : new RunSecrets($secrets);
    }

    /** Whether a setting's, a header's or a variable's name says its value is a secret. */
    public static function namesASecret(string $key): bool
    {
        return preg_match(self::SECRET_KEY, $key) === 1;
    }

    /** Whether a text holds a secret: as it is, a piece of one, or one written in base64, hex or for an address. */
    private function hides(string $value): bool
    {
        return SecretText::holds($value, $this->secrets->all());
    }

    /** The text without the extension's secrets: an error's message may quote one. */
    public function clean(string $message): string
    {
        return SecretText::hidden($message, $this->secrets->all());
    }

    /** @param array<string, mixed> $vars */
    public function line(int $line, int $depth, array $vars): void
    {
        $shaped = [];
        foreach ($vars as $name => $value) {
            $shaped[$name] = $this->shape($value, 0, $name);
        }
        $this->add(['k' => 'line', 'line' => $line, 'depth' => $depth, 'vars' => $shaped]);
    }

    public function enter(string $function, int $line, int $depth): void
    {
        $this->add(['k' => 'enter', 'fn' => $function, 'line' => $line, 'depth' => $depth]);
    }

    public function returned(mixed $value, int $depth): void
    {
        $this->add(['k' => 'return', 'value' => $this->shape($value, 0), 'depth' => $depth]);
    }

    /** A function left by an error rather than a return. */
    public function unwound(int $depth): void
    {
        $this->add(['k' => 'unwind', 'depth' => $depth]);
    }

    /**
     * @param list<mixed> $args
     */
    public function call(string $name, array $args, mixed $result, ?string $error, int $line, int $depth): void
    {
        // settings.set("token", value), cache.get("api_key"): the name the value is kept under says what it is,
        // whether it goes in or comes back.
        $named = \in_array($name, self::KEPT_BY_NAME, true) && \is_string($args[0] ?? null) && self::namesASecret($args[0]) ? $args[0] : null;
        $this->add(['k' => 'call', 'name' => $name, 'args' => array_map(fn(mixed $arg, int $at): mixed => $this->shape($arg, 0, $at === 1 ? $named : null), $args, array_keys($args)), 'result' => $error === null ? $this->shape($result, 0, $named) : null, 'error' => $error === null ? null : $this->clean($error), 'line' => $line, 'depth' => $depth]);
    }

    public function noted(mixed $value, int $line, int $depth): void
    {
        $this->add(['k' => 'debug', 'value' => $this->shape($value, 0), 'line' => $line, 'depth' => $depth]);
    }

    public function failed(string $message, int $line, int $depth): void
    {
        // The end of a run is always kept, cut or not.
        $this->events[] = ['k' => 'error', 'message' => $this->clean($message), 'line' => $line, 'depth' => $depth];
    }

    /**
     * The record, with every secret the run learned hidden wherever it is: one learned after a value was recorded
     * (the token in an answer's JSON, met after its raw body) is hidden in that value too.
     *
     * @return list<array<string, mixed>>
     */
    public function events(): array
    {
        $events = [];
        foreach ($this->events as $event) {
            foreach ($event as $field => $value) {
                // The record's own fields (an event's kind, a function's name, a line) are the shop's words.
                $event[$field] = \in_array($field, ['k', 'name', 'fn', 'line', 'depth'], true) ? $value : $this->rehidden($value, $field);
            }
            $events[] = $event;
        }

        return $events;
    }

    public function cut(): bool
    {
        return $this->cut;
    }

    /** @param array<string, mixed> $event */
    private function add(array $event): void
    {
        if ($this->cut) {
            return;
        }
        $size = \strlen((string) json_encode($event, \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PARTIAL_OUTPUT_ON_ERROR));
        if (\count($this->events) >= self::MAX_EVENTS || $this->bytes + $size > self::MAX_BYTES) {
            $this->cut = true;

            return;
        }
        $this->bytes += $size;
        $this->events[] = $event;
    }

    /** A recorded value again, with the secrets learned since it was recorded hidden. */
    private function rehidden(mixed $value, int|string $key): mixed
    {
        if (\is_array($value)) {
            return array_map(fn(mixed $item): mixed => $this->rehidden($item, 'value'), $value);
        }
        if ($value instanceof \stdClass) {
            return (object) array_map(fn(mixed $item): mixed => $this->rehidden($item, 'value'), get_object_vars($value));
        }
        if (\is_string($value)) {
            return $value === self::REDACTED ? $value : ($key === 'message' || $key === 'error' ? $this->clean($value) : ($this->hides($value) ? self::REDACTED : $value));
        }
        if (\is_int($value) || \is_float($value)) {
            return $this->hidesNumber($value) ? self::REDACTED : $value;
        }

        return $value;
    }

    /** Whether a number is a secret written as one: a PIN read with num(). */
    private function hidesNumber(int|float $value): bool
    {
        return is_finite((float) $value) && \in_array((string) $value, $this->secrets->all(), true);
    }

    /** What a text says under names that say a secret (`access_token=…` in a form's answer): learned. */
    private function learnFrom(string $text): void
    {
        if (preg_match_all(self::NAMED_IN_TEXT, $text, $found, \PREG_SET_ORDER) === false) {
            return;
        }
        foreach ($found as [, $name, $value]) {
            if (self::namesASecret($name)) {
                $this->secrets->learn($value);
            }
        }
    }

    /** A value as the debugger shows it: JSON-safe, bounded, secrets hidden. */
    public function shape(mixed $value, int $depth, int|string|null $key = null): mixed
    {
        if ($key !== null && \is_string($key) && preg_match(self::SECRET_KEY, $key) === 1 && $value !== null && $value !== '') {
            // A token the run was given under such a name is a secret wherever it goes next: a variable, a cache.
            if (\is_string($value) && \strlen($value) >= 8) {
                $this->secrets->learn($value);
            } elseif (\is_int($value) || \is_float($value)) {
                $this->secrets->learn((string) $value);
            }

            return self::REDACTED;
        }
        if ($value === null || \is_bool($value)) {
            return $value;
        }
        if (\is_int($value) || \is_float($value)) {
            if ($this->hidesNumber($value)) {
                return self::REDACTED;
            }

            return \is_int($value) || is_finite($value) ? $value : (string) $value;
        }
        if ($value instanceof Money) {
            return ['$money' => $value->toFixed()];
        }
        if ($value instanceof \Closure) {
            return ['$fn' => true];
        }
        if (\is_string($value)) {
            $this->learnFrom($value);
            if ($this->hides($value)) {
                return self::REDACTED;
            }
            if (!mb_check_encoding($value, 'UTF-8')) {
                return ['$bytes' => \strlen($value)];
            }

            return mb_strlen($value) > self::MAX_TEXT ? ['$text' => mb_substr($value, 0, self::MAX_TEXT), 'length' => mb_strlen($value)] : $value;
        }
        $numbered = $value instanceof \OrillaCartExtensions\Scripting\Domain\NumberedMap;
        $value = $numbered ? $value->items : $value;
        if (\is_array($value)) {
            $list = !$numbered && array_is_list($value);
            if ($depth >= self::MAX_DEPTH) {
                return ['$more' => \count($value), 'list' => $list];
            }
            $shaped = [];
            foreach (\array_slice($value, 0, self::MAX_ITEMS, true) as $itemKey => $item) {
                $shaped[$itemKey] = $this->shape($item, $depth + 1, $itemKey);
            }
            if (\count($value) > self::MAX_ITEMS) {
                return ['$items' => $list ? array_values($shaped) : $shaped, 'count' => \count($value), 'list' => $list];
            }

            // An empty or a keyed map stays a JSON object.
            return $list ? $shaped : (object) $shaped;
        }

        return ['$value' => get_debug_type($value)];
    }
}
