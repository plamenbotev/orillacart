<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\PHPStan\src\Shop\Infrastructure;

/** What NoCodeFromDataRuleTest reads: not loaded, only analysed. */
final class CodeFromData
{
    /**
     * @param class-string<\Countable> $countable
     *
     * @return list<mixed>
     */
    public function made(string $code, string $file, string $name, string $method, string $class, string $countable, \Closure $closure, \ArrayObject $object): array
    {
        return [
            eval($code),
            include $file,
            require_once ABSPATH . '../' . $file,
            $name(),
            \call_user_func($name),
            \call_user_func_array([$object, $method], []),
            $object->{$method}(),
            $class::make(),
            new $class(),
            // Allowed: a file of WordPress, a closure, an object, a class of a known kind.
            require_once ABSPATH . 'wp-admin/includes/plugin.php',
            $closure(),
            $object->count(),
            new $countable(),
            $countable::class,
        ];
    }
}
