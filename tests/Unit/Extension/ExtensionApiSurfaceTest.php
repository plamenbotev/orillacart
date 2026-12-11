<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Tests\Fixtures\Extension\ApiSurface;
use PHPUnit\Framework\TestCase;

final class ExtensionApiSurfaceTest extends TestCase
{
    public function testTheKeptApiIsTheOneTheCodeHas(): void
    {
        self::assertSame(
            file_get_contents(ApiSurface::FILE),
            ApiSurface::text(),
            'src/Extension changed. Run bin/extension-api: it refuses what would break add-ons and asks for a higher Version::CURRENT for what is new.',
        );
    }

    public function testAMemberThatGoesOrChangesBreaksAddOns(): void
    {
        $before = [
            'A is interface',
            'A::pay(string $id): bool',
            'A::NAME const = "a"',
            'A::find(int $id): ?string',
        ];

        self::assertSame(
            ['breaking' => ['A::pay(string $id): bool'], 'added' => []],
            ApiSurface::changes($before, ['A is interface', 'A::NAME const = "a"', 'A::find(int $id): ?string']),
            'a method that goes',
        );
        self::assertSame(
            ['A::pay(string $id): bool', 'A::NAME const = "a"', 'A::find(int $id): ?string'],
            ApiSurface::changes($before, ['A is interface', 'A::NAME const = "b"', 'A::find(string $id): ?string', 'A::pay(string $id): int'])['breaking'],
            'a constant with another value, an argument and an answer of another type',
        );
        self::assertSame(
            ['A::find(int $id): ?string'],
            ApiSurface::changes($before, ['A is interface', 'A::pay(string $id): bool', 'A::NAME const = "a"', 'A::find(int $id, string $locale): ?string'])['breaking'],
            'a new argument one must give',
        );
    }

    public function testWhatIsOnlyAddedBreaksNothing(): void
    {
        $before = ['A is interface', 'A::find(int $id): ?string'];
        $after = ['A is interface', 'A::find(int $id, ?string $locale = optional, string ...$more): ?string', 'A::all(): array', 'B is final class'];

        self::assertSame(
            ['breaking' => [], 'added' => ['A::find(int $id, ?string $locale = optional, string ...$more): ?string', 'A::all(): array', 'B is final class']],
            ApiSurface::changes($before, $after),
            'arguments one may leave out, a new method, a new class',
        );
    }
}
