<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

use Psr\Container\ContainerInterface;

/**
 * The network's other shops, for what concerns a network user on every site: their account is the network's, and
 * each shop keeps what it knows of them in its own tables. Nothing on a single site.
 */
interface OtherShops
{
    /**
     * Runs the step as each other site of the network that runs the shop, with that site's container; a shop
     * whose tables are behind the files' build is brought up first.
     *
     * @param \Closure(ContainerInterface): void $step
     */
    public function each(\Closure $step): void;

    /**
     * Whether another site of the network still keeps a shop's data: its tables and settings, with the plugin on
     * there or not, as a site does whose owner did not ask for the data to go with the plugin. What the sites share
     * (a mark on the network's accounts) stays for as long as one of them does. Never on a single site.
     */
    public function keepData(): bool;
}
