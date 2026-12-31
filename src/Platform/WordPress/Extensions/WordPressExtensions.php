<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Assistant\Application\McpServer;
use OrillaCart\Cart\Infrastructure\WordPress\AddOnShopperCart;
use OrillaCart\Catalog\Application\AddOnAttributeSets;
use OrillaCart\Catalog\Application\AddOnMakers;
use OrillaCart\Catalog\Application\AddOnProducts;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Infrastructure\WordPress\AddOnBrands;
use OrillaCart\Catalog\Infrastructure\WordPress\AddOnCategories;
use OrillaCart\Checkout\Application\AddOnOrderPrices;
use OrillaCart\Checkout\Application\ExtensionOrders;
use OrillaCart\Coupons\Application\AddOnCoupons;
use OrillaCart\Customers\Application\CustomerSummaries;
use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Background\Job;
use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Extension\Cart\CartLineType;
use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\ShopperCart;
use OrillaCart\Extension\Catalog\AttributeSets;
use OrillaCart\Extension\Catalog\Brands;
use OrillaCart\Extension\Catalog\Catalog;
use OrillaCart\Extension\Catalog\Categories;
use OrillaCart\Extension\Catalog\FindsProducts;
use OrillaCart\Extension\Catalog\Makers;
use OrillaCart\Extension\Catalog\ProductColumn;
use OrillaCart\Extension\Catalog\ProductFilter;
use OrillaCart\Extension\Catalog\ProductLanguages;
use OrillaCart\Extension\Catalog\Products;
use OrillaCart\Extension\Catalog\WritesProducts;
use OrillaCart\Extension\Checkout\AddressCheck;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCart\Extension\Customer\Customers;
use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\SharedFields;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Event\Events;
use OrillaCart\Extension\Event\OnAddOnEvent;
use OrillaCart\Extension\Event\Question;
use OrillaCart\Extension\Event\ShopEvent;
use OrillaCart\Extension\Home\HomeContributor;
use OrillaCart\Extension\Invoice\EInvoiceSender;
use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Extension\Limit\RateLimit;
use OrillaCart\Extension\Log;
use OrillaCart\Extension\Marketing\Coupons;
use OrillaCart\Extension\Marketing\MailingList;
use OrillaCart\Extension\Marketing\Newsletter;
use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\Emails;
use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Extension\Order\CreatesOrders;
use OrillaCart\Extension\Order\FindsOrders;
use OrillaCart\Extension\Order\OrderAction;
use OrillaCart\Extension\Order\OrderColumn;
use OrillaCart\Extension\Order\OrderFilter;
use OrillaCart\Extension\Order\OrderPrices;
use OrillaCart\Extension\Order\Orders;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Privacy\HoldsPersonalData;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Extension\SavedSettings;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Extension\Security\Secrets;
use OrillaCart\Extension\SettingRules;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Extension\Shop;
use OrillaCart\Extension\Staff\StaffRight;
use OrillaCart\Extension\Storefront\BlockPattern;
use OrillaCart\Extension\Storefront\Page;
use OrillaCart\Extension\Storefront\ProductBlock;
use OrillaCart\Extension\Storefront\SiteBlock;
use OrillaCart\Extension\Storefront\TemplateFilter;
use OrillaCart\Extension\Storefront\Templates;
use OrillaCart\Extension\Storefront\UntrustedTemplateFolders;
use OrillaCart\Extension\Tax\TaxProvider;
use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Extension\Translation\Words;
use OrillaCart\Extension\Version;
use OrillaCart\Extension\Web\Requests;
use OrillaCart\Newsletter\Application\AddOnNewsletter;
use OrillaCart\Notifications\Application\ExtensionEmails;
use OrillaCart\Ordering\Application\OrderSummaries;
use OrillaCart\Platform\Twig\AddOnTemplates;
use OrillaCart\Platform\WordPress\Events\WordPressActionBridge;
use OrillaCart\Platform\WordPress\HookCallbacks;
use OrillaCart\Platform\WordPress\HookRegistrar;
use OrillaCart\Records\Application\AddOnSharedFields;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use OrillaCart\Shared\Extension\HeldWords;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Storefront\Infrastructure\WordPress\AddOnCatalog;
use OrillaCart\Storefront\Infrastructure\WordPress\ShownPage;
use OrillaCart\Translations\Application\WordLists;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * The registry add-ons fill on the orillacart_extensions action. The action runs once, the first time the shop
 * needs what is registered (at the latest on wp_loaded, for the add-ons' product blocks), after the plugin's own
 * gateways are in: so every plugin is loaded by then. A callback hooked after the action ran is logged as a
 * warning, since nothing it registers is used.
 */
final class WordPressExtensions implements Registry, InstalledExtensions
{
    public const string ACTION = 'orillacart_extensions';
    /** The container tag of the plugin's own payment gateways (config/services.php). */
    public const string GATEWAY_TAG = 'orillacart.payment_gateway';

    private RegisteredParts $parts;
    /** @var array<string, true> the add-ons left out because their tables are not ready, by the tables' name */
    private array $withoutTables = [];
    /** @var list<string> the files that hook the add-ons left out whole: by a mistake of theirs, or for their tables */
    private array $leftOut = [];
    /** Whether the add-on registering now said what it keeps of people, or that it keeps nothing. */
    private bool $saidOfPeople = false;
    private bool $collected = false;
    private bool $collecting = false;
    /** @var array<string, true> the action's callbacks when it ran, by priority and key */
    private array $heard = [];

    /**
     * @param iterable<PaymentGateway> $builtInGateways
     * @param \Closure(): Orders        $orders          a closure: reading orders needs services that need this registry
     * @param \Closure(): Products      $products        a closure, as orders
     * @param \Closure(): OrderPrices   $orderPrices     a closure, as orders
     * @param \Closure(): ProductLanguages $productLanguages a closure, as orders
     * @param \Closure(): Customers     $customers       a closure, as orders (design 61)
     * @param \Closure(): Newsletter    $newsletter      a closure, as orders
     * @param \Closure(): Coupons       $coupons         a closure, as orders
     * @param \Closure(): Emails        $emails          a closure, as orders
     * @param \Closure(): CreatesOrders $orderCreation   a closure, as orders
     * @param \Closure(): Templates     $templates       a closure: the storefront's templates are set up with what is registered
     * @param \Closure(): WritesProducts $productWriting a closure, as orders (design 69)
     * @param \Closure(): AttributeSets  $attributeSets  a closure, as orders
     * @param \Closure(): Categories     $categories     a closure, as orders
     * @param \Closure(): Catalog        $catalog        a closure, as orders (design 74)
     * @param \Closure(): ShopperCart    $shopperCart    a closure, as orders (design 87)
     * @param \Closure(): AddOnJobs      $jobs           a closure, as orders (design 84)
     * @param \Closure(): AddOnTables    $tables         a closure, as orders (design 84)
     * @param \Closure(): WordLists      $words          a closure, as orders (design 84)
     * @param \Closure(): AddOnStores    $stores         a closure, as orders (design 84)
     * @param \Closure(): SharedFields   $sharedFields   a closure, as orders
     * @param \Closure(): AddOnEvents    $events         a closure: it needs this registry (design 84)
     * @param \Closure(): Shop           $shop           a closure, as orders (design 84)
     * @param \Closure(): Page           $page           a closure, as orders (design 84)
     * @param \Closure(): Limits         $limits         a closure: it needs this registry (design 84)
     * @param \Closure(): Requests       $web            a closure, as orders (design 84)
     * @param \Closure(): Secrets        $secrets        a closure, as orders (design 84)
     * @param \Closure(): SettingRules   $settingRules   a closure, as orders (design 84)
     * @param \Closure(): SavedSettings  $savedSettings  a closure, as orders (design 84)
     * @param \Closure(): AddOnMarkups   $markups        a closure, as orders (design 84)
     */
    public function __construct(
        #[AutowireIterator(self::GATEWAY_TAG)]
        private readonly iterable $builtInGateways,
        private readonly LoggerInterface $logger,
        #[AutowireServiceClosure(OrderSummaries::class)]
        private readonly \Closure $orders,
        #[AutowireServiceClosure(AddOnProducts::class)]
        private readonly \Closure $products,
        #[AutowireServiceClosure(AddOnOrderPrices::class)]
        private readonly \Closure $orderPrices,
        #[AutowireServiceClosure(ProductTranslations::class)]
        private readonly \Closure $productLanguages,
        #[AutowireServiceClosure(CustomerSummaries::class)]
        private readonly \Closure $customers,
        #[AutowireServiceClosure(AddOnNewsletter::class)]
        private readonly \Closure $newsletter,
        #[AutowireServiceClosure(AddOnCoupons::class)]
        private readonly \Closure $coupons,
        #[AutowireServiceClosure(ExtensionEmails::class)]
        private readonly \Closure $emails,
        #[AutowireServiceClosure(ExtensionOrders::class)]
        private readonly \Closure $orderCreation,
        #[AutowireServiceClosure(AddOnTemplates::class)]
        private readonly \Closure $templates,
        #[AutowireServiceClosure(AddOnProductWriting::class)]
        private readonly \Closure $productWriting,
        #[AutowireServiceClosure(AddOnAttributeSets::class)]
        private readonly \Closure $attributeSets,
        #[AutowireServiceClosure(AddOnCategories::class)]
        private readonly \Closure $categories,
        #[AutowireServiceClosure(AddOnBrands::class)]
        private readonly \Closure $brands,
        #[AutowireServiceClosure(AddOnMakers::class)]
        private readonly \Closure $makers,
        #[AutowireServiceClosure(AddOnCatalog::class)]
        private readonly \Closure $catalog,
        #[AutowireServiceClosure(AddOnShopperCart::class)]
        private readonly \Closure $shopperCart,
        #[AutowireServiceClosure(AddOnJobs::class)]
        private readonly \Closure $jobs,
        #[AutowireServiceClosure(AddOnTables::class)]
        private readonly \Closure $tables,
        #[AutowireServiceClosure(AddOnStores::class)]
        private readonly \Closure $stores,
        #[AutowireServiceClosure(AddOnSharedFields::class)]
        private readonly \Closure $sharedFields,
        #[AutowireServiceClosure(AddOnEvents::class)]
        private readonly \Closure $events,
        #[AutowireServiceClosure(AddOnShop::class)]
        private readonly \Closure $shop,
        #[AutowireServiceClosure(ShownPage::class)]
        private readonly \Closure $page,
        #[AutowireServiceClosure(AddOnLimits::class)]
        private readonly \Closure $limits,
        #[AutowireServiceClosure(AddOnRequests::class)]
        private readonly \Closure $web,
        #[AutowireServiceClosure(AddOnSecrets::class)]
        private readonly \Closure $secrets,
        #[AutowireServiceClosure(AddOnSettingRules::class)]
        private readonly \Closure $settingRules,
        #[AutowireServiceClosure(AddOnSavedSettings::class)]
        private readonly \Closure $savedSettings,
        #[AutowireServiceClosure(AddOnMarkups::class)]
        private readonly \Closure $markups,
        #[AutowireServiceClosure(WordLists::class)]
        private readonly \Closure $words,
        #[AutowireServiceClosure(HookRegistrar::class)]
        private readonly \Closure $hooks,
        /** @var iterable<\Closure(Registry): void> what registers without WordPress, which passes the action: the docs' generator, and tests */
        private readonly iterable $besides = [],
    ) {
        $this->parts = new RegisteredParts();
    }

    public function version(): int
    {
        return Version::CURRENT;
    }

    public function paymentGateway(PaymentGateway $gateway): void
    {
        if ($this->accepts('payment gateway', $gateway->id(), $this->parts->gateways[$gateway->id()] ?? null, $gateway)) {
            $this->parts->gateways[$gateway->id()] = $gateway;
        }
    }

    public function shippingMethod(ShippingMethod $method): void
    {
        if ($this->accepts('shipping method', $method->id(), $this->parts->methods[$method->id()] ?? null, $method)) {
            $this->parts->methods[$method->id()] = $method;
        }
    }

    public function priceAdjuster(PriceAdjuster $adjuster): void
    {
        if ($this->accepts('price adjuster', $adjuster->id(), $this->parts->adjusters[$adjuster->id()] ?? null, $adjuster)) {
            $this->parts->adjusters[$adjuster->id()] = $adjuster;
        }
    }

    public function cartRule(CartRule $rule): void
    {
        $id = $rule->id();
        if (!$this->accepts('cart rule', $id, $this->parts->cartRules[$id] ?? null, $rule, dropped: false)) {
            // A rule is there to refuse: without it the shop would sell what it was to keep back. No id is one of these.
            $id .= '#' . \count($this->parts->cartRules);
        }
        $this->parts->cartRules[$id] = $rule;
    }

    public function cartLineType(CartLineType $type): void
    {
        if ($this->accepts('cart line type', $type->id(), $this->parts->cartLineTypes[$type->id()] ?? null, $type)) {
            $this->parts->cartLineTypes[$type->id()] = $type;
        }
    }

    public function checkoutField(CheckoutField $field): void
    {
        if ($this->accepts('checkout field', $field->id, $this->parts->fields[$field->id] ?? null, $field)) {
            $this->parts->fields[$field->id] = $field;
        }
    }

    public function addressCheck(AddressCheck $check): void
    {
        if ($this->accepts('address check', $check->id(), $this->parts->addressChecks[$check->id()] ?? null, $check)) {
            $this->parts->addressChecks[$check->id()] = $check;
        }
    }

    public function orderFee(OrderFee $fee): void
    {
        if ($this->accepts('order fee', $fee->id(), $this->parts->fees[$fee->id()] ?? null, $fee)) {
            $this->parts->fees[$fee->id()] = $fee;
        }
    }

    public function mailingList(MailingList $list): void
    {
        if ($this->accepts('mailing list', $list->id(), $this->parts->mailingLists[$list->id()] ?? null, $list)) {
            $this->parts->mailingLists[$list->id()] = $list;
        }
    }

    public function orderAction(OrderAction $action): void
    {
        if ($this->accepts('order action', $action->id(), $this->parts->actions[$action->id()] ?? null, $action)) {
            $this->parts->actions[$action->id()] = $action;
        }
    }

    public function orderColumn(OrderColumn $column): void
    {
        if ($this->accepts('order column', $column->id(), $this->parts->orderColumns[$column->id()] ?? null, $column)) {
            $this->parts->orderColumns[$column->id()] = $column;
        }
    }

    public function productColumn(ProductColumn $column): void
    {
        if ($this->accepts('product column', $column->id(), $this->parts->productColumns[$column->id()] ?? null, $column)) {
            $this->parts->productColumns[$column->id()] = $column;
        }
    }

    public function orderFilter(OrderFilter $filter): void
    {
        if ($this->accepts('order filter', $filter->id(), $this->parts->orderFilters[$filter->id()] ?? null, $filter)) {
            $this->parts->orderFilters[$filter->id()] = $filter;
        }
    }

    public function orderSearch(FindsOrders $search): void
    {
        if ($this->accepts('order search', $search->id(), $this->parts->orderSearches[$search->id()] ?? null, $search)) {
            $this->parts->orderSearches[$search->id()] = $search;
        }
    }

    public function productFilter(ProductFilter $filter): void
    {
        if ($this->accepts('product filter', $filter->id(), $this->parts->productFilters[$filter->id()] ?? null, $filter)) {
            $this->parts->productFilters[$filter->id()] = $filter;
        }
    }

    public function productSearch(FindsProducts $search): void
    {
        if ($this->accepts('product search', $search->id(), $this->parts->productSearches[$search->id()] ?? null, $search)) {
            $this->parts->productSearches[$search->id()] = $search;
        }
    }

    public function orderAdjuster(OrderAdjuster $adjuster): void
    {
        if ($this->accepts('order adjuster', $adjuster->id(), $this->parts->orderAdjusters[$adjuster->id()] ?? null, $adjuster)) {
            $this->parts->orderAdjusters[$adjuster->id()] = $adjuster;
        }
    }

    public function orderPrices(): OrderPrices
    {
        return ($this->orderPrices)();
    }

    public function eInvoiceSender(EInvoiceSender $sender): void
    {
        if ($this->accepts('e-invoice sender', $sender->id(), $this->parts->eInvoiceSenders[$sender->id()] ?? null, $sender)) {
            $this->parts->eInvoiceSenders[$sender->id()] = $sender;
        }
    }

    public function eInvoiceSenders(): array
    {
        return array_values($this->filled()->eInvoiceSenders);
    }

    public function taxProvider(TaxProvider $provider): void
    {
        if ($this->accepts('tax provider', $provider->id(), $this->parts->taxProviders[$provider->id()] ?? null, $provider)) {
            $this->parts->taxProviders[$provider->id()] = $provider;
        }
    }

    public function assistantTool(AssistantTool $tool): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register an assistant tool on the %s action.', self::ACTION));
        }
        $name = $tool->name();
        if (isset($this->parts->assistantTools[$name])) {
            $this->logger->error('Two of the assistant tools use the name "{id}": {first} and {second}. The second is left out.', ['id' => $name, 'first' => $this->parts->assistantTools[$name]::class, 'second' => $tool::class]);

            return;
        }
        $this->parts->assistantTools[$name] = $tool;
    }

    public function assistantTools(): array
    {
        return array_values($this->filled()->assistantTools);
    }

    public function productBlock(ProductBlock $block): void
    {
        // Product and site blocks share the add-ons' block names (orillacart-addon/{id}).
        if ($this->accepts('product block', $block->id(), $this->parts->productBlocks[$block->id()] ?? $this->parts->siteBlocks[$block->id()] ?? null, $block)) {
            $this->parts->productBlocks[$block->id()] = $block;
        }
    }

    public function productBlocks(): array
    {
        return array_values($this->filled()->productBlocks);
    }

    public function siteBlock(SiteBlock $block): void
    {
        if ($this->accepts('site block', $block->id(), $this->parts->siteBlocks[$block->id()] ?? $this->parts->productBlocks[$block->id()] ?? null, $block)) {
            $this->parts->siteBlocks[$block->id()] = $block;
        }
    }

    public function siteBlocks(): array
    {
        return array_values($this->filled()->siteBlocks);
    }

    public function blockPattern(BlockPattern $pattern): void
    {
        if ($this->accepts('block pattern', $pattern->id(), $this->parts->blockPatterns[$pattern->id()] ?? null, $pattern)) {
            $this->parts->blockPatterns[$pattern->id()] = $pattern;
        }
    }

    public function blockPatterns(): array
    {
        return array_values($this->filled()->blockPatterns);
    }

    public function untrustedTemplates(UntrustedTemplateFolders $folders): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register untrusted template folders on the %s action.', self::ACTION));
        }
        $this->parts->untrustedFolders[] = $folders;
    }

    public function untrustedTemplateFolders(): array
    {
        return $this->filled()->untrustedFolders;
    }

    public function templateFilter(TemplateFilter $filter): void
    {
        if ($this->accepts('template filter', $filter->name(), $this->parts->templateFilters[$filter->name()] ?? null, $filter)) {
            $this->parts->templateFilters[$filter->name()] = $filter;
        }
    }

    public function templateFilters(): array
    {
        return array_values($this->filled()->templateFilters);
    }

    public function templates(): Templates
    {
        return self::given($this->templates, Templates::class);
    }

    public function emailPart(EmailPart $part): void
    {
        if ($this->accepts('email part', $part->id(), $this->parts->emailParts[$part->id()] ?? null, $part)) {
            $this->parts->emailParts[$part->id()] = $part;
        }
    }

    public function emailParts(): array
    {
        return array_values($this->filled()->emailParts);
    }

    public function ownEmail(OwnEmail $email): void
    {
        if ($this->accepts('email', $email->id(), $this->parts->ownEmails[$email->id()] ?? null, $email)) {
            $this->parts->ownEmails[$email->id()] = $email;
        }
    }

    public function ownEmails(): array
    {
        $emails = $this->filled()->ownEmails;
        foreach ($this->parts->ownEmailLists as $list) {
            try {
                foreach ($list() as $email) {
                    if ($this->fits('email', $email->id(), $emails[$email->id()] ?? null, $email, 'left out')) {
                        $emails[$email->id()] = $email;
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->error('The emails an add-on lists are left out, from the first that failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            }
        }

        return array_values($emails);
    }

    public function ownEmailsFrom(\Closure $emails): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register a list of emails on the %s action.', self::ACTION));
        }
        $this->parts->ownEmailLists[] = $emails;
    }

    public function homeContributor(HomeContributor $contributor): void
    {
        if ($this->accepts('home contributor', $contributor->id(), $this->parts->homeContributors[$contributor->id()] ?? null, $contributor)) {
            $this->parts->homeContributors[$contributor->id()] = $contributor;
        }
    }

    public function homeContributors(): array
    {
        return array_values($this->filled()->homeContributors);
    }

    public function orders(): Orders
    {
        return ($this->orders)();
    }

    public function products(): Products
    {
        return ($this->products)();
    }

    public function customers(): Customers
    {
        return self::given($this->customers, Customers::class);
    }

    public function sharedFields(): SharedFields
    {
        return self::given($this->sharedFields, SharedFields::class);
    }

    public function newsletter(): Newsletter
    {
        return self::given($this->newsletter, Newsletter::class);
    }

    public function coupons(): Coupons
    {
        return self::given($this->coupons, Coupons::class);
    }

    public function emails(): Emails
    {
        return self::given($this->emails, Emails::class);
    }

    public function orderCreation(): CreatesOrders
    {
        return self::given($this->orderCreation, CreatesOrders::class);
    }

    public function productWriting(): WritesProducts
    {
        return self::given($this->productWriting, WritesProducts::class);
    }

    public function attributeSets(): AttributeSets
    {
        return self::given($this->attributeSets, AttributeSets::class);
    }

    public function catalog(): Catalog
    {
        return self::given($this->catalog, Catalog::class);
    }

    public function categories(): Categories
    {
        return self::given($this->categories, Categories::class);
    }

    public function brands(): Brands
    {
        return self::given($this->brands, Brands::class);
    }

    public function makers(): Makers
    {
        return self::given($this->makers, Makers::class);
    }

    public function productLanguages(): ProductLanguages
    {
        return ($this->productLanguages)();
    }

    public function add(string $class, \Closure $make): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Add a class on the %s action.', self::ACTION));
        }
        AddedClass::read($class, $make, $this->parts, fn(string $call, array $arguments) => $this->backgroundJobs()->later($call, array_values($arguments)));
    }

    public function event(EventDeclaration $event): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Declare an event on the %s action.', self::ACTION));
        }
        AddOnEvents::check($event);
        if (isset($this->parts->events[$event->name])) {
            // Not one left out: its listeners would be told of the other add-on's, with other values.
            throw new \LogicException(\sprintf('The event "%s" is declared already.', $event->name));
        }
        $this->parts->events[$event->name] = $event;
    }

    public function events(): Events
    {
        return self::given($this->events, Events::class);
    }

    /** @return list<EventDeclaration> the events the add-ons declare */
    public function addOnEvents(): array
    {
        return array_values($this->filled()->events);
    }

    /**
     * The event an active add-on declares by this name.
     *
     * @throws \LogicException while add-ons still register: who listens is not known yet
     */
    public function addOnEvent(string $name): ?EventDeclaration
    {
        if ($this->collecting) {
            throw new \LogicException(\sprintf('The event "%s" was announced while add-ons register: announce it when it happens.', $name));
        }
        return $this->filled()->events[$name] ?? null;
    }

    public function staffRight(StaffRight $right): void
    {
        $taken = $this->parts->staffRights[$right->name] ?? null;
        if ($taken !== null) {
            // Not one left out: staff given the first's right would be let into the second's routes.
            throw new \LogicException(\sprintf('The staff right "%s" (%s) has the name of another\'s (%s).', $right->name, $right->label, $taken->label));
        }
        if (trim($right->label) === '') {
            throw new \LogicException(\sprintf('The staff right "%s" says nothing the owner could read.', $right->name));
        }
        if ($this->accepts('staff right', $right->name, null, $right)) {
            $this->parts->staffRights[$right->name] = $right;
        }
    }

    public function staffRights(): array
    {
        return array_values($this->filled()->staffRights);
    }

    public function adminScreen(AdminScreen $screen): void
    {
        if ($this->accepts('admin screen', $screen->id, null, $screen)) {
            $this->parts->screens[$screen->id] = AddedScreen::of($screen, $this->parts, self::hosts());
        }
    }

    /** @return list<AddedScreen> */
    public function adminScreens(): array
    {
        return array_values($this->filled()->screens);
    }

    /**
     * The hosts the site's own files are on: its own, its admin's, and that of its plugins, which may be another.
     *
     * @return list<string> in lowercase
     */
    private static function hosts(): array
    {
        $hosts = array_map(static fn(string $url): mixed => wp_parse_url($url, \PHP_URL_HOST), [home_url(), admin_url(), plugins_url()]);

        return array_map(strtolower(...), array_values(array_filter($hosts, \is_string(...))));
    }

    public function route(Route $route, \Closure $answer, ?Tool $tool = null): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register a route on the %s action.', self::ACTION));
        }
        if (\is_string($tool?->describe)) {
            throw new \LogicException(\sprintf('The route "%s" has no class whose method "%s" says what a call would do: give a closure.', $route->path, $tool->describe));
        }
        AddedRoute::add($route, $answer, HookCallbacks::describe($answer), $tool, $tool?->describe, $this->parts);
    }

    /** @return list<AddedRoute> */
    public function routes(): array
    {
        return array_values($this->filled()->routes);
    }

    public function assistantText(AssistantText $text): void
    {
        if (preg_match('#^[a-z][a-z0-9-]*://[A-Za-z0-9._/-]{1,200}\z#', $text->uri) !== 1 || !\in_array($text->type, ['text/markdown', 'text/plain', 'application/json'], true)) {
            throw new \LogicException(\sprintf('The assistant\'s text "%s" is not at an address such as bookings://guide, or is not markdown, plain text or JSON.', $text->uri));
        }
        if (\in_array($text->uri, McpServer::TEXTS, true) || array_any($this->parts->assistantTexts, static fn(AssistantText $other): bool => $other->uri === $text->uri)) {
            throw new \LogicException(\sprintf('The assistant has a text at "%s" already.', $text->uri));
        }
        if ($this->accepts('text for the assistant', $text->name, $this->parts->assistantTexts[$text->name] ?? null, $text)) {
            $this->parts->assistantTexts[$text->name] = $text;
        }
    }

    public function assistantTexts(): array
    {
        return array_values($this->filled()->assistantTexts);
    }

    public function jobs(): Jobs
    {
        return $this->backgroundJobs();
    }

    public function tables(Tables $tables): Database
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Give the shop your tables on the %s action.', self::ACTION));
        }
        if (isset($this->parts->tables[$tables->name])) {
            // Not one left out: the second would read and write the first's.
            throw new \LogicException(\sprintf('Another add-on\'s tables are called "%s" already.', $tables->name));
        }
        try {
            $database = $this->addOnTables()->open($tables);
        } catch (TablesNotReady $e) {
            if ($e->onHere) {
                $this->withoutTables[$tables->name] = true;
            }

            throw $e;
        }
        $this->parts->tables[$tables->name] = true;

        return $database;
    }

    public function words(HoldsWords $holder, bool $ownScreen = false): Words
    {
        $name = $holder->name();
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register who holds words to translate on the %s action.', self::ACTION));
        }
        if (!self::isId($name) || \strlen($name) > 32 || isset($this->parts->words[$name])) {
            // Not one left out: the second would read and write the first's translations.
            throw new \LogicException(\sprintf('The name "%s" of who holds words to translate is another\'s, or is not lowercase letters, digits and underscores, up to 32.', $name));
        }
        $this->parts->words[$name] = new HeldWords($holder, $ownScreen);
        return self::given($this->words, WordLists::class)->open($holder);
    }

    public function heldWords(): array
    {
        return array_values($this->filled()->words);
    }

    public function store(StoreDeclaration $declaration): Store
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Declare what your add-on keeps on the %s action.', self::ACTION));
        }
        if (isset($this->parts->stores[$declaration->name])) {
            // Not one left out: the second would read and write the first's.
            throw new \LogicException(\sprintf('Another add-on\'s store is called "%s" already.', $declaration->name));
        }
        $store = self::given($this->stores, AddOnStores::class)->open($declaration);
        $this->parts->stores[$declaration->name] = $declaration;

        return $store;
    }

    public function stores(): array
    {
        return array_values($this->filled()->stores);
    }

    public function personalData(HoldsPersonalData $holder): void
    {
        $id = $holder->id();
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register who holds personal data on the %s action.', self::ACTION));
        }
        if (!self::isId($id) || isset($this->parts->personalData[$id])) {
            // Not one left out: what it holds would stay when a person is erased, and nobody would hear of it.
            throw new \LogicException(\sprintf('The id "%s" of who holds personal data is another\'s, or is not lowercase letters, digits and underscores, up to 40.', $id));
        }
        $this->parts->personalData[$id] = $holder;
        $this->saidOfPeople = true;
    }

    public function keepsNoPersonalData(): void
    {
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Say what is kept of people on the %s action.', self::ACTION));
        }
        $this->saidOfPeople = true;
    }

    /** @return list<HoldsPersonalData> */
    public function personalDataHolders(): array
    {
        return array_values($this->filled()->personalData);
    }

    /** @return list<string> the add-ons left out of this request because their tables are not ready */
    public function withoutTheirTables(): array
    {
        $this->collect();

        return array_keys($this->withoutTables);
    }

    /** @return list<string> the files that hook the add-ons left out of this request, whatever for */
    public function leftOut(): array
    {
        $this->collect();

        return $this->leftOut;
    }

    public function transactions(): Transactions
    {
        return $this->addOnTables()->transactions();
    }

    /**
     * Runs the steps of the add-ons' tables that this site has not run: for an upgrade, once the shop's own tables are
     * done. An add-on left out before is in from the next request on.
     *
     * @return array<string, string> why, for each add-on whose tables are still not ready
     */
    public function bringTablesUp(): array
    {
        $this->collect();

        return $this->addOnTables()->bringUpWaiting();
    }

    private function addOnTables(): AddOnTables
    {
        return self::given($this->tables, AddOnTables::class);
    }

    /** What an add-on's job runs, by the name the job gives it; null when no active add-on has it. */
    public function call(string $call): ?AddedMethod
    {
        return $this->filled()->calls[$call] ?? null;
    }

    /** What the call's job says of itself; null for a call that is no job's. */
    public function job(string $call): ?Job
    {
        return $this->filled()->jobs[$call] ?? null;
    }

    /** @return list<AddedMethod> the add-ons' methods to ask before a change */
    public function asked(Question $question): array
    {
        return $this->filled()->asked[$question->value] ?? [];
    }

    /** @return array<string, Interval> the calls that run on a schedule */
    public function schedules(): array
    {
        return $this->filled()->schedules;
    }

    private function backgroundJobs(): AddOnJobs
    {
        return self::given($this->jobs, AddOnJobs::class);
    }

    public function shop(): Shop
    {
        return self::given($this->shop, Shop::class);
    }

    public function shopperCart(): ShopperCart
    {
        return self::given($this->shopperCart, ShopperCart::class);
    }

    public function page(): Page
    {
        return self::given($this->page, Page::class);
    }

    public function limits(): Limits
    {
        return self::given($this->limits, Limits::class);
    }

    public function web(): Requests
    {
        return self::given($this->web, Requests::class);
    }

    public function secrets(): Secrets
    {
        return self::given($this->secrets, Secrets::class);
    }

    public function settingRules(): SettingRules
    {
        return self::given($this->settingRules, SettingRules::class);
    }

    public function savedSettings(): SavedSettings
    {
        return self::given($this->savedSettings, SavedSettings::class);
    }

    /**
     * @template T of object
     *
     * @param \Closure(): mixed $make
     * @param class-string<T>   $kind
     *
     * @return T
     */
    private static function given(\Closure $make, string $kind): object
    {
        $given = $make();

        return $given instanceof $kind ? $given : throw new \LogicException(\sprintf('The shop has no %s to give.', $kind));
    }

    public function markup(string $id): Markup
    {
        if (!self::isId($id)) {
            throw new \LogicException(\sprintf('"%s" is no id: lowercase letters, digits and underscores, up to 40.', $id));
        }

        return self::given($this->markups, AddOnMarkups::class)->of($id);
    }

    public function rateLimit(RateLimit $limit): void
    {
        if (isset($this->parts->limits[$limit->name])) {
            // Not one left out: each add-on's tries would count against the other's.
            throw new \LogicException(\sprintf('The limit "%s" is another\'s already.', $limit->name));
        }
        if ($this->accepts('rate limit', $limit->name, null, $limit)) {
            $this->parts->limits[$limit->name] = $limit;
        }
    }

    public function limitNamed(string $name): ?RateLimit
    {
        return $this->filled()->limits[$name] ?? null;
    }

    public function holdsSecrets(HoldsSecrets $holder): void
    {
        $id = $holder->id();
        if (isset($this->parts->secretHolders[$id])) {
            // Not one left out: what it keeps would stay sealed with an old key, and nobody would hear of it.
            throw new \LogicException(\sprintf('The id "%s" of who holds secrets is another\'s already.', $id));
        }
        if ($this->accepts('holder of secrets', $id, null, $holder)) {
            $this->parts->secretHolders[$id] = $holder;
        }
    }

    /** @return list<HoldsSecrets> */
    public function secretHolders(): array
    {
        return array_values($this->filled()->secretHolders);
    }

    public function log(): Log
    {
        return new ExtensionLog($this->logger);
    }

    public function paymentGateways(): array
    {
        return array_values($this->filled()->gateways);
    }

    public function shippingMethods(): array
    {
        return array_values($this->filled()->methods);
    }

    public function priceAdjusters(): array
    {
        return array_values($this->filled()->adjusters);
    }

    public function cartRules(): array
    {
        return array_values($this->filled()->cartRules);
    }

    public function cartLineTypes(): array
    {
        return array_values($this->filled()->cartLineTypes);
    }

    public function checkoutFields(): array
    {
        return array_values($this->filled()->fields);
    }

    public function addressChecks(): array
    {
        return array_values($this->filled()->addressChecks);
    }

    public function orderFees(): array
    {
        return array_values($this->filled()->fees);
    }

    public function mailingLists(): array
    {
        return array_values($this->filled()->mailingLists);
    }

    public function orderActions(): array
    {
        return array_values($this->filled()->actions);
    }

    public function orderColumns(): array
    {
        return array_values($this->filled()->orderColumns);
    }

    public function productColumns(): array
    {
        return array_values($this->filled()->productColumns);
    }

    public function orderFilters(): array
    {
        return array_values($this->filled()->orderFilters);
    }

    public function orderSearches(): array
    {
        return array_values($this->filled()->orderSearches);
    }

    public function productFilters(): array
    {
        return array_values($this->filled()->productFilters);
    }

    public function productSearches(): array
    {
        return array_values($this->filled()->productSearches);
    }

    public function taxProviders(): array
    {
        return array_values($this->filled()->taxProviders);
    }

    public function orderAdjusters(): array
    {
        return array_values($this->filled()->orderAdjusters);
    }

    /** Whether an add-on's part may have this id: lowercase letters, digits and underscores, up to 40, from a letter. */
    public static function isId(string $id): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{0,39}\z/', $id) === 1;
    }

    /** @param bool $dropped what the log says becomes of one that cannot be */
    private function accepts(string $kind, string $id, ?object $taken, object $registered, bool $dropped = true): bool
    {
        $outcome = $dropped ? 'left out' : 'asked all the same; give it an id of its own';
        if (!$this->collecting) {
            throw new \LogicException(\sprintf('Register a %s on the %s action.', $kind, self::ACTION));
        }

        return $this->fits($kind, $id, $taken, $registered, $outcome);
    }

    private function fits(string $kind, string $id, ?object $taken, object $registered, string $outcome): bool
    {
        if (!self::isId($id)) {
            $this->logger->error('A {kind} was registered with the id "{id}"; ids are lowercase letters, digits and underscores, up to 40. It is {outcome}.', ['kind' => $kind, 'id' => $id, 'outcome' => $outcome]);

            return false;
        }
        if ($taken !== null) {
            $this->logger->error('Two of the {kind}s use the id "{id}": {first} and {second}. The second is {outcome}.', ['kind' => $kind, 'id' => $id, 'first' => $taken::class, 'second' => $registered::class, 'outcome' => $outcome]);

            return false;
        }

        return true;
    }

    public function isTaken(string $part, string $id): bool
    {
        if (!$this->collecting) {
            $this->collect();
        }

        return isset($this->parts->of($part)[$id]);
    }

    /** What the add-ons registered, once they were read: reading them may put another object in $parts. */
    private function filled(): RegisteredParts
    {
        $this->collect();

        return $this->parts;
    }

    private function collect(): void
    {
        if ($this->collected) {
            $this->warnOfLateCallbacks();

            return;
        }
        $this->collected = true;
        $this->collecting = true;
        try {
            foreach ($this->builtInGateways as $gateway) {
                $this->paymentGateway($gateway);
            }
            foreach ($this->besides as $registers) {
                $this->whole(fn() => $registers($this), 'besides');
            }
            if (\function_exists('do_action')) {
                // By the registry the action passes: a callback guarded once may register with another site's later.
                HookCallbacks::guard(self::ACTION, static function (\Closure $register, mixed $callback, array $arguments): void {
                    $registry = $arguments[0] ?? null;
                    $registry instanceof self ? $registry->whole($register, HookCallbacks::describe($callback), HookCallbacks::file($callback)) : $register();
                });
                do_action(self::ACTION, $this);
                $this->listen();
                $this->heard = array_fill_keys(array_keys(HookCallbacks::of(self::ACTION)), true);
            }
        } finally {
            $this->collecting = false;
        }
    }

    /** The add-ons' handlers hear of the shop's events and the add-ons' from now on, each as a callback of its WordPress action. */
    private function listen(): void
    {
        if ($this->parts->handlers === []) {
            return;
        }
        $registrar = $this->registrar();
        foreach ($this->parts->handlers as $handler) {
            $name = substr($handler->event, \strlen(AddOnEvent::PREFIX));
            if ($handler->event === AddOnEvent::PREFIX . OnAddOnEvent::ANY) {
                foreach ($this->parts->events as $event) {
                    // Its own name there: the same method may hear of one of them by its name too.
                    $registrar->hear(WordPressActionBridge::PREFIX . AddOnEvent::PREFIX . $event->name, AddOnListeners::class, 'heardAny', $handler->name() . ' (any)', [$event->name, $handler->name()]);
                }

                continue;
            }
            if (str_starts_with($handler->event, AddOnEvent::PREFIX) && !isset($this->parts->events[$name]) && ShopEvent::tryFrom($name) !== null) {
                // The add-on it waits for may be off; one that waits for the shop's own event is mistaken.
                $this->logger->warning('{handler} waits for an add-on\'s event "{event}", which none declares; the shop\'s event of that name is heard with #[OnEvent] and ShopEvent.', ['handler' => $handler->name(), 'event' => $name]);
            }
            $registrar->hear(WordPressActionBridge::PREFIX . $handler->event, AddOnListeners::class, 'heard', $handler->name(), [$handler->event, $handler->name()]);
        }
    }

    private function registrar(): HookRegistrar
    {
        return self::given($this->hooks, HookRegistrar::class);
    }

    /** Reads what the add-ons register, if nothing asked for it yet. */
    public function collected(): void
    {
        $this->collect();
    }

    /** An active add-on's method hearing of the event, by its name; null when this site has none. */
    public function handler(string $event, string $name): ?AddedHandler
    {
        // Asked at every event: once it is read there is nothing to look for.
        if (!$this->collected) {
            $this->collect();
        }

        return array_find($this->parts->handlers, static fn(AddedHandler $handler): bool => $handler->event === $event && $handler->name() === $name);
    }

    /**
     * One add-on's registration, taken whole or not at all: one that throws is logged and leaves nothing it had
     * registered, since half an add-on may be a payment method without the rule that guards it. The shop and the
     * add-ons after it go on. So is one that does not say what it keeps of people: nobody would know, when a person
     * is erased, that its part was not.
     *
     * @param \Closure(): void $register
     */
    private function whole(\Closure $register, string $addOn, string $file = ''): void
    {
        $before = clone $this->parts;
        $this->saidOfPeople = false;
        try {
            $register();
            if (!$this->saidOfPeople) {
                throw new \LogicException('It does not say what it keeps of people. Call $registry->personalData() with what gives it out and erases it, or $registry->keepsNoPersonalData() when it keeps nothing.');
            }
        } catch (TablesNotReady) {
            $this->parts = $before;
            $this->leftOut[] = $file;
        } catch (\Throwable $e) {
            $this->parts = $before;
            $this->leftOut[] = $file;
            $this->logger->error('An add-on failed while registering and is left out, all it adds with it ({callback}): {message}', ['callback' => $addOn, 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }

    /**
     * An add-on hooked on the action after it ran (in a late hook, or after the shop read the registry): it would
     * lose everything it registers, its payment methods too, without a word. Each is logged once.
     */
    private function warnOfLateCallbacks(): void
    {
        foreach (HookCallbacks::of(self::ACTION) as $key => $callback) {
            if (isset($this->heard[$key])) {
                continue;
            }
            $this->heard[$key] = true;
            $this->logger->warning('An add-on hooked {action} after the shop read what add-ons register ({callback}); nothing it registers is used. Hook it when the plugin loads.', ['action' => self::ACTION, 'callback' => HookCallbacks::describe($callback)]);
        }
    }
}
