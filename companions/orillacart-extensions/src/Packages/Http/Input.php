<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCartExtensions\Packages\Application\SiteWords;

/**
 * What a route was sent, held to the schema its tool gives the assistant, so that each rule is written once. The
 * schema's words this reads: type (with null), required, default, additionalProperties of a map, items of a list,
 * minLength, maxLength, minimum with maximum, exclusiveMinimum 0, pattern and enum. Every field at fault is told at once.
 *
 * @phpstan-type Schema array{type: 'object', properties: array<string, array<string, mixed>>, required?: list<string>, additionalProperties: bool}
 */
final readonly class Input
{
    /** What an extension's id in the path may be. */
    public const string ID = '[a-z][a-z0-9_]*';
    /** The id as the tools take it. */
    public const array ID_RULE = ['type' => 'string', 'pattern' => '^(?:' . self::ID . ')$'];

    /** The kinds of a schema, as the refusals name them. */
    private const array KINDS = ['string' => 'string', 'integer' => 'int', 'boolean' => 'bool', 'array' => 'array', 'object' => 'array', 'null' => 'null'];

    /** WordPress's nonce, which a form may send in its body. */
    private const string NONCE = '_wpnonce';

    /** @param array<string, mixed> $values */
    private function __construct(private array $values) {}

    /**
     * @param Schema $schema of the body and of the path's parts, which are left out here
     * @param array<string, string> $words in English, what is said when a field does not match its pattern
     *
     * @throws Refused naming the fields at fault
     */
    public static function of(Request $request, array $schema, SiteWords $site, array $words = []): self
    {
        $rules = array_diff_key($schema['properties'], $request->params);
        $sent = array_diff_key($request->body, [self::NONCE => true]);
        self::check(array_map(static fn(int|string $field): array => ['field' => (string) $field, 'message' => $site->text('This field is not expected.')], array_keys(array_diff_key($sent, $rules))), $site);

        $values = [];
        $wrong = [];
        foreach ($rules as $field => $rule) {
            if (!\array_key_exists($field, $sent) && !\in_array($field, $schema['required'] ?? [], true)) {
                $values[$field] = $rule['default'] ?? (\in_array('null', self::kinds($rule), true) ? null : []);
                continue;
            }
            $values[$field] = $sent[$field] ?? null;
            array_push($wrong, ...self::mistyped($field, $values[$field], $rule, $site));
        }
        self::check($wrong, $site);

        foreach (array_intersect_key($sent, $rules) as $field => $value) {
            $message = \is_string($value) || \is_int($value) ? self::broken($value, $rules[$field], \in_array($field, $schema['required'] ?? [], true), isset($words[$field]) ? $site->text($words[$field]) : null, $site) : null;
            if ($message !== null) {
                $wrong[] = ['field' => (string) $field, 'message' => $message];
            }
        }
        self::check($wrong, $site);

        return new self($values);
    }

    /** @param non-empty-list<array{field: string, message: string}> $wrong the fields at fault */
    public static function invalid(array $wrong, SiteWords $site): Refused
    {
        return new Refused($site->text('Some fields are not valid.'), 422, 'orillacart_invalid_input', ['violations' => $wrong]);
    }

    /**
     * @param list<array{field: string, message: string}> $wrong
     *
     * @throws Refused when a field is at fault
     */
    private static function check(array $wrong, SiteWords $site): void
    {
        if ($wrong !== []) {
            throw self::invalid($wrong, $site);
        }
    }

    /** Whether the field was sent, and is not null. */
    public function has(string $field): bool
    {
        return isset($this->values[$field]);
    }

    public function text(string $field): string
    {
        return $this->optionalText($field) ?? '';
    }

    public function optionalText(string $field): ?string
    {
        $value = $this->values[$field] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function number(string $field): int
    {
        return $this->optionalNumber($field) ?? 0;
    }

    public function optionalNumber(string $field): ?int
    {
        $value = $this->values[$field] ?? null;

        return \is_int($value) ? $value : null;
    }

    public function flag(string $field): bool
    {
        return ($this->values[$field] ?? null) === true;
    }

    /** @return array<string, mixed> */
    public function map(string $field): array
    {
        $map = [];
        foreach ($this->list($field) as $key => $value) {
            $map[(string) $key] = $value;
        }

        return $map;
    }

    /** @return array<array-key, mixed> as it was sent: a list, or a map where one came */
    public function list(string $field): array
    {
        $value = $this->values[$field] ?? null;

        return \is_array($value) ? $value : [];
    }

    /** @return array<string, string> the texts of a map of texts */
    public function texts(string $field): array
    {
        return array_filter($this->map($field), \is_string(...));
    }

    /** @return array<string, string|bool> the texts and yes or no of a map of them */
    public function switches(string $field): array
    {
        return array_filter($this->map($field), static fn(mixed $value): bool => \is_string($value) || \is_bool($value));
    }

    /** @return array<string, string|null>|null the texts and nulls of a map that may be left out */
    public function optionalTexts(string $field): ?array
    {
        return \is_array($this->values[$field] ?? null) ? array_filter($this->map($field), static fn(mixed $value): bool => $value === null || \is_string($value)) : null;
    }

    /**
     * What of the value is of another kind than the schema's: itself, or things in it.
     *
     * @param array<array-key, mixed> $rule
     *
     * @return list<array{field: string, message: string}>
     */
    private static function mistyped(string $field, mixed $value, array $rule, SiteWords $site): array
    {
        $kinds = self::kinds($rule);
        $right = match (true) {
            $value === null => \in_array('null', $kinds, true),
            \is_string($value) => \in_array('string', $kinds, true),
            \is_int($value) => \in_array('integer', $kinds, true),
            \is_bool($value) => \in_array('boolean', $kinds, true),
            \is_array($value) => array_intersect(['array', 'object'], $kinds) !== [],
            default => false,
        };
        if (!$right) {
            $expected = array_values(array_unique(array_map(static fn(string $kind): string => self::KINDS[$kind] ?? $kind, $kinds)));
            sort($expected);

            return [['field' => $field, 'message' => $site->text('This value should be of type %s.', [implode('|', $expected)])]];
        }
        $each = $rule['additionalProperties'] ?? $rule['items'] ?? null;
        $wrong = [];
        if (\is_array($value) && \is_array($each)) {
            foreach ($value as $key => $item) {
                array_push($wrong, ...self::mistyped($field . '[' . $key . ']', $item, $each, $site));
            }
        }

        return $wrong;
    }

    /**
     * What a value of the right kind breaks of its rule, in words; null for nothing.
     *
     * @param array<string, mixed> $rule
     */
    private static function broken(string|int $value, array $rule, bool $required, ?string $word, SiteWords $site): ?string
    {
        if (\is_int($value)) {
            return match (true) {
                isset($rule['exclusiveMinimum']) && $value <= 0 => self::said($site, 'This value should be positive.'),
                isset($rule['minimum'], $rule['maximum']) && ($value < $rule['minimum'] || $value > $rule['maximum']) => self::said($site, 'This value should be between {{ min }} and {{ max }}.', ['{{ min }}' => $rule['minimum'], '{{ max }}' => $rule['maximum']]),
                default => null,
            };
        }
        $most = \is_int($rule['maxLength'] ?? null) ? $rule['maxLength'] : null;

        return match (true) {
            isset($rule['minLength']) && $value === '' => $required
                ? self::said($site, 'This value should not be blank.')
                : self::said($site, 'This value is too short. It should have {{ limit }} character or more.|This value is too short. It should have {{ limit }} characters or more.', ['{{ limit }}' => 1], 1),
            $most !== null && !mb_check_encoding($value, 'UTF-8') => self::said($site, 'This value does not match the expected {{ charset }} charset.', ['{{ charset }}' => 'UTF-8']),
            $most !== null && mb_strlen($value) > $most => self::said($site, 'This value is too long. It should have {{ limit }} character or less.|This value is too long. It should have {{ limit }} characters or less.', ['{{ limit }}' => $most], $most),
            \is_string($rule['pattern'] ?? null) && preg_match("\x01" . $rule['pattern'] . "\x01D", $value) !== 1 => $word ?? self::said($site, 'This value is not valid.'),
            \is_array($rule['enum'] ?? null) && !\in_array($value, $rule['enum'], true) => self::said($site, 'The value you selected is not a valid choice.'),
            default => null,
        };
    }

    /**
     * The validator's own words, whose translations the site has: one form, or two with "|" between them.
     *
     * @param array<string, mixed> $values by their placeholder
     */
    private static function said(SiteWords $site, string $template, array $values = [], int $count = 1): string
    {
        $forms = explode('|', $template);

        return strtr(\count($forms) === 2 ? $site->plural($forms[0], $forms[1], $count) : $site->text($template), array_map(static fn(mixed $value): string => \is_scalar($value) ? (string) $value : '', $values));
    }

    /**
     * @param array<array-key, mixed> $rule
     *
     * @return list<string>
     */
    private static function kinds(array $rule): array
    {
        $type = $rule['type'] ?? [];

        return \is_array($type) ? array_values(array_filter($type, \is_string(...))) : (\is_string($type) ? [$type] : []);
    }
}
