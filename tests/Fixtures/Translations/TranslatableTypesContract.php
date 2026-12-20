<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslatableTypes;
use PHPUnit\Framework\TestCase;

/**
 * What every list of the areas' translatable types does, the container's and the tests' alike (PLAN 1160): each
 * found by its name, none for a name no area gave.
 */
abstract class TranslatableTypesContract extends TestCase
{
    /** The list of these types, as the side makes it. */
    abstract protected function types(TranslatableType ...$types): TranslatableTypes;

    public function testEachTypeIsFoundByItsNameAndNoneForAnother(): void
    {
        $colour = self::type('c1160_colour', ['name' => 60]);
        $size = self::type('c1160_size', ['name' => 40, 'description' => 1000]);
        $types = $this->types($colour, $size);

        self::assertSame($colour, $types->get('c1160_colour'));
        self::assertSame($size, $types->get('c1160_size'));
        self::assertNull($types->get('c1160_weight'));
        self::assertNull($types->get('C1160_COLOUR'), 'by its name as given');
    }

    /** @param array<string, int> $fields */
    private static function type(string $name, array $fields): TranslatableType
    {
        return new readonly class ($name, $fields) implements TranslatableType {
            /** @param array<string, int> $fields */
            public function __construct(private string $name, private array $fields) {}

            public function type(): string
            {
                return $this->name;
            }

            public function fields(): array
            {
                return $this->fields;
            }
        };
    }
}
