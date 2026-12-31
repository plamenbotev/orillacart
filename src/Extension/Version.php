<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/**
 * The version of the extension API. It changes only by adding: a new capability, method on a value object or
 * optional argument. An add-on can check it before registering what needs a newer API:
 *
 *     if ($registry->version() >= 2) { ... }
 */
final class Version
{
    /**
     * 1: payment gateways, shipping methods. 2: price adjusters, cart rules, checkout fields, order actions,
     * orders. 3: gateways naming the payment of a notification (NamesNotifiedPayments), checking payments and
     * refunds at the provider (ChecksPayments, ChecksRefunds). 4: columns of the orders export and the products
     * file (OrderColumn, ProductColumn, ImportsProductColumn). 5: fees on orders (OrderFee), the handling of a
     * PaymentBreakdown, an order's fees in its OrderSummary, checking addresses (AddressCheck), each parcel's number
     * of a BookedShipment. 6: mailing lists for the newsletter's sign-ups (MailingList). 7: the answers to the shop's product forms on
     * each OrderLine. 8: filters and searches of the Orders screen and the products list (OrderFilter, FindsOrders,
     * ProductFilter, FindsProducts), and Orders::mark(). 9: tax services (TaxProvider), changes to
     * order prices at checkout (OrderAdjuster) and on orders on hold (OrderPrices). 10: sending e-invoices on
     * (EInvoiceSender). 11: gateways naming the account or mode a payment is made in (NamesAccounts). 12: mailing
     * lists that delete a contact (ForgetsSubscribers), and the orillacart_newsletter_unsubscribed action. 13: a
     * shipment the courier has booked but not collected yet (Tracking::BOOKED). 14: gateways and shipping methods
     * whose settings the shop manager can test (TestsSettings). 15: tools for the shop's AI assistant
     * (Assistant\AssistantTool). 16: blocks for product pages, cards and landing pages (Storefront\ProductBlock). 17: products translated by Polylang or
     * WPML (Catalog\ProductLanguages). 18: lines an add-on keeps in the cart, sold as order lines of their type
     * (Cart\CartLineType), and each OrderLine's type. 19: the customer's email in a PaymentSession. 20: figures and "Needs you" lines on the Home screen
     * (Home\HomeContributor). 21: the checkout answers in an AdjustmentQuery, and each OrderLine's adjustments. 22: reading products
     * (Products::find) and customers (Customers), sending email (Notifications\Emails), placing orders
     * (Order\CreatesOrders). 23: gateways whose notifications the shop confirms with them before taking the money
     * (Payment\ConfirmsNotifications), when an unpaid order's payment must be made by (payBy on StartPayment and
     * PaymentSession), the settings a secret goes with (Setting::$goesWith), and the risk of a tool that changes
     * something else in the shop (AssistantTool::CHANGES). 24: blocks for the whole site (Storefront\SiteBlock),
     * folders of storefront templates rendered in the sandbox (Storefront\UntrustedTemplateFolders), filters for
     * every storefront template (Storefront\TemplateFilter), and rendering the storefront's templates
     * (Storefront\Templates). 25: the shop's own templates' names and sources (Templates::names, Templates::original).
     * 26: making and changing products, variations, attribute sets and categories (Registry::productWriting,
     * attributeSets, categories), finding products (Products::search), and ProductSummary's published and attributes.
     * 27: making and finding customers (Customers::create, Customers::search, Customer\NewCustomer), and what an order
     * would cost and how it could ship before it is placed (CreatesOrders::quote, Order\OrderQuote, Order\ShippingChoice).
     * 28: site blocks that hold other blocks, know where they are and have an editing screen of their own
     * (Storefront\PlacedSiteBlock, BlockPlace), blocks' image, link, color, product, category, rich_text and list
     * settings (Setting::BLOCK_TYPES, Setting::$fields), and block patterns (Storefront\BlockPattern).
     * 29: the shop's products as shoppers find them, with its filters and their counts (Registry::catalog,
     * Catalog\CatalogQuery, CatalogPage, CatalogProduct, CatalogFacet).
     * 30: finding the shop's orders (Orders::search, Order\OrderQuery).
     * 31: the pages after the first of the products and customers found (the $page of Products::search and
     * Customers::search).
     * 32: whether a page of products or customers found has one after it (Products::found, Customers::found,
     * Catalog\ProductsFound, Customer\CustomersFound).
     * 33: the name of the extension whose block editing screen it is (Storefront\BlockEditor::$name).
     * 34: closing a payment the customer has not finished before the order is paid again (Payment\ClosesPayments).
     * 35: where an order came from, such as the AI agent's platform that prepared it (Order\OrderSummary::$source).
     * 36: finding a refund at the provider by the shop's id for it, before it is sent again (Payment\FindsRefunds).
     * 37: a courier's sure refusal of a booking, after which the shop lets the items go (Shipping\ShipmentRefused).
     * 38: reading the categories and attribute sets a part at a time (Catalog\Categories::slice,
     * Catalog\AttributeSets::slice).
     * 39: a class whose attributes say what it does (Registry::add), and hearing of the shop's events by one
     * (Event\OnEvent, Event\ShopEvent).
     * 40: work in the background: an event's handler (Event\OnEvent::$background), the add-on's own jobs
     * (Background\Job, Registry::jobs) and schedules (Background\Every).
     * 41: routes of the add-on's own (Rest\Route) and rights of its own for staff roles (Registry::staffRight).
     * 42: being asked before a change, such as deleting an order (Event\Asked, Event\Question).
     * 42: hearing of shipments, orders ready to collect, returns, invoices and customer accounts (Event\ShopEvent), and
     * whether a customer was made to try the shop out (Customer\CustomerSummary::$test).
     * 42: screens of the add-on's own in the Shop menu (Registry::adminScreen, Admin\AdminScreen).
     * 42: tables of the add-on's own (Registry::tables, Data\Tables, Data\Database), saved together with the shop's
     * changes (Registry::transactions). What the add-on keeps of people in the shop's export and erasure
     * (Registry::personalData, Privacy\HoldsPersonalData).
     * 42: events of the add-on's own (Registry::event, Registry::events, Event\EventDeclaration), heard by other
     * add-ons (Event\OnAddOnEvent) and script extensions.
     * 42: facts of the shop, such as its currency and an amount written as it writes prices (Registry::shop, Shop), and
     * which page is shown (Registry::page, Storefront\Page).
     * 42: jobs that give up, show some of their arguments or are not kept (Background\GiveUp, Background\Job), limits
     * (Registry::rateLimit, Registry::limits), calls to public addresses only (Registry::web), sealed values
     * (Registry::secrets, Registry::holdsSecrets) and the rules for settings (Registry::settingRules, Settings::missing).
     * 42: the shop's cleaning of HTML and SVG, with word of what it took out (Registry::markup, Markup\Markup).
     * 42: routes finished: known at run time (Registry::route), with patterns, open to API keys only when they say so
     * (Rest\Route), and with files, statuses, headers and redirects (Rest\Request::$files, Rest\Answer); routes the
     * assistant may call (Assistant\Tool), what a call would do in words (Assistant\DescribesCalls), and texts for it
     * to read (Registry::assistantText).
     * 42: words of the add-on's own that the owner translates (Registry::words, Translation\HoldsWords,
     * Translation\Words).
     * 42: an event of the add-on's own as a webhook the owner picks (Event\EventDeclaration::$webhook, $order).
     * 42: the shop's parts by their types, for an add-on with a container of its own (Parts).
     * 42: what the add-on keeps in the shop's store: fields of its own on products, orders and customers, and objects of
     * its own, of its own classes (Registry::store, Data\StoreDeclaration, Data\Store, Data\Objects).
     * 42: routes: a refusal with a code and details (Rest\Refused), a path of the add-on's name alone or with dots, one
     * that counts its callers itself (Rest\Route::$countsItself), a redirect to hosts the add-on names (Rest\Answer); a
     * tool that takes a file (Assistant\Tool::$file) or runs code (Assistant\AssistantTool::CODE).
     * 42: taking back jobs by what they were given (Background\Jobs::forget), the events the add-ons declare
     * (Event\Events::declared) and hearing of them all (Event\OnAddOnEvent::ANY).
     * 42: parts of an add-on that keep something each apart (Data\StorePart, Data\StoreParts, Store::part), days and money
     * (Data\Kind::Day, Kind::Money), objects held while they are changed (Objects::locked), and what an add-on says of a
     * field on the shop's records: help, a default, a check of its own (Data\RecordField).
     * 42: a screen among the tabs of Settings, or one that draws its own heading (Admin\AdminScreen), WordPress's name of
     * a right (Rest\Access::capability), whether a request may only read (Shop::isReadOnly), and an email checked and
     * not sent (Notifications\Emails::check).
     * 43: a say when an order is placed, to take what an adjuster promised with it (Event\Question::PlaceOrder), adding
     * to a number field of a record at once for everyone (Data\Store::increment), and gateways and couriers an add-on
     * brings for others: whose their settings are (SettingsHolder), and forgetting those (Registry::savedSettings).
     * 44: a block that takes its place by itself beside one of the shop's, on the cart, the checkout or a product's page
     * (Storefront\StandsBeside).
     * 45: the shopper's cart, read and changed in a route their page calls (Registry::shopperCart, Cart\ShopperCart),
     * and whether the page shown is the checkout (Storefront\Page::isCheckout).
     * 46: parts of the add-on's own in the shop's emails, which the owner places (Registry::emailPart,
     * Notifications\EmailPart, Notifications\ShownEmail).
     * 47: HTML cleaned to lead to and load from the sites somebody agreed to alone (Markup\Markup::within); a tool's
     *     describe refuses a call before the owner is asked (Assistant\Tool, DescribesCalls).
     * 48: what a part of an email says, drawn for a preview (Notifications\Emails::drawn).
     * 49: somebody's words and data as HTML a page may hold, with nothing WordPress reads as a shortcode (Markup\PageText).
     * 50: whether an id is registered already (Registry::isTaken); a mailing list may say whose it is (SettingsHolder).
     * 51: an object looked for and made when there is none, one at a time (Data\Objects::inTurn).
     * 52: somebody's words on one line of a question to the owner, and the file sent with the call (Assistant\Told).
     * 53: whether a request came with a key or from a person logged in (Shop::isByKey);
     *     the network a request comes from, for a limit (Limits::network);
     *     whether a call out may carry a header (Web\SentHeader);
     *     an email address that is nobody's, for a customer made in a test (Privacy\ReservedAddress).
     * 54: every add-on says what it keeps of people (Registry::personalData) or that it keeps nothing
     *     (Registry::keepsNoPersonalData), and one that says neither is left out; a holder that cannot erase now says who
     *     is switched off (Privacy\SwitchedOff), and the person is kept until it is on;
     *     taking back jobs, failed ones too, by several of the values they were given (Background\Jobs::forgetWith).
     *     Gone: Privacy\HeldEmail (42). Nobody is looked for in free text any more: each forgets what it knows it kept.
     * 55: a holder that asks a service elsewhere to forget is asked before the shop erases anything of its own
     *     (Privacy\ErasesFirst), and says which part of it did not (Privacy\NotErased).
     * 56: a holder says which part of it could not give out what it keeps, and no export is made (Privacy\NotExported).
     * 57: the tax inside a payment's amount in the customer's words, for the provider's page (Payment\PaymentSession::$includedTax).
     * 58: a customer sent to a provider by a form posted from their browser (Payment\PaymentStart::post), and a provider
     *     that takes a notification for received only with an answer of its own (Payment\AnswersNotifications).
     * 59: the language an order was placed in and what it was worth in the shop's currency (Order\OrderSummary), and the
     *     categories and brands a product is in (Catalog\ProductSummary).
     * 60: who is on the shop's newsletter (Registry::newsletter, Marketing\Newsletter), and when that changes
     *     (Event\ShopEvent::NewsletterChanged).
     * 61: an email in its reader's language (Notifications\Emails::send), and work done in a language, for the words of
     *     one (Shop::inLanguage).
     * 62: the shop's customer groups, and who is in them (Customer\Customers::groups, joinGroup, leaveGroup).
     * 63: coupons an add-on makes and takes back (Registry::coupons, Marketing\Coupons).
     * 64: emails of an add-on's own that the owner lays out beside the shop's (Registry::ownEmail, Notifications\OwnEmail,
     *     Notifications\Emails::sendOwn).
     * 65: a coupon for customer groups only (Marketing\NewCoupon::$groupIds).
     * 66: whether an order's customer was erased (Order\OrderSummary::$erased).
     * 67: where the shop's own emails go (Notifications\Emails::shopAddress).
     * 68: a customer group kept by an add-on (Customer\Customers::fillGroup), and which groups price a product
     *     (Customer\Customers::groupsPricing); the shopper's cart in the slots of the cart and the checkout
     *     (Cart\ShopperCart::show).
     * 69: emails of an add-on's own that the owner makes in it (Registry::ownEmailsFrom), whether and where one is laid out, and
     *     forgetting that (Notifications\Emails::laidOut, layoutUrl, forgetOwn).
     * 70: the shop's brands (Registry::brands, Catalog\Brands).
     * 71: fields an add-on shares (Data\RecordField's shared), for others to read (Registry::sharedFields, Data\SharedFields)
     *     and hear of when they change (Event\ShopEvent::RecordFieldsChanged); the customer an add-on's event is about
     *     (Event\EventDeclaration's customer).
     * 72: routes another server calls (Rest\Access::Server).
     * 73: who makes the products and answers for them in the EU, and a product's warnings (Registry::makers, Catalog\Makers,
     *     Catalog\ProductSummary::$safety, Catalog\ProductDraft::$makerId and the three after it).
     * 74: what customs is told of a parcel (Shipping\ShipmentRequest::$customs, Shipping\CustomsDeclaration,
     *     Shipping\CustomsGoods), and a product's and a variation's barcode, part number and customs details
     *     (Catalog\ProductSummary, Catalog\ProductVariationSummary, Catalog\CustomsSummary, Catalog\ProductDraft,
     *     Catalog\VariationDraft).
     * 75: email only for current newsletter subscribers (Notifications\Emails::forSubscribers).
     */
    public const int CURRENT = 75;
}
