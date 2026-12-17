<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class CouponsPage implements AdminPage
{
    public function slug(): string
    {
        return 'coupons';
    }

    public function title(): string
    {
        return __('Coupons', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_MARKETING;
    }

    public function script(): string
    {
        return 'coupons';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Marketing;
    }

    public function menuOrder(): int
    {
        return 1;
    }
}
