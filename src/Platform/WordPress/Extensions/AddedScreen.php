<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\ShopMenu;

/** A screen an add-on brought to the Shop menu, checked, with the capability it asks for. */
final readonly class AddedScreen
{
    /** Apart from the shop's own pages and the script extensions' (orillacart-x-). */
    private const string PREFIX = self::SHOP . 'addon-';
    /** What every page of the shop's in the admin starts with. */
    public const string SHOP = ShopMenu::SLUG . '-';

    private function __construct(
        public AdminScreen $screen,
        public string $capability,
    ) {}

    /**
     * @param list<string> $hosts the site's own, in lowercase
     *
     * @throws \LogicException for a screen said wrongly, one that is not staff's, or one whose right no add-on brought
     */
    public static function of(AdminScreen $screen, RegisteredParts $parts, array $hosts): self
    {
        $what = \sprintf('The admin screen "%s"', $screen->id);
        $taken = $parts->screens[$screen->id] ?? null;
        if ($taken !== null) {
            // Not one left out: a link to the second would open the first.
            throw new \LogicException(\sprintf('%s (%s) has the id of another (%s).', $what, $screen->title, $taken->screen->title));
        }
        if (trim($screen->title) === '' || ($screen->menuTitle !== null && trim($screen->menuTitle) === '')) {
            throw new \LogicException(\sprintf('%s has no title to show.', $what));
        }
        foreach ([$screen->script, $screen->style] as $url) {
            if ($url !== null && !self::isOwnFile($url, $hosts)) {
                throw new \LogicException(\sprintf('%s loads "%s", which is not an address on this site, as plugins_url() gives it.', $what, $url));
            }
        }
        $capability = AddedAccess::capability($screen->access, $what, $parts);
        if (!Capability::isStaff($capability)) {
            throw new \LogicException(\sprintf('%s is not staff\'s: name one of the shop\'s rights, or a staff right of the add-on\'s own.', $what));
        }

        return new self($screen, $capability);
    }

    /**
     * Its page in the admin (admin.php?page=…), the handle of its files and the id of the element its script fills.
     *
     * @return non-empty-string
     */
    public function slug(): string
    {
        return self::PREFIX . $this->screen->id;
    }

    /**
     * Whether it is http(s) on one of the site's hosts, or a path from the site's root, in characters every browser
     * reads alike: a "//" or a backslash at the start would be another site.
     *
     * @param list<string> $hosts
     */
    private static function isOwnFile(string $url, array $hosts): bool
    {
        return preg_match('#^(?:https?://([^/:?\#@\\\\\s]+)(?::\d{1,5})?)?/(?!/)[A-Za-z0-9._~%/@+=&?,:-]*\z#i', $url, $parts) === 1
            && (($parts[1] ?? '') === '' || \in_array(strtolower($parts[1]), $hosts, true));
    }
}
