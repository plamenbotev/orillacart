<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Translations\TranslatableTypesContract;
use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslatableTypes;
use OrillaCart\Translations\Infrastructure\TaggedTranslatableTypes;
use Symfony\Component\DependencyInjection\Argument\RewindableGenerator;

/** The translatable types as the container gathers them, to the same contract as the tests' (TranslatableTypesInMemoryTest). */
final class TaggedTranslatableTypesTest extends TranslatableTypesContract
{
    protected function types(TranslatableType ...$types): TranslatableTypes
    {
        // As the container gives a tagged list: a generator made again at every look.
        return new TaggedTranslatableTypes(new RewindableGenerator(static function () use ($types): \Generator {
            yield from $types;
        }, \count($types)), new FixedExtensions());
    }
}
