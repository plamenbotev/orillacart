<?php

declare(strict_types=1);

namespace OrillaCart\Records\Infrastructure\Privacy;

use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Records\Application\NamesOwners;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Shared\Privacy\PersonalRows;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * What the add-ons' records keep about a person, without a line by an add-on's author: the records that refer to the
 * customer or to one of the person's orders or hold their email (the address matched whole, HeldEmail), and the fields
 * on the customer and on those orders, a guest's too. In the personal data export, whether the add-on is on or not;
 * ForgetRecordsOfErased erases the same.
 */
final readonly class RecordsOfPeople implements PersonalDataSource
{
    /** More orders than a person has. */
    private const int MOST_ORDERS = 100_000;

    /** @param iterable<NamesOwners> $names */
    public function __construct(
        private ObjectStore $store,
        private OrderService $orders,
        #[AutowireIterator(NamesOwners::OWNERS_TAG)]
        private iterable $names,
    ) {}

    public function personalData(string $email, ?int $customerId): array
    {
        $owners = $this->store->owners();
        if ($owners === []) {
            return [];
        }
        $orderIds = trim($email) === '' && $customerId === null ? [] : $this->orders->idsOfPerson($email, $customerId, self::MOST_ORDERS);
        $names = [];
        foreach ($this->names as $source) {
            $names += $source->names();
        }
        $items = [];
        foreach ($owners as $owner) {
            foreach ($this->kept($owner, $email, $customerId, $orderIds) as $what => $record) {
                $group = ($owner->isScript ? 'orillacart-extension-' : 'orillacart-addon-') . $owner->name;
                $items[] = ['group' => $group, 'label' => $names[$owner->key()] ?? $owner->name, 'id' => $group . '-' . $what, 'data' => PersonalRows::of($record)];
            }
        }

        return $items;
    }

    /**
     * @param list<int> $orderIds
     *
     * @return array<string, array<string, mixed>> each record once, by its kind and id
     */
    private function kept(RecordOwner $owner, string $email, ?int $customerId, array $orderIds): array
    {
        $kept = [];
        foreach ([...($customerId === null ? [] : $this->store->ofCustomer($owner, $customerId)), ...$this->store->ofOrders($owner, $orderIds), ...$this->store->holdingEmail($owner, $email)] as $record) {
            $kept[(\is_string($record['type'] ?? null) ? $record['type'] : 'record') . '-' . (is_numeric($record['id'] ?? null) ? (string) $record['id'] : '')] = $record;
        }
        $fields = $customerId === null ? [] : $this->store->fieldsOf($owner, 'customer', $customerId);
        if ($fields !== []) {
            $kept['customer-' . $customerId] = $fields;
        }
        foreach ($orderIds === [] ? [] : $this->store->fieldsOfMany($owner, 'order', $orderIds) as $orderId => $orderFields) {
            $kept['order-' . $orderId] = ['order' => $orderId] + $orderFields;
        }

        return $kept;
    }
}
