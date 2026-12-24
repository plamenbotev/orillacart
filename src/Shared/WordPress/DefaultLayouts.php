<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/** How the shop's blocks that hold others look before anybody arranges them (HoldsBlocks), by the block's name. */
interface DefaultLayouts
{
    /** The blocks it starts from, as the editor is given them; null for a block that holds none of the shop's choosing. */
    public function of(string $block): ?string;

    /** @return array<string, string> by the block's name */
    public function all(): array;
}
