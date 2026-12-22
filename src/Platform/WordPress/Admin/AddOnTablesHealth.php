<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Admin;

use OrillaCart\Platform\WordPress\Extensions\AddOnTables;
use OrillaCart\Shared\WordPress\HealthCheck;
use OrillaCart\Shared\WordPress\HealthStatus;

/** Whether the tables add-ons bring are up to date: an add-on whose own failed is left out until they are (design 84). */
final readonly class AddOnTablesHealth implements HealthCheck
{
    public function __construct(private AddOnTables $tables) {}

    public static function id(): string
    {
        return 'addon_tables';
    }

    public static function label(): string
    {
        return __('The add-ons’ own database tables', 'orillacart');
    }

    public function check(): HealthStatus
    {
        $failed = $this->tables->failures();
        if ($failed === []) {
            return HealthStatus::good(__('The add-ons’ own tables are up to date', 'orillacart'));
        }

        return HealthStatus::critical(
            \sprintf(
                /* translators: %d: how many add-ons */
                _n('%d add-on is left out of the shop: its database tables could not be updated', '%d add-ons are left out of the shop: their database tables could not be updated', \count($failed), 'orillacart'),
                \count($failed),
            ),
            __('The rest of the shop works. It is tried again every ten minutes, or at once with "wp orillacart migrate"; tell the add-on’s makers what failed:', 'orillacart') . ' ' . implode(' ', $failed),
        );
    }

    public function info(): array
    {
        $failed = $this->tables->failures();

        return ['addon_tables' => ['label' => __('Add-ons whose own tables failed', 'orillacart'), 'value' => $failed === [] ? '0' : implode(', ', array_keys($failed))]];
    }
}
