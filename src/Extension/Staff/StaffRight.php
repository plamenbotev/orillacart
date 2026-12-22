<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Staff;

/**
 * A right of the add-on's own that the owner gives to staff roles, beside the shop's (Settings › Advanced › Staff
 * roles). No role holds it but a full manager's until then. Its routes (Rest\Route) and admin screens
 * (Admin\AdminScreen) name it; elsewhere the add-on asks WordPress:
 * current_user_can('orillacart_addon_' . $name). Since version 41.
 */
final readonly class StaffRight
{
    /**
     * @param string $name   unique in the shop, so start it with the add-on's: lowercase letters, digits and underscores, up to 40
     * @param string $label  what the owner reads, translated: "Bookings"
     * @param string $covers what it lets staff do, in a sentence, translated
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $covers,
    ) {}
}
