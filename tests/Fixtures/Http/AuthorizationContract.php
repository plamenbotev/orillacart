<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Http;

use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use PHPUnit\Framework\TestCase;

/**
 * Who the request is and what they may do, as WordPress answers and as the tests' fake does (PLAN 1160): a visitor
 * is no one and holds nothing, a user holds what they were given and what it gives of the shop's rights (design 78:
 * a full manager every right, changing includes looking), and nothing else. A fake that allowed more would hide a
 * route or a view that lets the wrong person in.
 */
abstract class AuthorizationContract extends TestCase
{
    abstract protected function authorization(): Authorization;

    /** The request is a visitor's. */
    abstract protected function asVisitor(): void;

    /**
     * The request is a signed-in user's, who holds these capabilities outright and nothing else.
     *
     * @param list<string> $capabilities
     *
     * @return int the user's id
     */
    abstract protected function asUser(array $capabilities): int;

    public function testAVisitorIsNoOneAndMayDoNothing(): void
    {
        // Signed out: what the user held is not the visitor's.
        $this->asUser([Capability::MANAGE_SHOP, Capability::ACCOUNT]);
        $this->asVisitor();
        $authorization = $this->authorization();

        self::assertFalse($authorization->isLoggedIn());
        self::assertNull($authorization->userId());
        foreach ([Capability::ACCOUNT, Capability::MANAGE_SHOP, Capability::VIEW_ORDERS, 'manage_options', ''] as $capability) {
            self::assertFalse($authorization->isGranted($capability), $capability);
        }
    }

    public function testAUserIsThemselvesAndHoldsWhatTheyWereGivenAndWhatItGives(): void
    {
        $id = $this->asUser([Capability::ACCOUNT, Capability::ORDERS]);
        $authorization = $this->authorization();

        self::assertTrue($authorization->isLoggedIn());
        self::assertSame($id, $authorization->userId());
        foreach ([Capability::ACCOUNT, Capability::ORDERS, Capability::VIEW_ORDERS, Capability::STAFF] as $capability) {
            self::assertTrue($authorization->isGranted($capability), "{$capability}: given, or given by what was");
        }
        foreach ([Capability::REFUNDS, Capability::SETTINGS, Capability::VIEW_SETTINGS, Capability::MANAGE_SHOP, 'manage_options', 'READ', ''] as $capability) {
            self::assertFalse($authorization->isGranted($capability), "{$capability}: not given");
        }
    }

    public function testAFullManagerHoldsEveryRightOfTheShopAndNothingOfTheSite(): void
    {
        $this->asUser([Capability::MANAGE_SHOP]);
        $authorization = $this->authorization();

        foreach (Capability::all() as $capability) {
            self::assertTrue($authorization->isGranted($capability), $capability);
        }
        self::assertFalse($authorization->isGranted('manage_options'));
    }

    public function testAUserGivenNothingHoldsNothing(): void
    {
        $id = $this->asUser([]);
        $authorization = $this->authorization();

        self::assertTrue($authorization->isLoggedIn());
        self::assertSame($id, $authorization->userId());
        foreach ([Capability::ACCOUNT, Capability::STAFF, Capability::VIEW_ORDERS] as $capability) {
            self::assertFalse($authorization->isGranted($capability), $capability);
        }
    }
}
