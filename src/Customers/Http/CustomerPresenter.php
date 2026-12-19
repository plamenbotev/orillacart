<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Http;

use OrillaCart\Customers\Application\Dto\CustomerView;
use OrillaCart\Shared\Extension\ExtensionFieldValues;

/**
 * The one shape of a customer in the shop's answers (design 79): whether a staff route reads it or answers a change
 * with it, the customer carries the enabled extensions' fields (design 56), so a screen that keeps the answer keeps
 * them. Every staff route that answers with one customer presents it here; the customer's own routes do not, as the
 * extensions' fields are the shop's. StaffRecordAnswersTest holds every route to it.
 */
final readonly class CustomerPresenter
{
    public function __construct(private ExtensionFieldValues $fields) {}

    public function forStaff(CustomerView $customer): CustomerView
    {
        return $customer->withExtensions($this->fields->of('customer', $customer->id));
    }
}
