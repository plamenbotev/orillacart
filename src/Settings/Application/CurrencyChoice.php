<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application;

/**
 * The currency the shopper of this request chose; null when they chose none.
 */
interface CurrencyChoice
{
    public function chosen(): ?string;

    /**
     * Prices the rest of this request in the currency, as if the shopper had chosen it: for a request made for a
     * shopper by someone who says which they prefer (an AI agent). Nothing is kept for the requests after it.
     */
    public function choose(string $currency): void;
}
