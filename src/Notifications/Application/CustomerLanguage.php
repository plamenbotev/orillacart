<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Ordering\Application\OrderService;

/**
 * The language a customer reads, for an email the shop's staff or a job sends them: that of their latest order, else
 * the one their profile names; null for the site's. Never that of whoever works in the admin, nor the job's.
 */
final readonly class CustomerLanguage
{
    /** A person's orders come oldest first: pages of them read to find the latest, at most so many. */
    private const int ORDERS_PER_PAGE = 100;
    private const int ORDER_PAGES = 10;

    public function __construct(private Accounts $accounts, private OrderService $orders) {}

    public function of(int $customerId, string $email): ?string
    {
        $latest = null;
        for ($page = 1; $page <= self::ORDER_PAGES; ++$page) {
            $orders = $this->orders->ofPerson($email, $customerId, $page, self::ORDERS_PER_PAGE);
            if ($orders !== []) {
                $latest = $orders[array_key_last($orders)];
            }
            if (\count($orders) < self::ORDERS_PER_PAGE) {
                break;
            }
        }

        return $latest->locale ?? $this->accounts->find($customerId)?->locale;
    }
}
