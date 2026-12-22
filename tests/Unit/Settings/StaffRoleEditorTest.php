<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Extension\Staff\StaffRight;
use OrillaCart\Settings\Application\StaffRoleEditor;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Shared\InMemoryStaffRoleStore;
use PHPUnit\Framework\TestCase;

final class StaffRoleEditorTest extends TestCase
{
    private InMemoryStaffRoleStore $store;
    private StaffRoleEditor $editor;
    private FixedExtensions $extensions;

    protected function setUp(): void
    {
        $this->store = new InMemoryStaffRoleStore();
        $this->editor = new StaffRoleEditor($this->store, $this->extensions = new FixedExtensions());
    }

    public function testTheOwnerMakesARoleOfTheShopsRights(): void
    {
        $slug = $this->editor->add('  Returns   clerk ', [Capability::VIEW_ORDERS, Capability::REFUNDS, Capability::REFUNDS]);

        self::assertSame(['Returns clerk', [Capability::VIEW_ORDERS, Capability::REFUNDS], false], [$this->store->roles[$slug]['name'], $this->store->roles[$slug]['rights'], $this->store->roles[$slug]['shipped']]);
    }

    public function testARoleHoldsNothingButTheShopsRights(): void
    {
        foreach ([['manage_options'], ['edit_users'], [Capability::MANAGE_SHOP], [Capability::STAFF], [Capability::ORDERS, 'install_plugins'], [42], []] as $rights) {
            try {
                $this->editor->add('Too much', $rights);
                self::fail('A role was made with ' . json_encode($rights));
            } catch (RuleViolation $e) {
                self::assertContains($e->errorCode, ['orillacart_unknown_right', 'orillacart_empty_role']);
            }
        }
        self::assertCount(1, $this->store->roles);
    }

    public function testARoleNeedsANameOfItsOwn(): void
    {
        foreach (['', '   ', str_repeat('a', 61), 'order DESK'] as $name) {
            try {
                $this->editor->add($name, [Capability::ORDERS]);
                self::fail("A role was named \"{$name}\".");
            } catch (RuleViolation $e) {
                self::assertContains($e->errorCode, ['orillacart_invalid_role_name', 'orillacart_role_name_taken']);
            }
        }
        // Its own name is no clash when it is changed.
        $this->editor->change('orillacart_order_desk', 'Order desk', [Capability::ORDERS]);
        self::assertSame([Capability::ORDERS], $this->store->roles['orillacart_order_desk']['rights']);
    }

    public function testARoleSomeoneHasIsNotRemovedUnderThemAndAShippedOneIsPutBack(): void
    {
        $slug = $this->editor->add('Returns clerk', [Capability::VIEW_ORDERS]);
        $this->store->heldBy($slug, 2);
        try {
            $this->editor->remove($slug);
            self::fail('Two people were left with no role.');
        } catch (RuleViolation $e) {
            self::assertSame('orillacart_role_in_use', $e->errorCode);
        }
        $this->store->heldBy($slug, 0);
        $this->editor->remove($slug);
        self::assertArrayNotHasKey($slug, $this->store->roles);

        $this->editor->change('orillacart_order_desk', 'Order desk', [Capability::VIEW_ORDERS]);
        $this->editor->restore('orillacart_order_desk');
        self::assertContains(Capability::ORDERS, $this->store->roles['orillacart_order_desk']['rights']);
        foreach (['remove' => 'orillacart_order_desk', 'restore' => 'orillacart_no_such', 'change' => 'orillacart_shop_manager'] as $what => $role) {
            try {
                match ($what) {
                    'change' => $this->editor->change($role, 'Everything', [Capability::ORDERS]),
                    'remove' => $this->editor->remove($role),
                    'restore' => $this->editor->restore($role),
                };
                self::fail("{$what} {$role}");
            } catch (RuleViolation $e) {
                self::assertSame('orillacart_unknown_role', $e->errorCode);
            }
        }
    }

    public function testARoleIsGivenAnAddOnsRightAndKeepsItWhileTheAddOnIsOff(): void
    {
        $right = Capability::added('bookings_manage');
        $this->extensions->staffRights = [new StaffRight('bookings_manage', 'Bookings', 'Moves appointments.')];
        $slug = $this->editor->add('Front desk', [$right]);
        self::assertSame([['right' => $right, 'name' => 'Bookings', 'covers' => 'Moves appointments.']], $this->editor->all()['added']);

        $this->extensions->staffRights = [];
        $this->editor->change($slug, 'Front desk', [Capability::VIEW_ORDERS]);
        self::assertSame([Capability::VIEW_ORDERS, $right], $this->store->roles[$slug]['rights'], 'the screen did not show it, so it did not take it away');

        $this->extensions->staffRights = [new StaffRight('bookings_manage', 'Bookings', 'Moves appointments.')];
        $this->editor->change($slug, 'Front desk', [Capability::VIEW_ORDERS]);
        self::assertSame([Capability::VIEW_ORDERS], $this->store->roles[$slug]['rights']);

        $this->expectException(RuleViolation::class);
        $this->editor->add('Another', [Capability::added('nobodys')]);
    }
}
