<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\Tool;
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
use OrillaCart\Extension\Home\HomeContributor;
use OrillaCart\Extension\Invoice\EInvoiceSender;
use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Extension\Limit\RateLimit;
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
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Extension\Security\Secrets;
use OrillaCart\Extension\Shipping\ShippingMethod;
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
use OrillaCart\Extension\Web\Requests;

/**
 * Where add-ons register what they bring. The shop passes it once per request, when it first needs something
 * add-ons register, to the orillacart_extensions action:
 *
 *     add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
 *         $registry->paymentGateway(new MyGateway($registry->log()));
 *         $registry->keepsNoPersonalData();
 *     });
 *
 * Only the OrillaCart\Extension namespace is for add-ons; the plugin's other classes change without notice.
 * Ids are unique across the shop: a second registration with a taken id is logged and left out.
 */
interface Registry
{
    /** The API version, Version::CURRENT of the running plugin. */
    public function version(): int;

    public function paymentGateway(PaymentGateway $gateway): void;

    public function shippingMethod(ShippingMethod $method): void;

    /** Since version 2. */
    public function priceAdjuster(PriceAdjuster $adjuster): void;

    /** Changes an order's prices as checkout prices it, after the coupons. Since version 9. */
    public function orderAdjuster(OrderAdjuster $adjuster): void;

    /** Since version 2. */
    public function cartRule(CartRule $rule): void;

    /** Lines the add-on keeps in the cart: catalog products for what it holds. Since version 18. */
    public function cartLineType(CartLineType $type): void;

    /** Since version 2. */
    public function checkoutField(CheckoutField $field): void;

    /** Checks the addresses customers enter at checkout, suggesting corrections. Since version 5. */
    public function addressCheck(AddressCheck $check): void;

    /** A fee checkout adds to orders. Since version 5. */
    public function orderFee(OrderFee $fee): void;

    /** Since version 2. */
    public function orderAction(OrderAction $action): void;

    /** A column of the orders export. Since version 4. */
    public function orderColumn(OrderColumn $column): void;

    /** A column of the products file, exported and, for an ImportsProductColumn, imported. Since version 4. */
    public function productColumn(ProductColumn $column): void;

    /** A mailing list the shop's newsletter sign-ups may go to. Since version 6. */
    public function mailingList(MailingList $list): void;

    /** A filter of the Orders screen. Since version 8. */
    public function orderFilter(OrderFilter $filter): void;

    /** Finds orders for the Orders screen's search box by the add-on's own text. Since version 8. */
    public function orderSearch(FindsOrders $search): void;

    /** A filter of the products list. Since version 8. */
    public function productFilter(ProductFilter $filter): void;

    /** Finds products for the products list's search box by the add-on's own text. Since version 8. */
    public function productSearch(FindsProducts $search): void;

    /** A tax service the shop manager may choose to work out and record the taxes. Since version 9. */
    public function taxProvider(TaxProvider $provider): void;

    /** Sends each e-invoice on once it is issued, as through a Peppol access point. Since version 10. */
    public function eInvoiceSender(EInvoiceSender $sender): void;

    /** Reads the shop's orders, and marks them for order filters (since version 8). Since version 2. */
    public function orders(): Orders;

    /** Marks the shop's products for product filters (since version 8), reads them (since version 22) and finds them (since 26). */
    public function products(): Products;

    /** Reads the shop's customers. Since version 22. */
    public function customers(): Customers;

    /** Who is on the shop's newsletter. Since version 60. */
    public function newsletter(): Newsletter;

    /** Makes coupons, such as one customer's code for one use, and takes them back. Since version 63. */
    public function coupons(): Coupons;

    /** Sends email in the shop's layout, from its address. Since version 22. */
    public function emails(): Emails;

    /** Places orders as the shop does by hand. Since version 22. */
    public function orderCreation(): CreatesOrders;

    /** Makes and changes the shop's products as its import does: drafts until published (API 26). */
    public function productWriting(): WritesProducts;

    /** The shop's attribute sets, read, made and changed (API 26). */
    public function attributeSets(): AttributeSets;

    /** The shop's product categories, read and made by path (API 26). */
    public function categories(): Categories;

