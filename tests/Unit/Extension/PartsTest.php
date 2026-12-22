<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Extension\Parts;
use OrillaCart\Extension\Registry;
use PHPUnit\Framework\TestCase;

final class PartsTest extends TestCase
{
    public function testItNamesEveryPartTheRegistryGivesForNothing(): void
    {
        $given = [];
        foreach (new \ReflectionClass(Registry::class)->getMethods() as $method) {
            $type = $method->getReturnType();
            if ($method->getNumberOfParameters() === 0 && $type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $given[$type->getName()] = $method->getName();
            }
        }

        self::assertEqualsCanonicalizing($given, Parts::all());
        self::assertEqualsCanonicalizing(array_keys($given), array_keys(Parts::all()));
    }
}
