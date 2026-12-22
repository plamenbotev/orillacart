<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * A map whose keys happen to be 0, 1, 2… in that order. PHP has one array for lists and maps and would take this
 * one for a list: `counts[3] = 1` would be refused as a hole, `merge` would join where it should replace, and JSON
 * would write `[…]`. A map made as a map (`{}` filled key by key, `group_by`, a JSON object) is kept in this value
 * while its keys are such, and is a plain array as any other map once they are not; with EmptyMap, its case of no
 * keys, it is what tells a map from a list. The host gets the array where it takes a value as an argument.
 */
final readonly class NumberedMap
{
    /** @param non-empty-list<mixed> $items */
    public function __construct(public array $items) {}
}
