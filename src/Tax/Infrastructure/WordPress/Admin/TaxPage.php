<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class TaxPage implements AdminPage
{
    public function slug(): string
    {
        return 'tax';
    }

    public function title(): string
    {
        return __('Tax', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_SETTINGS;
    }

    public function script(): string
    {
        return 'tax';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Settings;
    }

    public function menuOrder(): int
    {
        return 5;
    }
}
