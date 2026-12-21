<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Container;

/**
 * Whether a class is the plugin's own. Not by "OrillaCart\" alone: the release renames its libraries into
 * OrillaCart\Vendor\ (scoper.inc.php's prefix), so a Symfony or Doctrine class starts with it too there, and only
 * there, where a test does not look.
 */
final class PluginClasses
{
    /** The namespace the release moves its libraries into: scoper.inc.php takes its prefix from here. */
    public const string LIBRARIES = 'OrillaCart\\Vendor\\';

    public static function owns(string $class): bool
    {
        $class = ltrim($class, '\\');

        return str_starts_with($class, 'OrillaCart\\') && !str_starts_with($class, self::LIBRARIES);
    }
}
