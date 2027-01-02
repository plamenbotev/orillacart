<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Security;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ServerOperator;
use PHPUnit\Framework\TestCase;

/**
 * Who runs the server: on a network of sites, the network's administrator and not a site's.
 */
final class ServerOperatorTest extends TestCase
{
    public function testOnANetworkOfSitesTheOperatorIsTheNetworksAdministrator(): void
    {
        self::assertSame('manage_options', ServerOperator::needs(network: false));
        self::assertSame('manage_network_options', ServerOperator::needs(network: true));
    }

    public function testNoRoleOfTheShopGivesIt(): void
    {
        self::assertFalse(Capability::isStaff(ServerOperator::RIGHT));
        self::assertFalse(Capability::covers([Capability::MANAGE_SHOP, ...Capability::rights()], ServerOperator::RIGHT), 'a full manager holds it only as WordPress says');
        self::assertNull(Capability::named(Capability::word(ServerOperator::RIGHT)), 'and no add-on names it');
    }
}
