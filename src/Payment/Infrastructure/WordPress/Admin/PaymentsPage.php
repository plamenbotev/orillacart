<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class PaymentsPage implements AdminPage
{
    public function slug(): string
    {
        return 'payments';
    }

    public function title(): string
    {
        return __('Payments', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_SETTINGS;
    }

    public function script(): string
    {
        return 'payments';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Settings;
    }

    public function menuOrder(): int
    {
        return 7;
    }
}
