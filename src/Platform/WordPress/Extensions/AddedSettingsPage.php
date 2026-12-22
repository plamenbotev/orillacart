<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** An add-on's screen among the tabs of Shop › Settings (Admin\AdminScreen::$settings), after the shop's own. */
#[Exclude]
final readonly class AddedSettingsPage implements AdminPage
{
    public function __construct(public AddedScreen $added) {}

    public function slug(): string
    {
        return substr($this->added->slug(), \strlen(AddedScreen::SHOP));
    }

    public function title(): string
    {
        return $this->added->screen->menuTitle ?? $this->added->screen->title;
    }

    public function capability(): string
    {
        return $this->added->capability;
    }

    public function script(): string
    {
        return $this->slug();
    }

    public function group(): MenuGroup
    {
        return MenuGroup::Settings;
    }

    public function menuOrder(): int
    {
        return 1000;
    }
}
