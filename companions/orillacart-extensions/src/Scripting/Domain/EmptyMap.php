<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * `{}`: a map with nothing in it yet. PHP has one array for lists and maps, and an empty one is a list, which JSON
 * writes `[]`; an API that wants an object refuses that. A script's `{}` (and JSON's `{}` parsed) is this value
 * instead: empty and a map, written `{}`. Setting a key makes it an array as any other map; the host gets `[]`
 * where it takes a value as an argument, and `{}` inside what it writes as JSON.
 */
final class EmptyMap implements \JsonSerializable
{
    private static ?self $instance = null;

    private function __construct() {}

    public static function value(): self
    {
        return self::$instance ??= new self();
    }

    public function jsonSerialize(): \stdClass
    {
        return new \stdClass();
    }
}
