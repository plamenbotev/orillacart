<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Forms\Application\Dto\AskedField;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * What the checkout form asks the shopper besides the addresses: whether to make an account, the shop's and the
 * add-ons' questions for these items, and a VAT number.
 */
final readonly class CheckoutQuestions
{
    public function __construct(
        private CustomerService $customers,
        private CheckoutFields $fields,
        private VatNumbers $vatNumbers,
    ) {}

    /**
     * @param list<ItemQuote> $items what the order holds
     *
     * @return array{accounts: string, fields: list<AskedField>, vatAsked: bool} as the checkout's view names them
     */
    public function asked(array $items, bool $ships): array
    {
        return [
            'accounts' => $this->customers->accountMode(),
            'fields' => $this->fields->asked($items, $ships),
            'vatAsked' => $this->vatNumbers->asked(),
        ];
    }
}
