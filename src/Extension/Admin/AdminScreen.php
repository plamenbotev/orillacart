<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Admin;

use OrillaCart\Extension\Rest\Access;

/**
 * A screen of the add-on's own in the Shop menu (Registry::adminScreen()). The shop prints its heading and an empty
 * element with the id "orillacart-addon-{id}", which the script fills, and loads the script there only, under that same
 * handle. Since version 42.
 */
final readonly class AdminScreen
{
    /**
     * @param string        $id           unique in the shop, so start it with the add-on's name: lowercase letters, digits and underscores, up to 40
     * @param string        $title        the page's heading, translated
     * @param Access|string $access       which staff may open it: one of the shop's rights, or the name of a staff right of the
     *                                    add-ons' own (Staff\StaffRight); never Anyone or Customer
     * @param string        $script       the script's address on this site, as plugins_url() gives it
     * @param list<non-empty-string> $dependencies the handles of WordPress's scripts it needs, such as wp-element and wp-api-fetch
     * @param string        $version      changes when the files do, so browsers load them anew
     * @param string|null   $style        the stylesheet's address on this site
     * @param string|null   $menuTitle    what the menu says, translated, where the heading is too long for it
     */
    public function __construct(
        public string $id,
        public string $title,
        public Access|string $access,
        public string $script,
        public array $dependencies = [],
        public string $version = '',
        public ?string $style = null,
        public ?string $menuTitle = null,
    ) {}
}
