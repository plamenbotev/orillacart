<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Dto\ProductView;
use OrillaCart\Shared\Extension\ExtensionFieldValues;

/**
 * The one shape of a product in the shop's answers (design 79): whether a staff route reads it or answers a change
 * with it, the product carries the enabled extensions' fields (design 56), so a screen that keeps the answer keeps
 * them. Every staff route that answers with one product presents it here; the customer's own routes do not, as the
 * extensions' fields are the shop's. StaffRecordAnswersTest holds every route to it.
 */
final readonly class ProductPresenter
{
    public function __construct(private ExtensionFieldValues $fields) {}

    public function forStaff(ProductView $product): ProductView
    {
        return $product->withExtensions($this->fields->of('product', $product->id));
    }
}
