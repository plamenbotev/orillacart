<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Ordering\Application\Downloads;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;

/**
 * The files the customer bought.
 */
final readonly class AccountFilesBlock extends CustomerPartBlock
{
    public function __construct(
        AccountOnPage $account,
        TemplateRenderer $templates,
        private Downloads $downloads,
    ) {
        parent::__construct($account, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/account-files';
    }

    protected function read(): array
    {
        return ['downloads' => $this->downloads->ofCustomer($this->account->customer()->id ?? 0)];
    }

    protected function sample(): array
    {
        return ['downloads' => [['order_number' => 1001, 'name' => __('An example file', 'orillacart'), 'product' => __('An example product', 'orillacart'), 'url' => '#', 'remaining' => 3, 'expires_at' => null]]];
    }
}
