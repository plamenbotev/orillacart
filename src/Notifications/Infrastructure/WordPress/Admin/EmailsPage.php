<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class EmailsPage implements AdminPage
{
    public function slug(): string
    {
        return 'emails';
    }

    public function title(): string
    {
        return __('Emails', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_SETTINGS;
    }

    public function script(): string
    {
        return 'emails';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Settings;
    }

    public function menuOrder(): int
    {
        return 8;
    }
}
