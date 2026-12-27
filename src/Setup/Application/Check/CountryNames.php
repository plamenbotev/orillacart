<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Application\Check;

use OrillaCart\Geography\Application\Dto\CountryView;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Shared\Domain\Text;

/**
 * Countries as a readiness check names them in a sentence.
 */
final readonly class CountryNames
{
    public function __construct(private GeographyService $geography) {}

    /**
     * A few countries by name, more by how many.
     *
     * @param list<string> $codes
     */
    public function of(array $codes): string|Text
    {
        if (\count($codes) > 5) {
            return Text::of('%d countries', \count($codes));
        }

        return implode(', ', array_map(static fn(CountryView $country): string => $country->name, array_filter($this->geography->countries(), static fn(CountryView $country): bool => \in_array($country->code, $codes, true))));
    }
}
