<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class StockPage implements AdminPage
{
    public function slug(): string
    {
        return 'stock';
    }

    public function title(): string
    {
        return __('Stock', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_CATALOG;
    }

    public function script(): string
    {
        return 'stock';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Catalog;
    }

    public function menuOrder(): int
    {
        return 1;
    }
}
