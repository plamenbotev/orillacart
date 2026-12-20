<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Security;

/**
 * The rights the views in an answer need (#[Shows]): the answer's own, and those of every view it holds, however
 * deep. Only public properties are read: they are what the answer's JSON is made of. Views already made plain
 * data (NamesShownRights) name the rights they needed themselves.
 */
final class ShownRights
{
    /** @var array<class-string, array{?string, array<string, string>}> each class's own right and its properties' */
    private static array $classes = [];

    /** @return list<string> */
    public static function of(mixed $data): array
    {
        $rights = [];
        self::collect($data, $rights, 0);

        return array_keys($rights);
    }

    /** @param array<string, true> $rights */
    private static function collect(mixed $data, array &$rights, int $depth): void
    {
        // Views are trees a few levels deep; a cycle or a runaway structure stops here rather than looping.
        if ($depth > 32) {
            return;
        }
        if (\is_array($data)) {
            foreach ($data as $value) {
                self::collect($value, $rights, $depth + 1);
            }

            return;
        }
        if (!\is_object($data)) {
            return;
        }
        if ($data instanceof NamesShownRights) {
            foreach ($data->shownRights() as $right) {
                $rights[$right] = true;
            }

            return;
        }
        [$own, $properties] = self::rightsOf($data::class);
        if ($own !== null) {
            $rights[$own] = true;
        }
        foreach (get_object_vars($data) as $name => $value) {
            if (isset($properties[$name]) && $value !== null && $value !== [] && $value !== '') {
                $rights[$properties[$name]] = true;
            }
            if (\is_array($value) || \is_object($value)) {
                self::collect($value, $rights, $depth + 1);
            }
        }
    }

    /**
     * @param class-string $class
     *
     * @return array{?string, array<string, string>}
     */
    private static function rightsOf(string $class): array
    {
        if (isset(self::$classes[$class])) {
            return self::$classes[$class];
        }
        $reflection = new \ReflectionClass($class);
        $own = null;
        foreach ($reflection->getAttributes(Shows::class) as $attribute) {
            $own = $attribute->newInstance()->needs();
        }
        $properties = [];
        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            foreach ($property->getAttributes(Shows::class) as $attribute) {
                $right = $attribute->newInstance()->needs();
                if ($right !== null) {
                    $properties[$property->getName()] = $right;
                }
            }
        }

        return self::$classes[$class] = [$own, $properties];
    }
}
