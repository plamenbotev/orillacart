<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\RouteTool;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Extension\Assistant\Told;
use OrillaCart\Shared\Security\SecretKeys;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Any call no other description knows, in full: what the tool does, what it is about, and every field it sets, from
 * what it is to what it becomes. A field left out of a save is set to its default, so it is told too, unless the
 * field stays as saved (StaysWhenLeftOut). Secrets are told as new values, never shown. Asked last, so no tool that
 * waits for the owner's yes is without words.
 */
#[AsTaggedItem(priority: -100)]
final readonly class ChangeDescription implements CallDescription
{
    /** A provider's settings by key: a key left out stays as saved. */
    private const array SETTINGS = ['settings', 'method_settings'];

    /** The reads that declare which of them are secrets. */
    private const array DECLARED_AT = ['settings' => '/payment-methods', 'method_settings' => '/shipping-methods'];

    public function __construct(
        private RouteReads $reads,
        private Records $records,
        private ToldValues $values,
    ) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): string
    {
        $route = $this->reads->tool($tool->name);
        // Read first: the shop's answer declares which of a provider's settings are secrets.
        $about = $route === null ? null : $this->records->about($route, $arguments);
        foreach (array_intersect_key(self::DECLARED_AT, $arguments) as $path) {
            $this->reads->one($path, null);
        }
        $arguments = self::withFile(SecretKeys::blanked($arguments));
        $places = $route === null ? [] : array_values($route->placeholders);
        $lines = [$tool->description];
        if ($about !== null && ($about['name'] ?? $about['of']) !== null) {
            $lines[] = 'For ' . ($about['name'] ?? $about['of']) . ($about['name'] !== null && $about['of'] !== null ? ", of {$about['of']}" : '') . '.';
        } elseif ($places !== [] && $about === null) {
            $lines[] = 'The shop shows nothing at this address: it may be gone already.';
        }
        foreach ($places as $place) {
            $lines[] = '• ' . ToldValues::label($place) . ': ' . $this->values->told($place, $arguments[$place] ?? null);
        }
        $changes = $this->changes($tool->inputSchema, array_diff_key($arguments, array_flip($places)), $places, $about['data'] ?? [], $route !== null && self::saves($route));
        if ($changes === [] && $about !== null && array_diff_key($arguments, array_flip($places)) !== []) {
            $lines[] = 'It changes nothing: each value is as given already.';
        }

        if (\is_string($arguments['file_url'] ?? null)) {
            $changes[] = 'The shop asks that web address for the file: whoever runs it sees the whole address, and what is written in it.';
        }

        return implode("\n", [...$lines, ...$changes]);
    }

    /**
     * A file sent with the call as its size and its mark, which stands for exactly these contents.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private static function withFile(array $arguments): array
    {
        if (\is_string($arguments['file_base64'] ?? null)) {
            $contents = Told::file($arguments['file_base64']);
            $arguments['file_base64'] = $contents === null ? 'not a file: the call is refused' : \sprintf('%s bytes (%s)', number_format(\strlen($contents)), substr(hash('sha256', $contents), 0, 12));
        }

        return $arguments;
    }

    /** Whether the route saves a thing as a whole, so what is left out is set too. */
    private static function saves(RouteTool $route): bool
    {
        return $route->method === 'PUT' && $route->input === 'body';
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $given  the arguments but the path's
     * @param list<string>         $places the path's arguments
     * @param array<mixed>         $now
     *
     * @return list<string>
     */
    private function changes(array $schema, array $given, array $places, array $now, bool $saves): array
    {
        $fields = array_diff_key(self::map($schema['properties'] ?? null), array_flip($places));
        $lines = [];
        foreach ($given as $name => $value) {
            $field = self::map($fields[$name] ?? null);
            $known = \array_key_exists($name, $now);
            if (\in_array($name, self::SETTINGS, true) && \is_array($value) && !array_is_list($value)) {
                array_push($lines, ...$this->settings($name, self::map($value), self::map($now[$name] ?? null)));
                continue;
            }
            $value = self::filled($field, $value, $schema);
            $was = $known ? self::shaped($field, $now[$name], $schema) : null;
            if (!$known) {
                $lines[] = '• ' . ToldValues::label($name) . ': ' . $this->values->new($name, $value);
            } elseif (!ToldValues::same($value, $was)) {
                $lines[] = '• ' . ToldValues::label($name) . ': ' . $this->values->was($name, $was) . ' → ' . $this->values->new($name, $value);
            }
        }
        foreach (array_diff_key($fields, $given) as $name => $field) {
            $field = self::map($field);
            if (!\array_key_exists('default', $field)) {
                continue;
            }
            $default = $field['default'];
            if ($saves && \array_key_exists($name, $now)) {
                if (!ToldValues::same($default, $now[$name])) {
                    $lines[] = '• ' . ToldValues::label($name) . ': ' . $this->values->was($name, self::shaped($field, $now[$name], $schema)) . ' → ' . $this->values->told($name, $default) . ' (left out)';
                }
            } elseif ($saves || (!ToldValues::isNone($default) && $default !== false)) {
                $lines[] = '• ' . ToldValues::label($name) . ': ' . $this->values->told($name, $default) . ' (left out)';
            }
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $given
     * @param array<string, mixed> $now
     *
     * @return list<string>
     */
    private function settings(string $of, array $given, array $now): array
    {
        $lines = [];
        foreach ($given as $key => $value) {
            if ($value === ToldValues::HIDDEN || !\array_key_exists($key, $now)) {
                $lines[] = '• ' . ToldValues::label($of) . ', ' . ToldValues::label($key) . ': ' . $this->values->new($key, $value);
            } elseif (!ToldValues::same($value, $now[$key])) {
                $lines[] = '• ' . ToldValues::label($of) . ', ' . ToldValues::label($key) . ': ' . $this->values->was($key, $now[$key]) . ' → ' . $this->values->new($key, $value);
            }
        }

        return $lines;
    }

    /**
     * The value with the defaults of the parts it leaves out, at every depth: a rate sent without its regions loses
     * them.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $schema
     */
    private static function filled(array $field, mixed $value, array $schema): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $field = self::resolved($field, $schema);
        if (array_is_list($value) && \is_array($field['items'] ?? null)) {
            return array_map(static fn(mixed $item): mixed => self::filled(self::map($field['items']), $item, $schema), $value);
        }
        foreach (self::map($field['properties'] ?? null) as $name => $part) {
            $part = self::map($part);
            if (\array_key_exists($name, $value)) {
                $value[$name] = self::filled($part, $value[$name], $schema);
            } elseif (\array_key_exists('default', $part)) {
                $value[$name] = $part['default'];
            }
        }

        return $value;
    }

    /**
     * What the shop shows, with only the parts the field takes: a view tells more (a line's totals).
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $schema
     */
    private static function shaped(array $field, mixed $value, array $schema): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $field = self::resolved($field, $schema);
        if (array_is_list($value) && \is_array($field['items'] ?? null)) {
            return array_map(static fn(mixed $item): mixed => self::shaped(self::map($field['items']), $item, $schema), $value);
        }
        $parts = self::map($field['properties'] ?? null);
        if ($parts === []) {
            return $value;
        }
        $shaped = [];
        foreach ($parts as $name => $part) {
            if (\array_key_exists($name, $value)) {
                $shaped[$name] = self::shaped(self::map($part), $value[$name], $schema);
            }
        }

        return $shaped;
    }

    /**
     * The field's own schema, past a reference and the "or none" around it.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function resolved(array $field, array $schema): array
    {
        if (\is_array($field['anyOf'] ?? null)) {
            foreach ($field['anyOf'] as $one) {
                $one = self::map($one);
                if (($one['type'] ?? null) !== 'null') {
                    return self::resolved($one, $schema);
                }
            }
        }
        if (\is_string($field['$ref'] ?? null)) {
            $defs = self::map($schema['$defs'] ?? null);

            return self::map($defs[substr($field['$ref'], \strlen('#/$defs/'))] ?? null);
        }

        return $field;
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? array_filter($value, \is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }
}
