<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;

/**
 * One part of a customer's account, inside a Customer account block and in any of its sections; nothing for a visitor.
 */
abstract readonly class CustomerPartBlock extends PartBlock
{
    public function __construct(
        protected AccountOnPage $account,
        TemplateRenderer $templates,
    ) {
        parent::__construct($account, $templates);
    }

    public function render(array $attributes, BlockContext $context): string
    {
        return $this->account->isVisitors() ? '' : parent::render($attributes, $context);
    }
}
