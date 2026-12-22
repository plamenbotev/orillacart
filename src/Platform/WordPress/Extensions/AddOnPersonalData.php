<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Extension\Privacy\PersonalRecord;
use OrillaCart\Ordering\Application\OrderService;

/** What add-ons keep of a person, in the shop's export of their data (design 84, PLAN 1303). */
final readonly class AddOnPersonalData implements PersonalDataSource
{
    /** More orders than a person has. */
    private const int MOST_ORDERS = 100_000;

    public function __construct(private AddOnHolders $holders, private OrderService $orders) {}

    public function personalData(string $email, ?int $customerId): array
    {
        $holders = $this->holders->all(AddOnPrivacyFailed::exporting(...));
        $orders = $holders === [] ? [] : $this->orders->idsOfPerson($email, $customerId, self::MOST_ORDERS);
        $items = [];
        foreach ($holders as $holder) {
            $records = $this->holders->ask($holder->id(), static fn(): array => array_map(self::item(...), $holder->export($email, $customerId, $orders)), AddOnPrivacyFailed::exporting(...));
            foreach (array_values($records) as $number => $record) {
                $group = 'orillacart-addon-' . $holder->id() . '-' . hash('xxh32', $record['label']);
                $items[] = ['group' => $group, 'label' => $record['label'], 'id' => $group . '-' . $number, 'data' => $record['data']];
            }
        }

        return $items;
    }

    /** @return array{label: string, data: list<array{name: string, value: string}>} */
    private static function item(PersonalRecord $record): array
    {
        $data = [];
        foreach ($record->values as $name => $value) {
            $data[] = ['name' => (string) $name, 'value' => $value];
        }

        return ['label' => $record->group, 'data' => $data];
    }
}
