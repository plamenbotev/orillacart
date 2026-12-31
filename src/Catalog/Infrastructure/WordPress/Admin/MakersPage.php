<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class MakersPage implements AdminPage
{
    public function slug(): string
    {
        return 'makers';
    }

    public function title(): string
    {
        return __('Makers', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_CATALOG;
    }

    public function script(): string
    {
        return 'makers';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Makers;
    }

    public function menuOrder(): int
    {
        return 5;
    }
}
