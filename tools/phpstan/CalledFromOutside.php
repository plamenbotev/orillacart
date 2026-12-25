<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Shared\WordPress\AsHook;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;

/**
 * What the dead-code detector cannot see being used, because no PHP of ours calls it by name: the extension API
 * (add-ons call it), the methods an attribute of it names, those WordPress calls through #[AsHook], WP-CLI's commands, what compiled scripts call
 * on Ops, and what the Twig templates read.
 */
final class CalledFromOutside extends ReflectionBasedMemberUsageProvider
{
    /** What the PHP that scripts and templates compile to calls. */
    private const array CALLED_BY_COMPILED_CODE = [
        'OrillaCartExtensions\\Scripting\\Domain\\Ops',
        'OrillaCartExtensions\\Scripting\\Application\\Context',
        'OrillaCart\\Platform\\Twig\\TemplateBudgetExtension',
        'OrillaCart\\Platform\\Twig\\ShortcodeFreeVisitor',
    ];

    /** The methods HookRegistrar::hear() is given by their names, for actions named only at run time. */
    private const array HEARD = ['OrillaCart\\Platform\\WordPress\\Extensions\\AddOnListeners' => ['heard', 'heardAny']];

    /** @var array<string, true>|null */
    private ?array $twigNames = null;

    protected function shouldMarkMethodAsUsed(\ReflectionMethod $method): ?VirtualUsageData
    {
        $class = $method->getDeclaringClass();
        $name = $method->getName();

        if (str_starts_with($class->getName(), 'OrillaCart\\Extension\\')) {
            return VirtualUsageData::withNote('the extension API: add-ons call it');
        }
        foreach ($class->getAttributes(AsHook::class) as $attribute) {
            $arguments = $attribute->getArguments();
            if (($arguments['method'] ?? $arguments[1] ?? '__invoke') === $name) {
                return VirtualUsageData::withNote('WordPress calls it through #[AsHook]');
            }
        }
        foreach ($method->getAttributes() as $attribute) {
            if (str_starts_with($attribute->getName(), 'OrillaCart\\Extension\\')) {
                return VirtualUsageData::withNote('the shop calls it by its attribute, in a class given to Registry::add()');
            }
        }
        foreach ($class->getMethods() as $tool) {
            foreach ($tool->getAttributes(Tool::class) as $attribute) {
                if (($attribute->getArguments()['describe'] ?? null) === $name) {
                    return VirtualUsageData::withNote('the shop asks it what a tool\'s call would do');
                }
            }
        }
        if (\in_array($name, self::HEARD[$class->getName()] ?? [], true)) {
            return VirtualUsageData::withNote('HookRegistrar::hear() calls it by its name');
        }
        if ($method->hasPrototype() && str_starts_with($method->getPrototype()->getDeclaringClass()->getName(), 'OrillaCart\\Extension\\')) {
            return VirtualUsageData::withNote('the extension API: add-ons call it through its interface');
        }
        if (!$method->isPublic()) {
            return null;
        }
        if (str_ends_with($class->getShortName(), 'Command')) {
            return VirtualUsageData::withNote('a WP-CLI subcommand');
        }
        if (\in_array($class->getName(), self::CALLED_BY_COMPILED_CODE, true)) {
            return VirtualUsageData::withNote('compiled scripts and templates call it');
        }
        if (str_starts_with($class->getName(), 'OrillaCart\\Tests\\')) {
            return VirtualUsageData::withNote('a test double, called by the name a test gives');
        }
        if (!$method->isStatic() && isset($this->twigNames()[strtolower((string) preg_replace('/^(get|is|has)(?=[A-Z])/', '', $name))])) {
            return VirtualUsageData::withNote('a template reads a member of this name');
        }

        return null;
    }

    protected function shouldMarkConstantAsUsed(\ReflectionClassConstant $constant): ?VirtualUsageData
    {
        return str_starts_with($constant->getDeclaringClass()->getName(), 'OrillaCart\\Extension\\')
            ? VirtualUsageData::withNote('the extension API: add-ons read it')
            : null;
    }

    protected function shouldMarkPropertyAsRead(\ReflectionProperty $property): ?VirtualUsageData
    {
        $class = $property->getDeclaringClass()->getName();
        if (str_starts_with($class, 'OrillaCart\\Extension\\')) {
            return VirtualUsageData::withNote('the extension API: add-ons read it');
        }
        if (!$property->isPublic()) {
            return null;
        }
        if (str_contains($class, '\\Dto\\') || str_starts_with($class, 'OrillaCart\\Tests\\')) {
            return VirtualUsageData::withNote('the serializer writes it into the answer');
        }
        if ($property->getDeclaringClass()->isSubclassOf(\Throwable::class) || str_contains($class, '\\Event\\')) {
            return VirtualUsageData::withNote('what an exception or an event says of itself, for whoever catches or hears it');
        }

        return isset($this->twigNames()[strtolower($property->getName())])
            ? VirtualUsageData::withNote('a template reads a member of this name')
            : null;
    }

    protected function shouldMarkEnumCaseAsUsed(\ReflectionEnumUnitCase $enumCase): ?VirtualUsageData
    {
        return str_starts_with($enumCase->getDeclaringClass()->getName(), 'OrillaCart\\Tests\\')
            ? VirtualUsageData::withNote('a test double')
            : null;
    }

    protected function shouldMarkPropertyAsWritten(\ReflectionProperty $property): ?VirtualUsageData
    {
        $class = $property->getDeclaringClass()->getName();

        return str_starts_with($class, 'OrillaCart\\Extension\\') || ($property->isPublic() && str_contains($class, '\\Dto\\'))
            ? VirtualUsageData::withNote('add-ons or the serializer fill it')
            : null;
    }

    /**
     * Every name a template reads after a dot (`order.total`, `line.isFree()`), lower-cased: Twig tries the name,
     * then its get/is/has forms.
     *
     * @return array<string, true>
     */
    private function twigNames(): array
    {
        if ($this->twigNames !== null) {
            return $this->twigNames;
        }
        $names = [];
        $root = \dirname(__DIR__, 2);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'twig') {
                continue;
            }
            preg_match_all('/\.([A-Za-z_][A-Za-z0-9_]*)/', (string) file_get_contents($file->getPathname()), $found);
            foreach ($found[1] as $name) {
                $names[strtolower((string) preg_replace('/^(get|is|has)(?=[A-Z])/', '', $name))] = true;
            }
        }

        return $this->twigNames = $names;
    }
}
