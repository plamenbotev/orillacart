<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

/** Loads a companion's classes from its folder, by the namespaces its manifest gives (design 81). */
final class CompanionClasses
{
    /** @var array<string, true> the companions' folders whose classes load, once each in a process */
    private static array $registered = [];

    public static function autoload(Companion $companion): void
    {
        // However many sites of a network find it.
        if (isset(self::$registered[$companion->dir])) {
            return;
        }
        self::$registered[$companion->dir] = true;
        spl_autoload_register(static function (string $class) use ($companion): void {
            $file = $companion->classFile($class);
            if ($file !== null && is_file($file)) {
                require_once $file;
            }
        });
    }
}
