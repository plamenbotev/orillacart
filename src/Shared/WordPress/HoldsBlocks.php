<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * A block the owner arranges other blocks in (design 86): a page of the shop, or one of the states a page shows in
 * turn. WordPress leaves the blocks inside to it (skip_inner_blocks): it draws them itself, with
 * BlockContext::inside() or ::state(), so that what is not shown is never rendered. Its layout is the one owner of
 * how it looks before anybody arranges it: a block that holds nothing shows it, and the editor starts from it.
 */
interface HoldsBlocks extends BlockDefinition
{
    /** The blocks it holds by default, as a page's content writes them. */
    public function layout(): string;
}
