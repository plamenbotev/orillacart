<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Ordering\Application\Dto\HeldTestOrder;
use OrillaCart\Ordering\Application\Dto\TestDataView;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Shared\Domain\RuleViolation;

/**
 * The records made to try the shop out (design 62): how many there are, and their removal, test orders first
 * (an open one cancelled so its stock comes back; one another area keeps is told back, with why), then the test
 * customers' accounts. An account with the test mark
 * that is no longer one of the shop's customers (given another role since, or left the site) stays, and is not
 * counted.
 */
final readonly class TestData
{
    public function __construct(
        private OrderService $orders,
        private Accounts $accounts,
        private CustomerService $customers,
    ) {}

    public function count(): TestDataView
    {
        return new TestDataView(\count($this->orders->testOrders(10000)), \count($this->removable()));
    }

    /**
     * The test accounts removal takes: those still the shop's customers, so the count says what would go.
     *
     * @return list<int>
     */
    private function removable(): array
    {
        return array_values(array_filter($this->accounts->testIds(), $this->accounts->isShopCustomer(...)));
    }

    public function remove(): TestDataView
    {
        // Every number first, then each order on its own: one that has to stay (a refund on its way at the
        // provider, credit the customer spent since) is told back and the others still go.
        $numbers = [];
        do {
            $batch = $this->orders->testOrders(200, \count($numbers));
            $numbers = [...$numbers, ...$batch];
        } while (\count($batch) === 200);
        $orders = 0;
        $held = [];
        foreach ($numbers as $number) {
            try {
                $this->orders->removeTest($number);
                ++$orders;
            } catch (OrderNotFound) {
                // Gone since it was listed.
            } catch (RuleViolation $e) {
                $held[] = new HeldTestOrder($number, $e->text);
            }
        }
        // A test customer whose order stayed stays with it, for the shop to settle.
        $kept = [];
        foreach ($held as $order) {
            $kept[] = $this->orders->order($order->number)->customerId;
        }
        $customers = 0;
        foreach (array_diff($this->removable(), $kept) as $id) {
            // What the shop kept of them (addresses, notes, groups) goes with the account.
            $this->customers->forget($id);
            $this->accounts->remove($id);
            ++$customers;
        }

        return new TestDataView($orders, $customers, $held);
    }
}
