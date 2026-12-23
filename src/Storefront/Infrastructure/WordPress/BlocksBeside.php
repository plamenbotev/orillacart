<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Extension\Storefront\ProductBlock;
use OrillaCart\Extension\Storefront\SiteBlock;
use OrillaCart\Extension\Storefront\StandsBeside;
use Psr\Log\LoggerInterface;

/**
 * Where an add-on's block stands by itself (StandsBeside), as WordPress's block hooks take it. Beside the shop's
 * blocks only, and never inside one: a block put into one that is empty would take the place of its default layout.
 */
final readonly class BlocksBeside
{
    public function __construct(private LoggerInterface $logger) {}

    /**
     * @return array<string, 'before'|'after'>
     */
    public function hooks(SiteBlock|ProductBlock $block): array
    {
        if (!$block instanceof StandsBeside) {
            return [];
        }
        $hooks = [];
        foreach ($block->beside() as $name => $side) {
            if (!\WP_Block_Type_Registry::get_instance()->is_registered('orillacart/' . $name) || !\in_array($side, [StandsBeside::BEFORE, StandsBeside::AFTER], true)) {
                $this->logger->warning('The block {block} cannot stand {side} "{name}": the shop has no such block, or it is not a side.', ['block' => $block->id(), 'side' => $side, 'name' => $name]);

                continue;
            }
            $hooks['orillacart/' . $name] = $side;
        }

        return $hooks;
    }
}
