<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Application\CurrencyChoice;
use OrillaCart\Shared\Domain\Currency;

final class ChosenCurrency implements CurrencyChoice
{
    public ?string $currency = null;

    public function chosen(): ?string
    {
        return $this->currency;
    }

    /** As the shop's: a currency's code alone is taken. */
    public function choose(string $currency): void
    {
        if (Currency::isCode($currency)) {
            $this->currency = $currency;
        }
    }
}
