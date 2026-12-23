<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * What a page of the shop made of blocks shows (design 86), read once by the block of the page while it draws the
 * blocks inside, for every part to draw from.
 */
interface PageData
{
    /**
     * What the parts draw from; null while no such page is being drawn, so a part anywhere else shows nothing.
     *
     * @return array<string, mixed>|null
     */
    public function shown(): ?array;

    /**
     * The same of an example, for the editor, which draws one part at a time and shows no shopper's things.
     *
     * @return array<string, mixed>
     */
    public function example(): array;
}
