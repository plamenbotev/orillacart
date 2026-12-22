<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Data\Tables;
use OrillaCart\Platform\Doctrine\DatabaseConfig;

/**
 * What an add-on's tables are called on this site: wp_orillacart_addon_bookings_appointments. Under the shop's own
 * prefix, so they lie where the site's shop tables do (design 54) and go with them, and apart from the shop's by
 * "addon_". Beside the shop's tables, so a later version of the API could let one refer to an order or a product of the
 * shop's by a foreign key; it does not now. The add-on's name has no underscore, so no two add-ons' tables can meet.
 */
final readonly class TableNames
{
    private const string ADDON = 'addon_';

    /**
     * @param string $sitePrefix WordPress's, for the site: "wp_"
     * @param list<string> $names the tables the add-on's steps name: no others are its own
     */
    public function __construct(
        private string $sitePrefix,
        private string $addOn,
        private array $names,
    ) {}

    public static function of(Tables $tables, string $sitePrefix): self
    {
        return new self($sitePrefix, $tables->name, $tables->names());
    }

    /** What all the tables of an add-on's begin with. */
    public static function prefix(string $sitePrefix, string $addOn): string
    {
        return $sitePrefix . DatabaseConfig::TABLE_PREFIX_SUFFIX . self::ADDON . $addOn . '_';
    }

    /**
     * Whether one of the tables under the shop's prefix is an add-on's: no migration of the shop's makes or drops it.
     * The shop's own addon_records and addon_fields name no add-on.
     */
    public static function isAddOns(string $table, string $shopPrefix): bool
    {
        return preg_match('/\A' . preg_quote($shopPrefix . self::ADDON, '/') . '[a-z0-9]+_/', $table) === 1;
    }

    public function full(string $name): string
    {
        if (!\in_array($name, $this->names, true)) {
            throw new \LogicException(\sprintf('No step of "%s" makes a table "%s".', $this->addOn, $name));
        }

        return self::prefix($this->sitePrefix, $this->addOn) . $name;
    }

    /** The SQL with its {tables} written as this site has them. */
    public function fill(string $sql): string
    {
        return preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn(array $named): string => '`' . $this->full($named[1]) . '`', $sql)
            ?? throw new \LogicException('The SQL is not text the shop can read.');
    }
}
