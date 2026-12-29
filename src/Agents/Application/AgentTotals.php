<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Shared\Domain\MinorUnits;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\View\MoneyText;

/**
 * How an agent is told the tax and the total, of a checkout and of an order. The platform shows every entry to the
 * buyer, so those before the total add up to it: tax the prices already include is no entry of its own, it is said in
 * the total's words.
 */
final readonly class AgentTotals
{
    public function __construct(private Translations $translations, private MoneyText $money) {}

    /** @return non-empty-list<array{type: string, amount: int, display_text?: string}> what the totals end with */
    public function ending(Money $tax, Money $total, string $currency, bool $taxIncluded): array
    {
        $entry = ['type' => 'total', 'amount' => MinorUnits::of($total, $currency)];
        if (!$taxIncluded) {
            return [['type' => 'tax', 'amount' => MinorUnits::of($tax, $currency)], $entry];
        }

        return [$tax->isZero() ? $entry : $entry + ['display_text' => $this->translations->text(Text::of('Total, including %s tax', $this->money->text($tax, $currency)))]];
    }
}
