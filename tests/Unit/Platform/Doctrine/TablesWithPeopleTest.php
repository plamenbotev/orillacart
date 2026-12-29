<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\ORM\Mapping\Entity;
use OrillaCart\Agents\Application\AgentCheckoutPersonalData;
use OrillaCart\Agents\Application\AgentLinkPersonalData;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentLink;
use OrillaCart\Agents\Infrastructure\Events\EndLinksOfErased;
use OrillaCart\Agents\Infrastructure\Privacy\ForgetErasedBuyers;
use OrillaCart\Cart\Application\AbandonedCartPersonalData;
use OrillaCart\Cart\Domain\AbandonedCart;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Infrastructure\Events\ForgetDeletedCustomers;
use OrillaCart\Coupons\Domain\CouponRedemption;
use OrillaCart\Coupons\Infrastructure\Events\ForgetErasedCustomers;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Customers\Domain\CustomerGroupMember;
use OrillaCart\Customers\Domain\CustomerNote;
use OrillaCart\Customers\Domain\PendingAccount;
use OrillaCart\GiftCards\Application\GiftCardPersonalData;
use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Infrastructure\Events\ForgetErasedRecipients;
use OrillaCart\Invoicing\Application\InvoicePersonalData;
use OrillaCart\Invoicing\Domain\Invoice;
use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Notifications\Application\BackInStockPersonalData;
use OrillaCart\Notifications\Domain\BackInStockRequest;
use OrillaCart\Notifications\Domain\QueuedMail;
use OrillaCart\Notifications\Infrastructure\Events\EmailWhenBackInStock;
use OrillaCart\Notifications\Infrastructure\Privacy\ForgetQueuedEmails;
use OrillaCart\Ordering\Application\OrderCustomers;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Records\Domain\AddOnRecord;
use OrillaCart\Records\Infrastructure\Privacy\ForgetRecordsOfErased;
use OrillaCart\Records\Infrastructure\Privacy\RecordsOfPeople;
use OrillaCart\Reports\Application\ProjectOrders;
use OrillaCart\Reports\Domain\SoldOrder;
use OrillaCart\Tax\Application\ExemptionPersonalData;
use OrillaCart\Tax\Domain\TaxExemption;
use OrillaCart\Tax\Infrastructure\Events\ForgetExemptionsOfDeletedCustomers;
use PHPUnit\Framework\TestCase;

/**
 * Every table that names a person says what gives it to their export and what forgets them in it. It goes by the
 * columns' names, so it reminds and does not prove: free text (a note, an answer) is for whoever adds it to think of.
 */
final class TablesWithPeopleTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../../../src/';

    /** What gives it out, and what forgets the person in it; a sentence where nothing does, with why. */
    private const array TABLES = [
        AgentCheckout::class => [AgentCheckoutPersonalData::class, ForgetErasedBuyers::class],
        AgentLink::class => [AgentLinkPersonalData::class, EndLinksOfErased::class],
        AbandonedCart::class => [AbandonedCartPersonalData::class, ForgetDeletedCustomers::class],
        Cart::class => [AbandonedCartPersonalData::class, ForgetDeletedCustomers::class],
        CouponRedemption::class => ['It says nothing the export of its order does not.', ForgetErasedCustomers::class],
        CustomerGroupMember::class => [PersonalData::class, CustomerService::class],
        CustomerNote::class => [PersonalData::class, CustomerService::class],
        PendingAccount::class => [PersonalData::class, CustomerService::class],
        GiftCard::class => [GiftCardPersonalData::class, ForgetErasedRecipients::class],
        Invoice::class => [InvoicePersonalData::class, 'An issued document is kept for the books as it is.'],
        Subscriber::class => [PersonalData::class, Newsletter::class],
        BackInStockRequest::class => [BackInStockPersonalData::class, EmailWhenBackInStock::class],
        QueuedMail::class => ['It waits minutes to be sent, about what the export has.', ForgetQueuedEmails::class],
        Order::class => [OrderCustomers::class, OrderCustomers::class],
        AddOnRecord::class => [RecordsOfPeople::class, ForgetRecordsOfErased::class],
        SoldOrder::class => ['It counts orders the export has.', ProjectOrders::class],
        TaxExemption::class => [ExemptionPersonalData::class, ForgetExemptionsOfDeletedCustomers::class],
    ];

    public function testEveryTableThatNamesAPersonIsExportedAndForgotten(): void
    {
        $naming = [];
        $files = glob(self::SRC . '*/Domain/*.php');
        self::assertIsArray($files);
        foreach ($files as $file) {
            $class = 'OrillaCart\\' . strtr(substr($file, \strlen(self::SRC), -4), '/', '\\');
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            $columns = array_map(static fn(\ReflectionProperty $property): string => $property->getName(), $reflection->getProperties());
            if ($reflection->getAttributes(Entity::class) !== [] && preg_grep('/(customerId|email|buyer)$/iD', $columns) !== []) {
                $naming[] = $class;
            }
        }
        sort($naming);

        self::assertSame(array_keys(self::TABLES), $naming, 'say here what exports and what forgets the person in a new table (docs/architecture.md, Erasure)');
        foreach (self::TABLES as $table => $says) {
            foreach ($says as $said) {
                self::assertTrue(class_exists($said) || str_contains($said, ' '), "{$table}: {$said} is gone");
            }
        }
    }
}
