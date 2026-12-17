<?php

declare(strict_types=1);

namespace OrillaCart\Inventory\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class StockroomsPage implements AdminPage
{
    public function slug(): string
    {
        return 'stockrooms';
    }

    public function title(): string
    {
        return __('Stockrooms', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_CATALOG;
    }

    public function script(): string
    {
        return 'stockrooms';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Catalog;
    }

    public function menuOrder(): int
    {
        return 2;
    }
}
