<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Version;

/**
 * The extension API as add-ons see it, a line per class, constant, case, property and method of
 * OrillaCart\Extension: what tests/Fixtures/Extension/api.txt keeps, so a change to the contract shows in a diff
 * and is never made by the way. bin/extension-api writes the file; ExtensionApiSurfaceTest holds it current.
 */
final class ApiSurface
{
    public const string FILE = __DIR__ . '/api.txt';

    /** The file's text: the API version, then the lines. */
    public static function text(): string
    {
        return 'version ' . Version::CURRENT . "\n" . implode("\n", self::lines()) . "\n";
    }

    /** @return list<string> */
    public static function lines(): array
    {
        $root = \dirname(__DIR__, 3) . '/src/Extension';
        $lines = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $class = 'OrillaCart\\Extension' . str_replace('/', '\\', substr($file->getPathname(), \strlen($root), -4));
            if (class_exists($class) || interface_exists($class) || enum_exists($class) || trait_exists($class)) {
                $lines = [...$lines, ...self::of(new \ReflectionClass($class))];
            }
        }
        sort($lines);

        return $lines;
    }

    /**
     * What changed between two sets of lines.
     *
     * @param list<string> $before
     * @param list<string> $after
     *
     * @return array{breaking: list<string>, added: list<string>} the lines that went or changed in a way an add-on
     *                                                             written for the old ones could break on, and the new ones
     */
    public static function changes(array $before, array $after): array
    {
        $gone = array_values(array_diff($before, $after));
        $added = array_values(array_diff($after, $before));
        $breaking = [];
        foreach ($gone as $line) {
            $now = self::sameMethod($line, $added);
            if ($now === null || !self::onlyAddsOptional($line, $now)) {
                $breaking[] = $line;
            }
        }

        return ['breaking' => $breaking, 'added' => $added];
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return list<string>
     */
    private static function of(\ReflectionClass $class): array
    {
        $name = $class->getName();
        $kind = match (true) {
            $class->isInterface() => 'interface',
            $class->isEnum() => 'enum',
            $class->isTrait() => 'trait',
            default => ($class->isFinal() ? 'final ' : '') . ($class->isAbstract() ? 'abstract ' : '') . ($class->isReadOnly() ? 'readonly ' : '') . 'class',
        };
        $parent = $class->getParentClass();
        $interfaces = $class->getInterfaceNames();
        sort($interfaces);
        $lines = [
            $name . ' is ' . $kind
            . ($parent !== false ? ' extends ' . $parent->getName() : '')
            . ($interfaces !== [] ? ($class->isInterface() ? ' extends ' : ' implements ') . implode(', ', $interfaces) : ''),
        ];
        foreach ($class->getReflectionConstants() as $constant) {
            if (!$constant->isPublic() || $constant->getDeclaringClass()->getName() !== $name) {
                continue;
            }
            if ($constant->isEnumCase()) {
                $value = $constant->getValue();
                $lines[] = $name . '::' . $constant->getName() . ' case' . ($value instanceof \BackedEnum ? ' = ' . json_encode($value->value) : '');
                continue;
            }
            // The version is the one constant meant to change.
            $lines[] = $name . '::' . $constant->getName() . ' const'
                . ($name === Version::class && $constant->getName() === 'CURRENT' ? '' : ' = ' . json_encode($constant->getValue(), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
        }
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getDeclaringClass()->getName() === $name) {
                $lines[] = $name . '::$' . $property->getName() . ': ' . ($property->getType() ?? 'mixed') . ($property->isReadOnly() ? ' readonly' : '') . ($property->isStatic() ? ' static' : '');
            }
        }
        foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_PROTECTED) as $method) {
            if ($method->getDeclaringClass()->getName() !== $name) {
                continue;
            }
            $parameters = array_map(static fn(\ReflectionParameter $parameter): string => ($parameter->getType() ?? 'mixed') . ' '
                . ($parameter->isVariadic() ? '...' : '') . ($parameter->isPassedByReference() ? '&' : '') . '$' . $parameter->getName()
                . ($parameter->isOptional() && !$parameter->isVariadic() ? ' = optional' : ''), $method->getParameters());
            $lines[] = $name . '::' . $method->getName() . '(' . implode(', ', $parameters) . '): ' . ($method->getReturnType() ?? 'mixed')
                . ($method->isStatic() ? ' static' : '') . ($method->isProtected() ? ' protected' : '') . ($method->isFinal() ? ' final' : '');
        }

        return $lines;
    }

    /**
     * @param list<string> $added
     */
    private static function sameMethod(string $line, array $added): ?string
    {
        $open = strpos($line, '(');
        if ($open === false) {
            return null;
        }
        $start = substr($line, 0, $open + 1);

        return array_find($added, static fn(string $candidate): bool => str_starts_with($candidate, $start));
    }

    /** The method takes what it took, then only arguments one may leave out, and gives back what it gave. */
    private static function onlyAddsOptional(string $before, string $after): bool
    {
        [$was, $wasEnd] = self::split($before);
        [$is, $isEnd] = self::split($after);
        if ($wasEnd !== $isEnd || \array_slice($is, 0, \count($was)) !== $was) {
            return false;
        }

        return array_all(\array_slice($is, \count($was)), static fn(string $parameter): bool => str_ends_with($parameter, ' = optional') || str_contains($parameter, ' ...'));
    }

    /** @return array{list<string>, string} the parameters, and what follows the closing bracket */
    private static function split(string $line): array
    {
        $open = (int) strpos($line, '(');
        $close = (int) strrpos($line, '): ');
        $inside = substr($line, $open + 1, $close - $open - 1);

        return [$inside === '' ? [] : explode(', ', $inside), substr($line, $close)];
    }
}
