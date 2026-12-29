<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

/** Every area's personal data of a person. */
interface PersonalDataSources
{
    /**
     * @return list<array{group: string, label: string, id: string, data: list<array{name: string, value: string}>}>
     */
    public function of(string $email, ?int $customerId): array;

    /**
     * The same without what add-ons say: theirs may ask another server, so an erasure's transaction leaves it out.
     *
     * @return list<array{group: string, label: string, id: string, data: list<array{name: string, value: string}>}>
     */
    public function ofShop(string $email, ?int $customerId): array;
}
