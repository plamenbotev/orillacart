<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

final readonly class ReportsPage implements AdminPage
{
    public function slug(): string
    {
        return 'reports';
    }

    public function title(): string
    {
        return __('Reports', 'orillacart');
    }

    public function capability(): string
    {
        return Capability::VIEW_REPORTS;
    }

    public function script(): string
    {
        return 'reports';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Reports;
    }

    public function menuOrder(): int
    {
        return 1;
    }
}
