<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Translations;

use OrillaCart\Tests\Fixtures\Translations\InMemoryTranslations;
use OrillaCart\Tests\Fixtures\Translations\TranslatableTypesContract;
use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslatableTypes;

/** The tests' translatable types, to the same contract as the container's (TaggedTranslatableTypesTest). */
final class TranslatableTypesInMemoryTest extends TranslatableTypesContract
{
    protected function types(TranslatableType ...$types): TranslatableTypes
    {
        return new InMemoryTranslations()->add(...$types);
    }
}
