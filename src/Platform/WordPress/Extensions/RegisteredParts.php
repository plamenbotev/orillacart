<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Background\Job;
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
use OrillaCart\Extension\Limit\RateLimit;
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
use OrillaCart\Extension\Privacy\HoldsPersonalData;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Extension\Staff\StaffRight;
use OrillaCart\Extension\Storefront\BlockPattern;
use OrillaCart\Extension\Storefront\ProductBlock;
use OrillaCart\Extension\Storefront\SiteBlock;
use OrillaCart\Extension\Storefront\TemplateFilter;
use OrillaCart\Extension\Storefront\UntrustedTemplateFolders;
use OrillaCart\Extension\Tax\TaxProvider;
use OrillaCart\Shared\Extension\HeldWords;

/**
 * Everything add-ons registered, in one place: a copy made before an add-on registers puts all of it back when the
 * add-on fails, whatever kinds it had registered (design 84). A new kind of part belongs here, so none is forgotten.
 */
final class RegisteredParts
{
    /** @var array<string, PaymentGateway> */
    public array $gateways = [];
    /** @var array<string, ShippingMethod> */
    public array $methods = [];
    /** @var array<string, PriceAdjuster> */
    public array $adjusters = [];
    /** @var array<string, CartRule> */
    public array $cartRules = [];
    /** @var array<string, CartLineType> */
    public array $cartLineTypes = [];
    /** @var array<string, CheckoutField> */
    public array $fields = [];
    /** @var array<string, AddressCheck> */
    public array $addressChecks = [];
    /** @var array<string, OrderFee> */
    public array $fees = [];
    /** @var array<string, OrderAction> */
    public array $actions = [];
    /** @var array<string, MailingList> */
    public array $mailingLists = [];
    /** @var array<string, OrderColumn> */
    public array $orderColumns = [];
    /** @var array<string, ProductColumn> */
    public array $productColumns = [];
    /** @var array<string, OrderFilter> */
    public array $orderFilters = [];
    /** @var array<string, FindsOrders> */
    public array $orderSearches = [];
    /** @var array<string, ProductFilter> */
    public array $productFilters = [];
    /** @var array<string, FindsProducts> */
    public array $productSearches = [];
    /** @var array<string, TaxProvider> */
    public array $taxProviders = [];
    /** @var array<string, EInvoiceSender> */
    public array $eInvoiceSenders = [];
    /** @var array<string, OrderAdjuster> */
    public array $orderAdjusters = [];
    /** @var array<string, AssistantTool> */
    public array $assistantTools = [];
    /** @var array<string, ProductBlock> */
    public array $productBlocks = [];
    /** @var array<string, HomeContributor> */
    public array $homeContributors = [];
    /** @var array<string, EmailPart> */
    public array $emailParts = [];
    /** @var array<string, OwnEmail> */
    public array $ownEmails = [];
    /** @var list<\Closure(): iterable<OwnEmail>> */
    public array $ownEmailLists = [];
    /** @var array<string, SiteBlock> */
    public array $siteBlocks = [];
    /** @var array<string, BlockPattern> */
    public array $blockPatterns = [];
    /** @var list<UntrustedTemplateFolders> */
    public array $untrustedFolders = [];
    /** @var array<string, TemplateFilter> */
    public array $templateFilters = [];
    /** @var array<class-string, true> the classes given to the shop (AddedClass) */
    public array $classes = [];
    /** @var array<string, EventDeclaration> the add-ons' own events, by name */
    public array $events = [];
    /** @var list<AddedHandler> */
    public array $handlers = [];
    /** @var array<string, list<AddedMethod>> the methods asked before a change, by the question's value */
    public array $asked = [];
    /** @var array<string, AddedMethod> what may run in the background, by the name its job gives it */
    public array $calls = [];
    /** @var array<string, Job> what the calls that are jobs say of themselves, by the call */
    public array $jobs = [];
    /** @var array<string, RateLimit> */
    public array $limits = [];
    /** @var array<string, HoldsSecrets> */
    public array $secretHolders = [];
    /** @var array<string, StaffRight> */
    public array $staffRights = [];
    /** @var array<string, AddedRoute> by their keys */
    public array $routes = [];
    /** @var array<string, AssistantText> */
    public array $assistantTexts = [];
    /** @var array<string, HeldWords> */
    public array $words = [];
    /** @var array<string, AddedScreen> */
    public array $screens = [];
    /** @var array<string, HoldsPersonalData> */
    public array $personalData = [];
    /** @var array<string, true> the names of the add-ons with tables of their own */
    public array $tables = [];
    /** @var array<string, StoreDeclaration> what the add-ons keep in the shop's store, by its name */
    public array $stores = [];
    /** @var array<string, Interval> the calls that run on a schedule */
    public array $schedules = [];

    /**
     * The parts one method of the registry registers, by their ids.
     *
     * @return array<string, object>
     *
     * @throws \LogicException for a method that registers nothing by an id
     */
    public function of(string $method): array
    {
        return match ($method) {
            'paymentGateway' => $this->gateways,
            'shippingMethod' => $this->methods,
            'priceAdjuster' => $this->adjusters,
            'orderAdjuster' => $this->orderAdjusters,
            'cartRule' => $this->cartRules,
            'cartLineType' => $this->cartLineTypes,
            'checkoutField' => $this->fields,
            'addressCheck' => $this->addressChecks,
            'orderFee' => $this->fees,
            'orderAction' => $this->actions,
            'orderColumn' => $this->orderColumns,
            'productColumn' => $this->productColumns,
            'mailingList' => $this->mailingLists,
            'orderFilter' => $this->orderFilters,
            'orderSearch' => $this->orderSearches,
            'productFilter' => $this->productFilters,
            'productSearch' => $this->productSearches,
            'taxProvider' => $this->taxProviders,
            'eInvoiceSender' => $this->eInvoiceSenders,
            'assistantTool' => $this->assistantTools,
            'productBlock', 'siteBlock' => $this->productBlocks + $this->siteBlocks,
            'homeContributor' => $this->homeContributors,
            'emailPart' => $this->emailParts,
            'ownEmail' => $this->ownEmails,
            'event' => $this->events,
            'blockPattern' => $this->blockPatterns,
            'templateFilter' => $this->templateFilters,
            default => throw new \LogicException(\sprintf('The registry registers nothing by an id with "%s".', $method)),
        };
    }
}
