<?php

declare(strict_types=1);

namespace CompanionExample\Notes\Infrastructure\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;

/** A screen of the example companion, in the core's Shop menu, with its script from the companion's build. */
final readonly class ExamplePage implements AdminPage
{
    public function slug(): string
    {
        return 'companion-example';
    }

    public function title(): string
    {
        return 'Example companion';
    }

    public function capability(): string
    {
        return Capability::MANAGE_SHOP;
    }

    public function script(): string
    {
        return 'companion-example';
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Settings;
    }

    public function menuOrder(): int
    {
        return 99;
    }
}
