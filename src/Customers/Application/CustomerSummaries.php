<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

use OrillaCart\Catalog\Application\ShopCatalog;
use OrillaCart\Customers\Application\Dto\CreateCustomer;
use OrillaCart\Customers\Application\Dto\CustomerGroupView;
use OrillaCart\Customers\Application\Dto\CustomerQuery;
use OrillaCart\Customers\Application\Dto\SaveAddress;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Extension\Customer\CustomerGroup;
use OrillaCart\Extension\Customer\Customers;
use OrillaCart\Extension\Customer\CustomersFound;
use OrillaCart\Extension\Customer\CustomerSummary;
use OrillaCart\Extension\Customer\NewCustomer;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Validation\CommandChecks;

/** Customers as the extension API shows them to add-ons (design 61), made and found by them (API 27). */
final readonly class CustomerSummaries implements Customers
{
    public function __construct(private CustomerService $customers, private CommandChecks $checks, private Accounts $accounts, private CustomerGroups $groups, private ShopCatalog $catalog) {}

    /**
     * The account as the shop makes one by hand (CustomerService::create): no sign-up email. Its addresses are
     * checked before anything is made, then saved in its address book: the billing one as where checkout starts
     * for billing, the shipping one for shipping (the billing one for both when only it is given).
     */
    public function create(NewCustomer $customer): CustomerSummary
    {
        $command = new CreateCustomer($customer->email, $customer->firstName, $customer->lastName, test: $customer->test);
        $addresses = [];
        if ($customer->billing !== null) {
            $addresses[] = new SaveAddress(AddressData::fromAddOn($customer->billing), true, $customer->shippingAddress === null);
        }
        if ($customer->shippingAddress !== null) {
            $addresses[] = new SaveAddress(AddressData::fromAddOn($customer->shippingAddress), $customer->billing === null, true);
        }
        $this->checks->check($command);
        foreach ($addresses as $address) {
            $this->checks->check($address);
        }
        $id = self::told(function () use ($command, $addresses): int {
            $id = $this->customers->create($command)->id;
            foreach ($addresses as $address) {
                $this->customers->saveAddressOf($id, null, $address);
            }

            return $id;
        });

        return $this->find($id) ?? throw new \LogicException(\sprintf('The customer %d just made is not one of the shop\'s.', $id));
    }

    public function groups(): array
    {
        return array_map(static fn(CustomerGroupView $group): CustomerGroup => new CustomerGroup($group->id, $group->name), $this->groups->groups());
    }

    public function joinGroup(int $customerId, int $groupId): void
    {
        self::told(fn() => $this->groups->join($customerId, $groupId));
    }

    public function leaveGroup(int $customerId, int $groupId): void
    {
        self::told(fn() => $this->groups->leave($customerId, $groupId));
    }

    public function fillGroup(int $groupId, array $customerIds): void
    {
        self::told(fn() => $this->groups->fill($groupId, $customerIds));
    }

    public function groupsPricing(int $customerId, int $productId): array
    {
        return $this->catalog->groupsPricing($productId, $customerId);
    }

    public function search(?string $email, ?string $words = null, int $limit = 20, int $page = 1): array
    {
        return $this->found($email, $words, $limit, $page)->customers;
    }

    public function found(?string $email, ?string $words = null, int $limit = 20, int $page = 1): CustomersFound
    {
        $limit = max(1, min(100, $limit));
        $page = max(1, $page);
        if ($email !== null && trim($email) !== '') {
            if ($page > 1) {
                return new CustomersFound([], false);
            }
            $id = $this->accounts->idOf(mb_strtolower(trim($email)));
            $found = $id === null ? null : $this->find($id);

            return new CustomersFound($found === null ? [] : [$found], false);
        }
        $listed = $this->customers->customers(new CustomerQuery(search: $words, page: $page, perPage: $limit));

        // Whether a page follows is counted in what the list holds: an account on it the shop does not take for a
        // customer makes its page shorter, not the last.
        return new CustomersFound(array_values(array_filter(array_map(fn($view): ?CustomerSummary => $this->find($view->id), $listed->customers))), $listed->total > $page * $limit);
    }

    public function find(int $customerId): ?CustomerSummary
    {
        try {
            $customer = $this->customers->customer($customerId);
        } catch (CustomerNotFound) {
            return null;
        }

        $billing = $customer->billing;
        $shipping = $customer->shippingAddress;
        $fromOrder = null;
        if ($billing === null && $shipping === null && $customer->orders > 0) {
            // The account keeps no address, their orders do: the latest one's, and which order it is.
            $latest = $this->customers->latestOrderAddresses($customer->id);
            if ($latest !== null) {
                [$fromOrder, $billing, $shipping] = $latest;
            }
        }

        return new CustomerSummary(
            $customer->id,
            $customer->email,
            $customer->firstName,
            $customer->lastName,
            ShopTime::kept($customer->registeredAt),
            $billing?->forAddOns(),
            $shipping?->forAddOns(),
            $customer->groupIds,
            $customer->orders,
            $fromOrder,
            $customer->test,
        );
    }

    /**
     * The shop's refusals as the extension API says them.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    private static function told(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (RuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }
}
