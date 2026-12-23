<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;

/**
 * A way into an account, inside a Customer account block; nothing for a customer who is in.
 */
abstract readonly class VisitorPartBlock extends PartBlock
{
    public function __construct(
        protected AccountOnPage $account,
        TemplateRenderer $templates,
    ) {
        parent::__construct($account, $templates);
    }

    public function render(array $attributes, BlockContext $context): string
    {
        return $this->account->customer() !== null ? '' : parent::render($attributes, $context);
    }
}