    /** What other add-ons and script extensions keep on the shop's records and let others read. Since version 71. */
    public function sharedFields(): SharedFields;

    /** The shop's brands. Since version 70. */
    public function brands(): Brands;

    /** Who makes the shop's products. Since version 73. */
    public function makers(): Makers;

    /** The shop's products as shoppers find them: its listing, filters and counts (API 29). */
    public function catalog(): Catalog;

    /** The cart of the shopper whose page calls a route of the add-on's, read and changed. Since version 45. */
    public function shopperCart(): ShopperCart;

    /** Which post is the product where Polylang or WPML translates products. Since version 17. */
    public function productLanguages(): ProductLanguages;

    /** Changes the prices of orders the shop keeps on hold. Since version 9. */
    public function orderPrices(): OrderPrices;

    /** A tool for the shop's AI assistant (MCP). Since version 15. */
    public function assistantTool(AssistantTool $tool): void;

    /** A block for product pages, product cards and landing pages. Since version 16. */
    public function productBlock(ProductBlock $block): void;

    /** Figures and "Needs you" lines on the Home screen (version 20). */
    public function homeContributor(HomeContributor $contributor): void;

    /** Something the add-on says in the shop's emails, where the owner puts it. Since version 46. */
    public function emailPart(EmailPart $part): void;

    /** An email of the add-on's own, which the owner lays out beside the shop's; sent with emails()->sendOwn(). Since version 64. */
    public function ownEmail(OwnEmail $email): void;

    /**
     * Emails that the owner makes in the add-on, a row of a table each: asked for only when the shop needs them, and anew
     * each time. When one is deleted, emails()->forgetOwn() forgets its layout. Since version 69.
     *
     * @param \Closure(): iterable<OwnEmail> $emails
     */
    public function ownEmailsFrom(\Closure $emails): void;

    /** A block for anywhere on the site, with settings the owner fills. Since version 24. */
    public function siteBlock(SiteBlock $block): void;

    /** A layout of blocks the editor offers to insert. Since version 28. */
    public function blockPattern(BlockPattern $pattern): void;

    /** Folders of storefront templates rendered in the sandbox, ahead of the theme's. Since version 24. */
    public function untrustedTemplates(UntrustedTemplateFolders $folders): void;

    /** A filter for every storefront template, the sandboxed ones included. Since version 24. */
    public function templateFilter(TemplateFilter $filter): void;

    /** Renders the storefront's templates as the shop does. Since version 24. */
    public function templates(): Templates;

    /**
     * A class of the add-on's own, whose attributes say what its methods do: hear of the shop's events
     * (Event\OnEvent) or other add-ons' (Event\OnAddOnEvent), have a say before a change (Event\Asked), do work in the
     * background when pushed (Background\Job) or on a schedule (Background\Every),
     * and answer routes of the site's REST API (Rest\Route). The
     * shop calls $make for its object the first time one is needed, at most once a request: the
     * add-on makes it as it likes, with `new` or from a container of its own. Since version 39.
     *
     *     $registry->add(Appointments::class, static fn(): Appointments => new Appointments());
     *
     * @param class-string $class
     * @param \Closure(): object $make
     */
    public function add(string $class, \Closure $make): void;

    /**
     * A route known only at run time, answered by a closure as a method with #[Route] answers its own; with a $tool the
     * assistant may call it. Since version 42.
     *
     *     $registry->route(new Route('GET', '/bookings/calendars/' . $name, Access::Anyone), fn(Request $request): array => …);
     *
     * @param \Closure(Request): mixed $answer
     */
    public function route(Route $route, \Closure $answer, ?Tool $tool = null): void;

    /** A text the shop's AI assistant can read, such as a guide to the add-on's tools. Since version 42. */
    public function assistantText(AssistantText $text): void;

    /** A right of the add-on's own for the shop's staff roles; before the class or screen that names it. Since version 41. */
    public function staffRight(StaffRight $right): void;

    /** A screen of the add-on's own in the Shop menu, for the staff it names. Since version 42. */
    public function adminScreen(AdminScreen $screen): void;

    /**
     * An event of the add-on's own, for others to listen to; an add-on that declares another's name is left out, as is
     * one that declares it wrongly. Since version 42.
     */
    public function event(EventDeclaration $event): void;

