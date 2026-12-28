<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCartExtensions\Packages\Application\DeclaredOptions;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Domain\Language;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;

/**
 * What a script can use, a line each: the keywords, filters and tests, the shop's functions with how many
 * arguments they take and what they need, the declarations with their options and functions, the events, slots,
 * schedules, permissions, kinds of failure and limits. tests/Fixtures/Scripting/language.txt keeps it, so a change
 * to the frozen language (Scripting\Domain\Language) shows in a diff and is never made by the way. bin/script-docs
 * writes the file; ScriptDocsTest holds it current.
 */
final class LanguageSurface
{
    public const string FILE = __DIR__ . '/language.txt';
    public const string EDITORS = __DIR__ . '/../../../../../assets/admin/extensions/editor/declarations.json';
    public const string OPTIONS = __DIR__ . '/../../../../../assets/admin/extensions/editor/options.json';
    /**
     * The language as version 1 froze it, never rewritten: `language.txt` follows the code, and is as easy to edit
     * or delete as the code is, so what must not break is measured against this. Frozen anew on 2026-12-22, when
     * design 83 took Twig out of extensions before any shop ran one (Language). The slot email_after_order left it on
     * 2026-12-24, before any shop ran one still: extensions speak in the emails through email_part (design 91).
     */
    public const string FIRST = __DIR__ . '/language-1.txt';

    /**
     * @param array<string, mixed> $reference ScriptReference::reference()
     */
    public static function text(array $reference): string
    {
        $lines = [];
        foreach (self::lines($reference) as $what => $value) {
            $lines[] = $value === '' ? $what : $what . ' = ' . $value;
        }

        return 'version ' . Language::VERSION . "\n" . implode("\n", $lines) . "\n";
    }

