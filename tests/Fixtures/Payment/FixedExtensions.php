<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Extension\Cart\CartLineType;
use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Catalog\FindsProducts;
use OrillaCart\Extension\Catalog\ProductColumn;
use OrillaCart\Extension\Catalog\ProductFilter;
use OrillaCart\Extension\Checkout\AddressCheck;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Invoice\EInvoiceSender;
use OrillaCart\Extension\Marketing\MailingList;
use OrillaCart\Extension\Order\FindsOrders;
use OrillaCart\Extension\Order\OrderAction;
use OrillaCart\Extension\Order\OrderColumn;
use OrillaCart\Extension\Order\OrderFilter;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Extension\Staff\StaffRight;
use OrillaCart\Extension\Tax\TaxProvider;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Extension\HeldWords;
use OrillaCart\Shared\Extension\InstalledExtensions;

/**
 * What a test gives the shop, as if built in or registered by add-ons. Tests add adjusters, rules, fields, fees,
 * actions, columns, filters and searches as they go; what is answered is what the registry would keep of them
 * (PLAN 1160): of two with the same id the first, none with an id outside the shape.
 */
final class FixedExtensions implements InstalledExtensions
{
    /** @var list<\OrillaCart\Extension\Storefront\TemplateFilter> */
    public array $templateFilters = [];

    /** @var list<\OrillaCart\Extension\Storefront\SiteBlock> */
    public array $siteBlocks = [];
    /** @var list<\OrillaCart\Extension\Notifications\EmailPart> */
    public array $emailParts = [];
    /** @var list<\OrillaCart\Extension\Notifications\OwnEmail> */
    public array $ownEmails = [];

    /** @var list<StaffRight> */
    public array $staffRights = [];

    /** @var list<\OrillaCart\Extension\Assistant\AssistantText> */
    public array $assistantTexts = [];
    /** @var list<HeldWords> */
    public array $heldWords = [];

    /** @var list<EventDeclaration> */
    public array $addOnEvents = [];

    /** @var list<StoreDeclaration> */
    public array $stores = [];

    /** @var list<PriceAdjuster> */
    public array $adjusters = [];
    /** @var list<CartRule> */
    public array $cartRules = [];
    /** @var list<CartLineType> */
    public array $cartLineTypes = [];
    /** @var list<CheckoutField> */
    public array $fields = [];
    /** @var list<AddressCheck> */
    public array $addressChecks = [];
    /** @var list<OrderFee> */
    public array $fees = [];
    /** @var list<OrderAction> */
    public array $actions = [];
    /** @var list<MailingList> */
    public array $mailingLists = [];
    /** @var list<OrderColumn> */
    public array $orderColumns = [];
    /** @var list<ProductColumn> */
    public array $productColumns = [];
    /** @var list<OrderFilter> */
    public array $orderFilters = [];
    /** @var list<FindsOrders> */
    public array $orderSearches = [];
    /** @var list<ProductFilter> */
    public array $productFilters = [];
    /** @var list<FindsProducts> */
    public array $productSearches = [];
    /** @var list<TaxProvider> */
    public array $taxProviders = [];
    /** @var list<EInvoiceSender> */
    public array $eInvoiceSenders = [];
    /** @var list<OrderAdjuster> */
    public array $orderAdjusters = [];

    /**
     * @param list<PaymentGateway> $gateways
     * @param list<ShippingMethod> $methods
     */
    public function __construct(private readonly array $gateways = [], private readonly array $methods = []) {}

    public function paymentGateways(): array
    {
        return self::registered($this->gateways, static fn(object $part): string => $part->id());
    }

    public function shippingMethods(): array
    {
        return self::registered($this->methods, static fn(object $part): string => $part->id());
    }

    public function priceAdjusters(): array
    {
        return self::registered($this->adjusters, static fn(object $part): string => $part->id());
    }

    public function cartRules(): array
    {
        // Every one: a rule is there to refuse, whatever its id.
        return array_values($this->cartRules);
    }

    public function cartLineTypes(): array
    {
        return self::registered($this->cartLineTypes, static fn(object $part): string => $part->id());
    }

    public function checkoutFields(): array
    {
        return self::registered($this->fields, static fn(CheckoutField $field): string => $field->id);
    }

    public function addressChecks(): array
    {
        return self::registered($this->addressChecks, static fn(object $part): string => $part->id());
    }

    public function mailingLists(): array
    {
        return self::registered($this->mailingLists, static fn(object $part): string => $part->id());
    }

    public function orderFees(): array
    {
        return self::registered($this->fees, static fn(object $part): string => $part->id());
    }

    public function orderActions(): array
    {
        return self::registered($this->actions, static fn(object $part): string => $part->id());
    }

    public function orderColumns(): array
    {
        return self::registered($this->orderColumns, static fn(object $part): string => $part->id());
    }

    public function productColumns(): array
    {
        return self::registered($this->productColumns, static fn(object $part): string => $part->id());
    }

    public function orderFilters(): array
    {
        return self::registered($this->orderFilters, static fn(object $part): string => $part->id());
    }

    public function orderSearches(): array
    {
        return self::registered($this->orderSearches, static fn(object $part): string => $part->id());
    }

    public function productFilters(): array
    {
        return self::registered($this->productFilters, static fn(object $part): string => $part->id());
    }

    public function productSearches(): array
    {
        return self::registered($this->productSearches, static fn(object $part): string => $part->id());
    }

    public function eInvoiceSenders(): array
    {
        return self::registered($this->eInvoiceSenders, static fn(object $part): string => $part->id());
    }

    public function taxProviders(): array
    {
        return self::registered($this->taxProviders, static fn(object $part): string => $part->id());
    }

    public function orderAdjusters(): array
    {
        return self::registered($this->orderAdjusters, static fn(object $part): string => $part->id());
    }

    public function assistantTools(): array
    {
        return [];
    }

    public function productBlocks(): array
    {
        return [];
    }

    public function emailParts(): array
    {
        return $this->emailParts;
    }

    public function ownEmails(): array
    {
        return $this->ownEmails;
    }

    public function homeContributors(): array
    {
        return [];
    }

    public function siteBlocks(): array
    {
        return $this->siteBlocks;
    }

    public function blockPatterns(): array
    {
        return [];
    }

    public function untrustedTemplateFolders(): array
    {
        return [];
    }

    public function templateFilters(): array
    {
        return self::registered($this->templateFilters, static fn(\OrillaCart\Extension\Storefront\TemplateFilter $filter): string => $filter->name());
    }

    public function staffRights(): array
    {
        return self::registered($this->staffRights, static fn(StaffRight $right): string => $right->name);
    }

    public function assistantTexts(): array
    {
        return $this->assistantTexts;
    }

    public function heldWords(): array
    {
        return $this->heldWords;
    }

    public function addOnEvents(): array
    {
        return self::registered($this->addOnEvents, static fn(EventDeclaration $event): string => $event->name);
    }

    public function stores(): array
    {
        return self::registered($this->stores, static fn(StoreDeclaration $store): string => $store->name);
    }

    /**
     * What the registry would keep of these, as the add-ons registered them: of two with the same id the first, and
     * none whose id is not of the shape (WordPressExtensions::isId()).
     *
     * @template T of object
     *
     * @param list<T>                $parts
     * @param \Closure(T): string    $id
     *
     * @return list<T>
     */
    private static function registered(array $parts, \Closure $id): array
    {
        $kept = [];
        foreach ($parts as $part) {
            $key = $id($part);
            if (WordPressExtensions::isId($key) && !isset($kept[$key])) {
                $kept[$key] = $part;
            }
        }

        return array_values($kept);
    }
}
