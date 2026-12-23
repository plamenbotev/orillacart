<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * Which order the account shows, and the way back to all of them.
 */
final readonly class AccountOrderHeadingBlock extends CustomerPartBlock
{
    public function __construct(
        AccountOnPage $account,
        TemplateRenderer $templates,
        private OrderOnPage $orderPage,
    ) {
        parent::__construct($account, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/account-order-heading';
    }

    protected function read(): array
    {
        return ['order' => $this->orderPage->order()];
    }

    protected function sample(): array
    {
        return ['order' => $this->orderPage->example()['order'] ?? null];
    }
}
