<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Infrastructure;

use OrillaCart\Customers\Application\AsksAddOns;
use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Customers\Application\PersonalDataSources;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** The areas' personal data, as the container found them by their tag. */
final readonly class TaggedPersonalDataSources implements PersonalDataSources
{
    /**
     * @param iterable<PersonalDataSource> $sources
     */
    public function __construct(
        #[AutowireIterator(PersonalDataSource::TAG)]
        private iterable $sources,
    ) {}

    public function of(string $email, ?int $customerId): array
    {
        return $this->gathered($email, $customerId, true);
    }

    public function ofShop(string $email, ?int $customerId): array
    {
        return $this->gathered($email, $customerId, false);
    }

    /** @return list<array{group: string, label: string, id: string, data: list<array{name: string, value: string}>}> */
    private function gathered(string $email, ?int $customerId, bool $addOns): array
    {
        $items = [];
        foreach ($this->sources as $source) {
            if ($addOns || !$source instanceof AsksAddOns) {
                array_push($items, ...$source->personalData($email, $customerId));
            }
        }

        return $items;
    }
}
