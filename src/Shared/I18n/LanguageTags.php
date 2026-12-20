<?php

declare(strict_types=1);

namespace OrillaCart\Shared\I18n;

/**
 * Which of the shop's languages a list of language tags asks for (BCP 47, as Accept-Language and UCP's
 * context.language write them: "fr-CA, fr;q=0.8, en;q=0.5"). Only a language the shop has is ever chosen; a tag
 * the shop has no language of, or that is not a tag, is passed over.
 */
final class LanguageTags
{
    /** At most this much of the list is read: a header is no place for more. */
    public const int MOST_BYTES = 500;
    public const int MOST_TAGS = 20;

    /**
     * The shop's language the tags ask for first, by their weights (q), then their order: the tag's whole match
     * (fr-CA for fr_CA) before its language alone (fr for fr_FR). Null when none of them is the shop's.
     *
     * @param list<Language> $languages the shop's
     */
    public static function best(string $tags, array $languages): ?Language
    {
        foreach (self::read($tags) as $tag) {
            $primary = explode('-', $tag)[0];
            $whole = null;
            $partly = null;
            foreach ($languages as $language) {
                $locale = strtolower(str_replace('_', '-', $language->locale));
                $code = strtolower(str_replace('_', '-', $language->code));
                if ($tag === $locale || $tag === $code) {
                    $whole ??= $language;
                } elseif ($primary === explode('-', $locale)[0] || $primary === explode('-', $code)[0]) {
                    $partly ??= $language;
                }
            }
            if (($whole ?? $partly) !== null) {
                return $whole ?? $partly;
            }
        }

        return null;
    }

    /**
     * The tags, written lower case with hyphens, the most wanted first; "*", q=0 and what is no tag are left out.
     *
     * @return list<string>
     */
    private static function read(string $tags): array
    {
        if (\strlen($tags) > self::MOST_BYTES) {
            $tags = substr($tags, 0, self::MOST_BYTES);
            // The last entry may be cut in two: it is not read.
            $tags = substr($tags, 0, (int) strrpos($tags, ','));
        }
        $weighed = [];
        foreach (\array_slice(explode(',', $tags), 0, self::MOST_TAGS) as $order => $entry) {
            $parts = array_map(trim(...), explode(';', $entry));
            $tag = strtolower(str_replace('_', '-', array_shift($parts)));
            if (preg_match('/^[a-z]{1,8}(?:-[a-z0-9]{1,8})*$/D', $tag) !== 1) {
                continue;
            }
            $weight = 1.0;
            foreach ($parts as $parameter) {
                if (preg_match('/^q\s*=\s*(0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)$/Di', $parameter, $match) !== 1) {
                    continue 2;
                }
                $weight = (float) $match[1];
            }
            if ($weight > 0) {
                $weighed[] = [$weight, $order, $tag];
            }
        }
        usort($weighed, static fn(array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_column($weighed, 2);
    }
}
