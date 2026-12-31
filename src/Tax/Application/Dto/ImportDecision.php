<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Application\Dto;

/**
 * What an import scheme says about an order's goods: none applies (taxed as the shop's settings say), or one does
 * and the shop charges the destination's tax under its number, or it charges none and the customer pays at the
 * border. Apart from the schemes, whether the goods cross a customs border where the customer may have to pay.
 */
final readonly class ImportDecision
{
    public function __construct(
        public ?string $scheme = null,
        /** The shop's number under the scheme, when it charges. */
        public ?string $number = null,
        public bool $charges = false,
        /** Import VAT and duties may be due on delivery: the goods cross a customs border, and no scheme took the tax. */
        public bool $dueAtBorder = false,
    ) {}

    public function applies(): bool
    {
        return $this->scheme !== null;
    }

    /** Whether tax is charged on what goes with the goods: unless a scheme leaves it to be paid at the border. */
    public function chargesTax(): bool
    {
        return !$this->applies() || $this->charges;
    }
}
