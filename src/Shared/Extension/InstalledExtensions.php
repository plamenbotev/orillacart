<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Extension;

use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Assistant\AssistantTool;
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
use OrillaCart\Extension\Home\HomeContributor;
use OrillaCart\Extension\Invoice\EInvoiceSender;
use OrillaCart\Extension\Marketing\MailingList;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Extension\Order\FindsOrders;
use OrillaCart\Extension\Order\OrderAction;
use OrillaCart\Extension\Order\OrderColumn;
use OrillaCart\Extension\Order\OrderFilter;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Extension\Staff\StaffRight;
use OrillaCart\Extension\Storefront\BlockPattern;
use OrillaCart\Extension\Storefront\ProductBlock;
use OrillaCart\Extension\Storefront\SiteBlock;
use OrillaCart\Extension\Storefront\TemplateFilter;
use OrillaCart\Extension\Storefront\UntrustedTemplateFolders;
use OrillaCart\Extension\Tax\TaxProvider;

/**
 * What the shop has through the extension API: its own payment gateways and those add-ons registered, and the
 * add-ons' shipping methods, price adjusters, cart rules, checkout fields, address checks, order fees, order actions export columns, and the filters and searches of the orders and products lists, each
 * in the order they were registered.
 */
interface InstalledExtensions
{
    /**
     * @return list<PaymentGateway> the built-in ones first, in their order, then the add-ons'
     */
    public function paymentGateways(): array;

    /**
     * @return list<ShippingMethod>
     */
    public function shippingMethods(): array;

    /**
     * @return list<PriceAdjuster>
     */
    public function priceAdjusters(): array;

    /**
     * @return list<CartRule>
     */
    public function cartRules(): array;

    /**
     * @return list<CartLineType>
     */
    public function cartLineTypes(): array;

    /**
     * @return list<CheckoutField>
     */
    public function checkoutFields(): array;

    /**
     * @return list<AddressCheck>
     */
    public function addressChecks(): array;

    /**
     * @return list<OrderFee>
     */
    public function orderFees(): array;

    /**
     * @return list<MailingList>
     */
    public function mailingLists(): array;

    /**
     * @return list<OrderAction>
     */
    public function orderActions(): array;

    /**
     * @return list<OrderColumn>
     */
    public function orderColumns(): array;

    /**
     * @return list<ProductColumn>
     */
    public function productColumns(): array;

    /**
     * @return list<OrderFilter>
     */
    public function orderFilters(): array;

    /**
     * @return list<FindsOrders>
     */
    public function orderSearches(): array;

    /**
     * @return list<ProductFilter>
     */
    public function productFilters(): array;

    /**
     * @return list<FindsProducts>
     */
    public function productSearches(): array;

    /**
     * @return list<TaxProvider>
     */
    public function taxProviders(): array;

    /**
     * @return list<EInvoiceSender>
     */
    public function eInvoiceSenders(): array;

    /**
     * @return list<OrderAdjuster>
     */
    public function orderAdjusters(): array;

    /**
     * Add-ons' tools for the AI assistant, by name.
     *
     * @return list<AssistantTool>
     */
    public function assistantTools(): array;

    /** @return list<AssistantText> what add-ons give the assistant to read */
    public function assistantTexts(): array;

    /**
     * Add-ons' blocks for product pages, cards and landing pages, by id.
     *
     * @return list<ProductBlock>
     */
    public function productBlocks(): array;

    /**
     * What add-ons put on the Home screen, by id.
     *
     * @return list<HomeContributor>
     */
    public function homeContributors(): array;

    /**
     * What add-ons say in the shop's emails, by id (extension API 46).
     *
     * @return list<EmailPart>
     */
    public function emailParts(): array;

    /**
     * The emails add-ons send, which the owner lays out, by id (extension API 64).
     *
     * @return list<OwnEmail>
     */
    public function ownEmails(): array;

    /**
     * Add-ons' blocks for the whole site, by id (extension API 24).
     *
     * @return list<SiteBlock>
     */
    public function siteBlocks(): array;

    /**
     * Add-ons' block patterns, by id (extension API 28).
     *
     * @return list<BlockPattern>
     */
    public function blockPatterns(): array;

    /**
     * Add-ons' untrusted template folders (extension API 24).
     *
     * @return list<UntrustedTemplateFolders>
     */
    public function untrustedTemplateFolders(): array;

    /**
     * Add-ons' filters for the storefront's templates, by name (extension API 24).
     *
     * @return list<TemplateFilter>
     */
    public function templateFilters(): array;

    /**
     * Add-ons' rights for the shop's staff roles (extension API 41).
     *
     * @return list<StaffRight>
     */
    public function staffRights(): array;

    /**
     * The events add-ons declare (extension API 42).
     *
     * @return list<EventDeclaration>
     */
    public function addOnEvents(): array;

    /**
     * The words add-ons hold for the owner to translate (extension API 42).
     *
     * @return list<HeldWords>
     */
    public function heldWords(): array;

    /**
     * What add-ons keep in the shop's store (extension API 42).
     *
     * @return list<StoreDeclaration>
     */
    public function stores(): array;
}