    /**
     * The kinds of declaration with their options, the blocks they hold and their functions, as the editors (the Extensions screen's and VS Code's)
     * colour and offer them: declarations.json, which bin/script-docs writes and ScriptDocsTest holds current.
     */
    public static function forEditors(): string
    {
        $kinds = array_map(static fn(array $rules): array => [
            // "*" is any name: a setting's or a field's, which the author chooses.
            'options' => array_values(array_diff($rules['props'], ['*'])),
            'blocks' => $rules['nested'] ?? [],
            'functions' => array_keys($rules['functions'] ?? []),
        ], ExtensionDeclarations::kinds());

        return json_encode($kinds, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n";
    }

    /** The types of setting and field with their options, as the editors offer them: options.json, written and held as declarations.json is. */
    public static function optionsForEditors(): string
    {
        return json_encode(DeclaredOptions::all(), \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @param array<string, mixed> $reference
     *
     * @return array<string, string> what there is, and how much of it where that can change
     */
    public static function lines(array $reference): array
    {
        $lines = [];
        foreach (['keyword' => 'keywords', 'filter' => 'filters', 'test' => 'tests'] as $what => $key) {
            foreach (self::texts($reference[$key] ?? []) as $name) {
                $lines[$what . ' ' . $name] = '';
            }
        }
        foreach (\is_array($reference['functions'] ?? null) ? $reference['functions'] : [] as $function) {
            if (\is_array($function) && \is_string($function['name'] ?? null) && \is_array($function['arguments'] ?? null)) {
                $needs = $function['needs'] ?? null;
                $lines['function ' . $function['name']] = \sprintf('%d to %d arguments, needs %s', self::int($function['arguments'][0] ?? 0), self::int($function['arguments'][1] ?? 0), \is_string($needs) ? $needs : 'nothing');
                $options = self::options($function['name'], \is_string($function['summary'] ?? null) ? $function['summary'] : '');
                if ($options !== '') {
                    $lines['options ' . $function['name']] = $options;
                }
            }
        }
        foreach (ExtensionDeclarations::kinds() as $kind => $rules) {
            $lines['declaration ' . $kind] = $rules['name'] ? 'named' : 'unnamed';
            foreach ($rules['props'] as $option) {
                $lines['declaration ' . $kind . ' option ' . $option] = '';
            }
            foreach ($rules['functions'] ?? [] as $function => $given) {
                $lines['declaration ' . $kind . ' fn ' . $function] = 'given ' . $given;
            }
            foreach ($rules['required'] ?? [] as $function) {
                $lines['declaration ' . $kind . ' requires fn ' . $function] = '';
            }
            if (isset($rules['handler'])) {
                $lines['declaration ' . $kind . ' handler'] = 'given ' . $rules['handler'];
            }
            if ($rules['handler_required'] ?? false) {
                $lines['declaration ' . $kind . ' requires handler'] = '';
            }
            foreach ($rules['nested'] ?? [] as $nested) {
                $lines['declaration ' . $kind . ' holds ' . $nested] = '';
            }
        }
        foreach (ExtensionDeclarations::permissions() as $area => $levels) {
            foreach ($levels ?? ['hosts'] as $level) {
                $lines['permission ' . $area . ': ' . $level] = '';
            }
        }
        foreach (['event' => 'events', 'slot' => 'slots'] as $what => $key) {
            foreach (array_keys(\is_array($reference[$key] ?? null) ? $reference[$key] : []) as $name) {
                $lines[$what . ' ' . $name] = '';
            }
        }
        foreach (ScriptReference::BESIDE as $block) {
            $lines['beside ' . $block] = '';
        }
        foreach (ExtensionDeclarations::SCHEDULES as $schedule) {
            $lines['schedule ' . $schedule] = '';
        }
        foreach ([ScriptFailure::UNAVAILABLE, ScriptFailure::REFUSED, ScriptFailure::ERROR, ScriptFailure::ASSERTION] as $kind) {
            $lines['failure ' . $kind] = '';
        }
        foreach (\is_array($reference['limits'] ?? null) ? $reference['limits'] : [] as $limit => $most) {
            $lines['limit ' . $limit] = (string) self::int($most);
        }
        ksort($lines);

        return $lines;
    }

    /**
     * What changed between the lines kept and the lines there are.
     *
     * @param array<string, string> $before
     * @param array<string, string> $after
     *
     * @return array{breaking: list<string>, added: list<string>} what a script written for the old lines could
     *                                                             break on, and what is new or wider
     */
    public static function changes(array $before, array $after): array
    {
        $breaking = [];
        $added = [];
        foreach ($before as $what => $value) {
            if (!\array_key_exists($what, $after)) {
                // A function a declaration no longer needs asks less of a script.
                if (!str_contains($what, ' requires ')) {
                    $breaking[] = $what . ' is gone';
                }
            } elseif ($after[$what] !== $value) {
                if (self::widens($what, $value, $after[$what])) {
                    $added[] = $what . ' = ' . $after[$what];
                } else {
                    $breaking[] = \sprintf('%s was "%s" and is "%s"', $what, $value, $after[$what]);
                }
            }
        }
        foreach (array_diff_key($after, $before) as $what => $value) {
            // A new keyword is a name scripts may have used; a new requirement of a declaration there was is one
            // they do not meet.
            $declaration = strstr($what, ' requires ', true);
            if ($before !== [] && (str_starts_with($what, 'keyword ') || ($declaration !== false && \array_key_exists($declaration, $before)))) {
                $breaking[] = $what . ' is new';
            } else {
                $added[] = $value === '' ? $what : $what . ' = ' . $value;
            }
        }

        return ['breaking' => $breaking, 'added' => $added];
    }

    /**
     * The kept file's version and lines.
     *
     * @return array{int, array<string, string>}
     */
    public static function kept(string $file = self::FILE): array
    {
        $lines = is_file($file) ? explode("\n", trim((string) file_get_contents($file))) : [];
        $version = (int) substr((string) array_shift($lines), \strlen('version '));
        $kept = [];
        foreach ($lines as $line) {
            [$what, $value] = [...explode(' = ', $line, 2), ''];
            $kept[$what] = $value;
        }

        return [$version, $kept];
    }

    /**
     * The keys of the maps a function takes, as its summary writes its call (`shop.products.search({ sku, words })`):
     * a script that gives one of them breaks when it is no longer taken.
     */
    private static function options(string $name, string $summary): string
    {
        $end = strpos($summary, '): ');
        $call = $end === false ? '' : substr($summary, 0, $end);
        if (!str_starts_with($call, $name . '(') || !str_contains($call, '{')) {
            return '';
        }
        preg_match_all('/[{,]\s*([a-z_][a-z0-9_]*)\??\s*(?=[,}:])/', $call, $keys);

        return implode(', ', array_values(array_unique($keys[1])));
    }

    /** Whether the new value only gives more: more arguments taken or given, more options, a higher limit, the same permission. */
    private static function widens(string $what, string $before, string $after): bool
    {
        if (str_starts_with($what, 'options ')) {
            return array_diff(explode(', ', $before), explode(', ', $after)) === [];
        }
        preg_match_all('/-?\d+/', $before, $was);
        preg_match_all('/-?\d+/', $after, $is);
        if (preg_replace('/-?\d+/', 'n', $before) !== preg_replace('/-?\d+/', 'n', $after) || \count($was[0]) !== \count($is[0])) {
            return false;
        }
        if (str_starts_with($what, 'function ')) {
            return (int) $is[0][0] <= (int) $was[0][0] && (int) $is[0][1] >= (int) $was[0][1];
        }

        return \count($was[0]) === 1 && (int) $is[0][0] >= (int) $was[0][0];
    }

    /** @return list<string> */
    private static function texts(mixed $values): array
    {
        return \is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    private static function int(mixed $value): int
    {
        return \is_int($value) ? $value : 0;
    }
}
