<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

/**
 * The one owner of an extension's template names. An extension's own templates are named `x/<extension>/<path>`,
 * and only the extensions' loader may answer such a name: the shop's and the theme's folders never do, so an
 * extension cannot reach one of the shop's templates (which print what they are given raw, unsandboxed) by a name
 * of its own. A path is an allow-list: lowercase segments of letters, digits, `_`, `.` and `-` that start with a
 * letter, a digit or `_`, ending in `.html.twig`. So no `..`, no `.`, no `\`, no `@` and no empty segment.
 */
final class TemplateNames
{
    public const string PREFIX = 'x/';

    /**
     * How the source of an extension's template is marked (`orillacart-extension:<extension>:<name>`): the sandbox,
     * the budget and the cleaning of what it prints are on for such a source, and its words are its extension's.
     * Only the extensions' loader makes such a path; the shop's and the theme's folders never do.
     */
    private const string SOURCE_MARK = 'orillacart-extension:';

    private const string PATH = '~^(?:[a-z0-9_][a-z0-9_.-]*/)*[a-z0-9_][a-z0-9_.-]*\.html\.twig\z~';

    /** Whether a path is one an extension may give its template, a leading `/` aside (`/card.html.twig`). */
    public static function isPath(string $path): bool
    {
        return preg_match(self::PATH, ltrim($path, '/')) === 1;
    }

    /**
     * The Twig name of an extension's template.
     *
     * @throws \InvalidArgumentException for a path that is not one (isPath)
     */
    public static function of(string $extension, string $path): string
    {
        if (!self::isPath($path) || preg_match('~^[a-z][a-z0-9_]*\z~', $extension) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a name for a template of the extension: write a path in its templates folder such as "card.html.twig", in lowercase letters, digits, _, - and /.', $path));
        }

        return self::PREFIX . $extension . '/' . ltrim($path, '/');
    }

    /**
     * The extension and the path of an extension's template name, or null for a name that is not one.
     *
     * @return array{string, string}|null
     */
    public static function parts(string $name): ?array
    {
        if (!str_starts_with($name, self::PREFIX)) {
            return null;
        }
        $parts = explode('/', substr($name, \strlen(self::PREFIX)), 2);

        return \count($parts) === 2 && preg_match('~^[a-z][a-z0-9_]*\z~', $parts[0]) === 1 && preg_match(self::PATH, $parts[1]) === 1 ? [$parts[0], $parts[1]] : null;
    }

    /**
     * Whether a name is in the extensions' part of the names, as written or as Twig's folders would read it
     * (`\` for `/`, `.` and `..` folded): the shop's and the theme's folders answer none of these.
     */
    public static function isReserved(string $name): bool
    {
        // Twig's main namespace written out is the same folders.
        $name = preg_replace('~^@__main__/~', '', str_replace('\\', '/', $name)) ?? '';
        $written = array_values(array_filter(explode('/', $name), static fn(string $part): bool => $part !== '' && $part !== '.'));
        $folded = [];
        foreach ($written as $part) {
            if ($part === '..') {
                array_pop($folded);
            } else {
                $folded[] = $part;
            }
        }

        return ($written[0] ?? '') === 'x' || ($folded[0] ?? '') === 'x';
    }

    /** The path that marks a template's source as the extension's. */
    public static function sourcePath(string $extension, string $name): string
    {
        return self::SOURCE_MARK . $extension . ':' . $name;
    }

    /** Whether a template's source is marked as an extension's. */
    public static function isExtensionSource(string $path): bool
    {
        return str_starts_with($path, self::SOURCE_MARK);
    }

    /** The extension a template's source is from, by its path; null for one of the plugin's or the theme's. */
    public static function extensionOfSource(string $path): ?string
    {
        if (!self::isExtensionSource($path)) {
            return null;
        }
        $extension = explode(':', substr($path, \strlen(self::SOURCE_MARK)), 2)[0];

        return $extension === '' ? null : $extension;
    }
}