    /** Announces the add-ons' own events. Since version 42. */
    public function events(): Events;

    /** The shop's queue, for the add-ons' own jobs. Since version 40. */
    public function jobs(): Jobs;

    /**
     * The add-on's own tables: the shop runs the steps this site has not run yet, and gives what reads and writes
     * them. While a step has not run, or fails, this throws and the add-on is left out of the request, all it
     * registers with it: so call it first in the callback, and do not catch what it throws. Since version 42.
     */
    public function tables(Tables $tables): Database;

    /**
     * What the add-on keeps in the shop's own store: fields of its own on products, orders and customers, and objects of
     * its own. It needs no table and no SQL, and a person's export and erasure cover it by themselves. A name another
     * add-on has, or a class that does not fit its fields, throws and leaves the add-on out. Since version 42.
     */
    public function store(StoreDeclaration $declaration): Store;

    /** Saves the add-on's own changes and the shop's together, or neither. Since version 42. */
    public function transactions(): Transactions;

    /**
     * Things of the add-on's own whose words the owner translates in the shop, WPML and Polylang included. The owner
     * does it under Settings, Advanced; an add-on with fields for it on a screen of its own says so. Since version 42.
     */
    public function words(HoldsWords $holder, bool $ownScreen = false): Words;

    /**
     * What the add-on keeps of people, for the shop's export and erasure of personal data. Every add-on says this or
     * keepsNoPersonalData(): one that says neither is left out, all it adds with it. While a plugin that said it is
     * switched off, nobody is erased and no account is deleted, as nobody could forget its part. Since version 42.
     */
    public function personalData(HoldsPersonalData $holder): void;

    /**
     * The add-on keeps nothing of people that the shop does not find by itself: what its store declares as a
     * customer's or an order's (store()) is the shop's to erase. An email, a name or a phone number in a table, an
     * option, a file, a text of a record, a waiting job or at a service elsewhere is something: then
     * personalData(). Since version 54.
     */
    public function keepsNoPersonalData(): void;

    /** The shop's currency, decimals and language, and amounts written as it writes prices. Since version 42. */
    public function shop(): Shop;

    /** Which page of the site the request shows: a product's, a category's, a private one. Since version 42. */
    public function page(): Page;

    /** A limit of the add-on's own on how often something may be done; one of another's name leaves the add-on out. Since version 42. */
    public function rateLimit(RateLimit $limit): void;

    /** Counts what the add-ons' limits are about, by visitor or by anything else. Since version 42. */
    public function limits(): Limits;

    /** Calls to other servers whose address somebody typed: to public ones only. Since version 42. */
    public function web(): Requests;

    /** Seals the keys and passwords an add-on keeps, as the shop seals its own. Since version 42. */
    public function secrets(): Secrets;

    /** The sealed values an add-on keeps itself, so they follow a new key of the site's. Since version 42. */
    public function holdsSecrets(HoldsSecrets $holder): void;

    /** The shop's rules for settings, for those an add-on keeps and shows itself. Since version 42. */
    public function settingRules(): SettingRules;

    /** The settings the shop keeps for gateways and couriers, to be forgotten. Since version 43. */
    public function savedSettings(): SavedSettings;

    /**
     * The shop's cleaning of HTML and SVG for the owner of the id, whose ids and data attributes (`x-<id>-…`,
     * `data-x-<id>-…`) stay in it, and no one else's. Since version 42.
     *
     * @param string $id lowercase letters, digits and underscores, up to 40
     *
     * @throws \LogicException for a text that is no id
     */
    public function markup(string $id): Markup;

    /**
     * Whether a part of this id is registered already, by whichever add-on: the first of an id is kept, and any later one
     * left out. For an add-on that registers parts others wrote, and asks before it takes them in. Since version 50.
     *
     * @param string $part the method that registers it: "cartRule", "checkoutField"; the two kinds of block share their ids
     *
     * @throws \LogicException for a method that registers nothing by an id
     */
    public function isTaken(string $part, string $id): bool;

    /** Writes to the shop's log, where the shop manager looks when something went wrong. */
    public function log(): Log;
}
