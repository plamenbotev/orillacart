<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class AttributeSetsPage implements AdminPage
{
    public function slug(): string
    {
        return 'attribute-sets';
    }

    public function title(): string
    {
        return __('Attribute sets', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_CATALOG;
    }

    public function script(): string
    {
        return 'attribute-sets';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Attributes;
    }

    public function menuOrder(): int
    {
        return 3;
    }
}
