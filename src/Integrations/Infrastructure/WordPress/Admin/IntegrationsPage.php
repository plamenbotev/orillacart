<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class IntegrationsPage implements AdminPage
{
    public function slug(): string
    {
        return 'integrations';
    }

    public function title(): string
    {
        return __('Integrations', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_EXTENSIONS;
    }

    public function script(): string
    {
        return 'integrations';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Settings;
    }

    public function menuOrder(): int
    {
        return 10;
    }
}
