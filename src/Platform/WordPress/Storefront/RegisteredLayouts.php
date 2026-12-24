<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Storefront;

use OrillaCart\Platform\DependencyInjection\TaggedKeyPass;
use OrillaCart\Shared\Container\LocatedServices;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Shared\WordPress\DefaultLayouts;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Shared\WordPress\HookedLayout;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/** The default layouts of the blocks the shop registers, each built when it is asked for. */
final readonly class RegisteredLayouts implements DefaultLayouts
{
    /**
     * @param ServiceLocator<BlockDefinition> $blocks by name
     */
    public function __construct(
        #[AutowireLocator(BlockDefinition::TAG, indexAttribute: TaggedKeyPass::KEY)]
        private ServiceLocator $blocks,
    ) {}

    public function of(string $block): ?string
    {
        $holder = $this->blocks->has($block) ? $this->blocks->get($block) : null;

        return $holder instanceof HoldsBlocks ? HookedLayout::edited($holder->layout()) : null;
    }

    public function all(): array
    {
        $layouts = [];
        foreach (LocatedServices::classes($this->blocks) as $name => $class) {
            $layout = is_a($class, HoldsBlocks::class, true) ? $this->of($name) : null;
            if ($layout !== null) {
                $layouts[$name] = $layout;
            }
        }

        return $layouts;
    }
}
