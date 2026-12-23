<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

use OrillaCart\Shared\Domain\Money;

/**
 * An amount written as the shop writes prices: its decimals, its currency sign where the shop puts it, the
 * separators of the language shown. The one owner of that writing, for the shop's templates and the extensions'.
 */
interface MoneyText
{
    /**
     * @param ?string $currency the amount's currency, null for the shop's own; it is written in it, never converted
     * @param ?int    $decimals those to write it in, as an issued invoice keeps them; null for those the shop has now
     */
    public function text(Money $amount, ?string $currency = null, ?int $decimals = null): string;
}
