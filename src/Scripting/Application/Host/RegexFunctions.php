<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Host;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;

/**
 * `regex`: regular expressions over text, for what a provider writes in its own shape (a tracking number in a
 * reference, a postcode's parts). Patterns are written `/…/flags` (i, m, s, x; always UTF-8) and run with a ceiling
 * on their work, as `text matches "/…/"` does: see Ops::regex.
 *
 * A match is `{ text, at, groups, named }`: what matched, where it starts (in characters), the numbered groups
 * from 1 (null for one that took no part), and the named ones.
 */
final readonly class RegexFunctions implements HostNamespace
{
    /** The most matches find_all gives, and the most pieces split makes. */
    public const int MOST = 1000;

    public function functions(): array
    {
        // Each only works a value out: none changes the shop or reaches outside it.
        return HostFunction::reading([
            new HostFunction('regex.find', static function (Context $c, mixed $text, mixed $pattern): ?array {
                $subject = Ops::text($text);
                $groups = [];
                $found = Ops::regex(static function (string $php) use ($subject, &$groups): int|false {
                    return preg_match($php, $subject, $groups, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
                }, $pattern);

                return $found === 1 ? $c->bytes(self::match($subject, $groups)) : null;
            }, 2, 2, 'regex.find(text, "/pattern/flags"): the first match, as { text, at, groups, named }, or null'),
            new HostFunction('regex.find_all', static function (Context $c, mixed $text, mixed $pattern): array {
                $subject = Ops::text($text);
                $all = [];
                Ops::regex(static function (string $php) use ($subject, &$all): int|false {
                    return preg_match_all($php, $subject, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
                }, $pattern);

                return $c->bytes(array_map(static fn(array $groups): array => self::match($subject, $groups), \array_slice($all, 0, self::MOST)));
            }, 2, 2, 'regex.find_all(text, "/pattern/flags"): every match, as regex.find gives one (the first 1000)'),
            new HostFunction('regex.replace', static function (Context $c, mixed $text, mixed $pattern, mixed $with): string {
                $subject = Ops::text($text);
                if ($with instanceof \Closure) {
                    $replaced = Ops::regex(static fn(string $php): ?string => preg_replace_callback($php, static fn(array $groups): string => Ops::text(Ops::invoke($with, [self::plainMatch($groups)])), $subject, -1, flags: PREG_UNMATCHED_AS_NULL), $pattern);
                } else {
                    $replacement = Ops::text($with);
                    $replaced = Ops::regex(static fn(string $php): ?string => preg_replace($php, $replacement, $subject), $pattern);
                }
                if (!\is_string($replaced)) {
                    throw new ScriptError('The text could not be replaced');
                }

                return $c->text($replaced);
            }, 3, 3, 'regex.replace(text, "/pattern/flags", with): every match replaced: with a text ($1, ${2} for groups), or fn(match) { … } given { text, groups, named }'),
            new HostFunction('regex.split', static function (Context $c, mixed $text, mixed $pattern): array {
                $subject = Ops::text($text);
                $pieces = Ops::regex(static fn(string $php): array|false => preg_split($php, $subject, self::MOST), $pattern);
                if (!\is_array($pieces)) {
                    throw new ScriptError('The text could not be split');
                }

                return $c->bytes(array_values($pieces));
            }, 2, 2, 'regex.split(text, "/pattern/flags"): the pieces between the matches (at most 1000)'),
        ]);
    }

    /**
     * @param array<int|string, array{?string, int}> $groups what PREG_OFFSET_CAPTURE gives
     *
     * @return array{text: string, at: int, groups: list<?string>, named: array<string, ?string>}
     */
    private static function match(string $subject, array $groups): array
    {
        $plain = [];
        foreach ($groups as $key => [$value]) {
            $plain[$key] = $value;
        }

        return ['at' => mb_strlen(substr($subject, 0, max(0, $groups[0][1])))] + self::plainMatch($plain);
    }

    /**
     * @param array<int|string, ?string> $groups
     *
     * @return array{text: string, groups: list<?string>, named: array<string, ?string>}
     */
    private static function plainMatch(array $groups): array
    {
        $numbered = [];
        $named = [];
        foreach ($groups as $key => $value) {
            if (\is_string($key)) {
                $named[$key] = $value;
            } elseif ($key > 0) {
                $numbered[] = $value;
            }
        }

        return ['text' => (string) ($groups[0] ?? ''), 'groups' => $numbered, 'named' => $named];
    }
}
