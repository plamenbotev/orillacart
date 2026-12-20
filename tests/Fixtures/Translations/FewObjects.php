<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Shared\Domain\Text;
use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\Dto\TranslationPackage;
use OrillaCart\Translations\Application\TranslationPackageSource;

/** A source of packages that lists all its ids at once, as one with few objects does: each has a name to translate. */
class FewObjects implements TranslationPackageSource
{
    /** @param list<int> $ids */
    public function __construct(
        private readonly string $kind,
        protected readonly array $ids,
    ) {}

    public function kind(): string
    {
        return $this->kind;
    }

    public function title(): string
    {
        return $this->kind;
    }

    /** None for an id that is not one of its objects, as an area's source gives none for one that is gone. */
    public function package(int $id): ?TranslationPackage
    {
        if (!\in_array($id, $this->ids, true)) {
            return null;
        }

        return TranslationPackage::of($this->kind, $id, "{$this->kind} {$id}", [new PackageString($this->kind, $id, 'name', "{$this->kind} {$id}", new Text('Name'))]);
    }

    public function ids(): iterable
    {
        return $this->ids;
    }
}
