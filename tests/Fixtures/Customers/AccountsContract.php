<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Application\AddressBook;
use OrillaCart\Customers\Application\Dto\CustomerRecord;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Shared\Domain\RuleViolation;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of customer accounts does, WordPress's users and the tests' alike (PLAN 1160): an account
 * registered is found by its id and by its email whatever the letter case, and a second one for the email is
 * refused; its address book (the first address billed when none is chosen), its cart-reminder choice and its
 * wishlist are kept; staff are no customers and the shop's own role is always one to choose; the search finds
 * customers by email or name, whatever the letter case, the newest first; a test account is told apart; and a
 * removed account is gone. A single site's: no network.
 */
abstract class AccountsContract extends TestCase
{
    /** The emails of the test's own accounts. */
    protected const string EMAIL = 'contract-1160-';

    abstract protected function accounts(): Accounts;

    /** A user who runs the shop, not a customer: on the site, an administrator. */
    abstract protected function staff(string $email): int;

    public function testAnAccountIsFoundByIdAndEmailAndASecondForTheEmailIsRefused(): void
    {
        $accounts = $this->accounts();
        $id = $accounts->register(self::EMAIL . 'ann@example.com', 'correct horse battery', 'Ann', 'Example');

        $found = $accounts->find($id) ?? self::fail('registered');
        self::assertSame([$id, self::EMAIL . 'ann@example.com', 'Ann', 'Example', true, null, false, []], [$found->id, $found->email, $found->firstName, $found->lastName, $found->cartReminders, $found->locale, $found->test, $found->addresses->addresses]);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $found->registeredAt), 'when, as ISO 8601');
        self::assertSame($id, $accounts->idOf(strtoupper(self::EMAIL . 'ann@example.com')), 'whatever the letter case');
        self::assertTrue($accounts->isRegistered(self::EMAIL . 'Ann@Example.com'));
        self::assertTrue($accounts->isShopCustomer($id));
        self::assertFalse($accounts->isRegistered(self::EMAIL . 'bob@example.com'));
        self::assertNull($accounts->idOf(self::EMAIL . 'bob@example.com'));
        self::assertNull($accounts->find($id + 100_000));
        self::assertFalse($accounts->isShopCustomer($id + 100_000));
        self::assertFalse($accounts->onNetwork());
        self::assertNull($accounts->elsewhere(self::EMAIL . 'ann@example.com'));

        $this->expectException(RuleViolation::class);
        $accounts->register(self::EMAIL . 'ANN@example.com', 'another password here', 'Ann', 'Again');
    }

    public function testTheAddressBookRemindersAndWishlistAreKept(): void
    {
        $accounts = $this->accounts();
        $id = $accounts->register(self::EMAIL . 'book@example.com', 'correct horse battery', 'Ann', 'Example');
        $home = new AddressData('Ann', 'Example', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
        $work = new AddressData('Ann', 'Example', '5 Main St', 'Austin', '78701', 'US', '+1 512 000 0000', 'TX');

        $accounts->saveAddresses($id, new AddressBook(['home' => $home, 'work' => $work], null, 'work'));
        $accounts->saveCartReminders($id, false);
        $accounts->saveWishlist($id, [12, 7, 30]);
        $found = $accounts->find($id) ?? self::fail('registered');
        self::assertEquals(['home' => $home, 'work' => $work], $found->addresses->addresses);
        self::assertSame(['home', 'work'], [$found->addresses->billingId, $found->addresses->shippingId], 'the first billed when none is chosen');
        self::assertFalse($found->cartReminders);
        self::assertSame([12, 7, 30], $accounts->wishlist($id), 'in its order');

        $accounts->saveAddresses($id, new AddressBook());
        $accounts->saveCartReminders($id, true);
        $accounts->saveWishlist($id, []);
        $found = $accounts->find($id) ?? self::fail('registered');
        self::assertSame([[], null, null, true], [$found->addresses->addresses, $found->addresses->billingId, $found->addresses->shippingId, $found->cartReminders]);
        self::assertSame([], $accounts->wishlist($id));
    }

    public function testStaffAreNoCustomersAndTheShopsRoleIsOneToChoose(): void
    {
        $accounts = $this->accounts();
        $staff = $this->staff(self::EMAIL . 'staff@example.com');

        self::assertTrue($accounts->isRegistered(self::EMAIL . 'staff@example.com'));
        self::assertFalse($accounts->isShopCustomer($staff), 'one who runs the shop');
        $roles = $accounts->availableRoles();
        self::assertArrayHasKey('orillacart_customer', $roles);
        self::assertArrayHasKey('subscriber', $roles);
        self::assertArrayNotHasKey('administrator', $roles, 'a role that manages the site is never a customers\' role');
        foreach (['editor', 'author', 'contributor', 'orillacart_shop_manager', 'orillacart_order_desk', 'orillacart_bookkeeper'] as $working) {
            self::assertArrayNotHasKey($working, $roles, "{$working} has work on the site or in the shop: only a role that reads alone is a customers' role");
        }
        self::assertNotContains($staff, array_map(static fn(CustomerRecord $customer): int => $customer->id, $accounts->search(self::EMAIL, 0, 100)[0]), 'staff are not listed among the customers');
    }

    public function testTheSearchFindsCustomersByEmailOrNameNewestFirst(): void
    {
        $accounts = $this->accounts();
        $mark = bin2hex(random_bytes(3));
        $first = $accounts->register(self::EMAIL . $mark . '-one@example.com', 'correct horse battery', 'Ann', 'Example');
        $second = $accounts->register(self::EMAIL . 'two@example.com', 'correct horse battery', 'Zebulon' . $mark, 'Example');
        $third = $accounts->register(self::EMAIL . $mark . '-three@example.com', 'correct horse battery', 'Cleo', 'Example');

        [$found, $total] = $accounts->search(strtoupper($mark), 0, 10);
        self::assertSame([[$third, $second, $first], 3], [array_map(static fn(CustomerRecord $customer): int => $customer->id, $found), $total], 'by email or name, whatever the letter case, the newest first');
        [$page, $total] = $accounts->search($mark, 1, 1);
        self::assertSame([[$second], 3], [array_map(static fn(CustomerRecord $customer): int => $customer->id, $page), $total], 'a page, and how many in all');
    }

    public function testATestAccountIsToldApartAndARemovedOneIsGone(): void
    {
        $accounts = $this->accounts();
        $tried = $accounts->register(self::EMAIL . 'tried@example.com', 'correct horse battery', 'Test', 'Customer');
        $real = $accounts->register(self::EMAIL . 'real@example.com', 'correct horse battery', 'Real', 'Customer');
        $accounts->markTest($tried);

        self::assertTrue($accounts->isTestEmail(self::EMAIL . 'Tried@example.com'));
        self::assertFalse($accounts->isTestEmail(self::EMAIL . 'real@example.com'));
        self::assertFalse($accounts->isTestEmail(self::EMAIL . 'nobody@example.com'));
        self::assertTrue(($accounts->find($tried) ?? self::fail('registered'))->test);
        self::assertContains($tried, $accounts->testIds());
        self::assertNotContains($real, $accounts->testIds());

        $accounts->remove($tried);
        self::assertNull($accounts->find($tried));
        self::assertFalse($accounts->isRegistered(self::EMAIL . 'tried@example.com'));
        self::assertNotContains($tried, $accounts->testIds());
        self::assertNotNull($accounts->find($real));
    }
}
