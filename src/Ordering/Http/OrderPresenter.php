<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Http;

use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Shared\Extension\ExtensionFieldValues;

/**
 * The one shape of an order in the shop's answers (design 79): whether a staff route reads it or answers a change
 * with it, the order carries the enabled extensions' fields (design 56), so a screen that keeps the answer keeps
 * them. Every staff route that answers with one order presents it here; the customer's own routes do not, as the
 * extensions' fields are the shop's. StaffRecordAnswersTest holds every route to it.
 */
final readonly class OrderPresenter
{
    public function __construct(private ExtensionFieldValues $fields) {}

    public function forStaff(OrderView $order): OrderView
    {
        return $order->withExtensions($this->fields->of('order', $order->number));
    }
}
