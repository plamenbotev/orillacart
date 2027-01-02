<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Domain\Language;
use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\View\ViewParser;

/**
 * The language as a reference for whoever writes a script, a person or an agent: how it reads, the declarations
 * the shop takes, every host function with what it takes and needs, the filters and the tests. One source for
 * the REST route, the MCP resource and the generated docs.
 */
final readonly class ScriptReference
{
    public const array DECLARATIONS = [
        'extension "id" { name, version, language, description, needs: { orders: read, customers: [read, create], products: [read, write], email: send, http: ["host"], assets: serve } }' => 'what the extension is and what it asks for; language is the version of the script language it was written for (1): a shop that reads an older one refuses it',
        'settings { key: text|secret|boolean|number|choice { label, required, help, of } }' => 'the settings a manager fills in; read with settings.get(key)',
        'payment_gateway "id" { name, description; headers: ["x-acme-signature"]; answers: "OK"; settings {…}; fn start(session, settings); fn not_ready(settings, currency, decimals); fn reference(back); fn returned(reference, back, settings); fn notified(notification, settings); fn check(reference, transaction_id, settings); fn refund(request, settings) }' => 'a payment provider; description is a note for whoever reads the script, shown nowhere',
        'shipping_method "id" { name, description; settings {…}; fn quote(shipment, settings); fn is_ready(settings); fn pickup_points(query, settings); fn create_shipment(request, settings); fn label(number, settings); fn cancel_shipment(number, settings); fn track(number, settings) }' => 'a shipping provider; description is a note for whoever reads the script, shown nowhere',
        'cart_rule "id" { fn check(cart) }' => 'refusals of a cart, with cart.refuse() and cart.refuse_line()',
        'order_fee "id" { fn fee(query) }' => 'a fee on the order, with fee.of()',
        'price_adjuster "id" { fn adjust(query) }' => 'a product\'s price for a shopper',
        'order_adjuster "id" { fn adjust(query), fn take(order) }' => 'amounts added to or taken off an order, with price.adjustment()',
        'checkout_field "id" { label, kind, section, required, choices, help, longest; fn check(answer, context) }' => 'a field at checkout',
        'order_action "id" { label; fn available(order); fn run(order) }' => 'a button on an order',
        'order_column "id" { label; fn value(order) }, product_column "id" { label; fn value(item) }' => 'columns of the exports',
        'order_filter "id" { label; fn find(text) }, product_filter "id" { label; fn find(text) }' => 'filters of the lists, marked with shop.orders.mark() / shop.products.mark(), and searches',
        'home "id" { fn tiles(); fn needs_you() }' => 'tiles and lines on the Home screen, with home.tile() and home.line()',
        'assistant_tool "name" { title, description, input, read_only, risk, right; fn run(arguments, call) }' => 'a tool of the assistant, offered to whoever holds its right (as a route\'s): a full manager when it names none',
        'product_block "id" { title, description, beside: { "product-price": "after" }, template, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html"; fn render(product, settings) }' => 'a block for product pages: render answers its HTML, which is cleaned, or with a template the template\'s data; with assets it shows in a sandboxed frame of its own (as a slot\'s)',
        'site_block "id" { title, description, settings: { key: text|number|boolean|choice|image|link|color|product|category|rich_text|list { label, help, of, fields } }, inner: true, editor: "file.js", beside: { "cart-totals": "after" }, template, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html"; fn render(settings, context) }' => 'a block for anywhere on the site (the editor and the Site Editor), its settings filled by the owner in the block\'s sidebar, its HTML cleaned (design 73): image { id, url, alt, width, height }, link an address, color "#rrggbb", product and category ids, rich_text cleaned as a post, list a list of maps of its fields; context { post_id, preview, content }: with inner: true, context.content marks where the blocks the owner places inside go; editor a script of its own editing the settings in a sandboxed frame of the sidebar, as an admin page\'s (orillacart.block.get() / set({ … })); with a template, render answers its data, and with assets (not with inner) the block shows in a sandboxed frame of its own (as a slot\'s)',
        'pattern "id" { title, description, categories, file: "patterns/x.html" }' => 'a layout of blocks the editor offers to insert (design 73), the package\'s file its block markup, cleaned of anything that runs; one whose blocks\' attributes hold HTML is left out',
        'email_part "id" { title, description, about: "order"|"customer"|"product" or a list; fn pieces(email) }' => 'something the extension says in the shop\'s emails about these, which the owner places in each (design 91): pieces answers a list of maps, each a piece the shop writes in the owner\'s look, up to 30: { type: "text"|"heading", text, align, color, background, size, level }, { type: "list", items, numbered }, { type: "button", text, url, link, align }, { type: "picture", image (its id) or src (its address), alt, width, align, url }, { type: "columns", columns: [[…], […]], widths }, { type: "line" }, { type: "space", height }; [] for nothing. A text takes <strong>, <em>, <u>, <s>, <br> and links: escape what a person typed. email is { kind, order, customer, product, for_shop, preview }, the number or id of what it is about, null for the others; about "customer" needs customers: read. Links and pictures are the site\'s own, or of the hosts under needs: { embed }. It only reads, and one that fails is left out of the email',
        'email "id" { title, values: { first_name: "First name" }, places: { gift: "The gift" }, samples: { first_name: "Ada" }, subject, pieces: […] }' => 'an email of the extension\'s own, sent with shop.email.send_own and laid out by the owner beside the shop\'s (Shop → Settings → Emails): the subject and the pieces it starts with name its values, as {first_name}, and its buttons lead to its places (to: "gift") or to an address; pieces are written down, each as an email_part\'s, and all its words are translated; {site_name} and to: "shop" are always there',
        'event "name" { says: "A customer has 100 points", values: { customer: customer, points: number } }' => 'something the extension tells the shop\'s add-ons and the other extensions happened, with events.announce(name, values): says is what an owner picks it by; values are what it gives, each its name and its kind (customer, order or product: its id or number; number, text or boolean). Anyone may hear it: ids, never a name or an email. Another extension hears it with `on addon_x_<extension>_<name>`',
        'mailing_list "id" { name; fn subscribe(subscriber); fn unsubscribe(email); fn forget(email) }' => 'a list the newsletter signs up to',
        'route METHOD "/path/{param}" { who: public|server|account|manager, right, tool: true|false|"name", title, description, input, risk, limit: n|none, cache: seconds, headers: ["x-acme-signature"] } fn(request)' => 'a REST route under /orillacart/v1/addons/x/<extension>/, answering a map or respond.json(), respond.redirect(), respond.error(), respond.html(); who: manager (the default) is for a full shop manager, or with right: for the staff who hold that right, one of orders, view_orders, refunds, customers, view_customers, catalog, view_catalog, marketing, view_marketing, view_reports, settings, view_settings, extensions, view_extensions (changing includes looking; a wrong word leaves the route a full manager\'s); a browser sends the REST nonce on anything but GET, an app its key or token; a public route that changes something counts each caller (1200 in 10 minutes for all the extension\'s, or its own limit: n, or limit: none), reads and signed-in callers are not counted; a public GET with cache: seconds (up to 3600) answers a visitor from what an earlier one got, kept by path, query, language and currency, anew when a product changes',
        'page "/path" { template, title, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html" } fn(request)' => 'a storefront page of the extension\'s own, with a URL of the site\'s, rendered by the shop\'s Extension page block: place the block on a WordPress page (the editor, or the assistant\'s create_landing_page then publish_page with the content <!-- wp:orillacart/extension-page {"extension":"<id>","path":"/path"} /-->); the handler\'s map is the template\'s data; with assets it shows in a sandboxed frame of its own (as a slot\'s), titled as declared',
        'admin_page "/path" { title, template, right, assets: ["screen.js", "screen.css"] } fn(request)' => 'a screen of the extension\'s own in the Shop menu of wp-admin (design 60), for the full shop manager, or for whoever holds the staff right it names (right: view_orders, as a route\'s): the entry is titled as declared and placed after the shop\'s groups, before System; the handler\'s map is the template\'s data; the screen shows in a sandboxed frame of its own (design 83): the stylesheets it names under assets (with assets: serve) load there, and its scripts run in a worker with a document that begins as the template and is drawn as it changes (React and Preact too; forms, canvas and dialog allowed, no script, meta or on… attributes, an iframe only of a site named in needs: { embed: ["its.host"] }); they have no cookies, no nonce and no network, and reach out through orillacart: api(method, "/addons/x/<extension>/…", body) for the extension\'s own routes only, notice(text, tone), navigate(url) to a screen of the Shop menu (admin.php?page=orillacart-…) or to the shop\'s products in the admin (their list, a new one, the editor of one) and to no other address of the admin, media({ type, multiple }), measure(element), canvas(element) for an OffscreenCanvas; a form\'s submit event sends nothing by itself: read new FormData(form) and call api()',
        'slot "product_after_details" { template, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html" } fn(context)' => 'a template printed in a storefront slot, as HTML of the page; with assets (and assets: serve) it shows in a sandboxed frame of its own instead (design 83), its scripts in a worker as an admin page\'s, with forms, canvas and any CSS, wearing the theme (its styles, fonts, and --oc-theme-text, -background, -link, -button… as variables) unless theme: false; height: the pixels it takes until it shows; meanwhile: a template of plain HTML, cleaned as the page is, that stands there until its scripts ran, which search engines read too; an ordinary <iframe>, <img> or <video> of another site shows there (a map, a video) when needs: { embed: ["its.host"] } names the host; there orillacart has api() for the extension\'s own routes as the shopper, cart.add({ product_id, quantity, option_ids, bundle_choices }) → { ok, items } or { ok: false, message, violations }, cart.open() (the theme\'s cart drawer, false when it has none), navigate(page of the site), notice(text, tone), page { product, category }, measure() and canvas(); cart.add, cart.open and navigate only within five seconds of a click or a key in the frame; an event "orillacart:cart-changed" on its window when the cart changed; on the checkout (needs: { checkout: show }) it shows under the extension\'s name, shows no other site, fills the cart only with needs: { cart: change }, and never stands before the order button or next to the payment; no frame shows in the account, on a receipt or in an email',
        'object "type" { fields: { name: kind { options } }, index: [field, …] }' => 'a kind of record of the extension\'s: objects.<type>.create/find/update/delete/query/page/count/upsert/increment/update_where/delete_where; a query filters on indexed fields, reference fields, id, created_at and updated_at with = != < <= > >= in, not in, and null',
        'fields on product|order|customer { name: kind { label, help, required, default, of, readonly, filter, column, shared } }' => 'fields the extension adds to the shop\'s records: fields.get/set/of; edited in the "Extensions" section of the record\'s screen and shown in its REST view under extensions.<id>, in templates under ext.<id>.product|order|customer; a column of the export unless column: false; a product field with filter: true a facet of the search index, named by its label; with shared: true other add-ons may read it, such as to group customers by it (not a list, a map or a record), and record_fields_changed tells of each change',
        'on order_placed fn(event)' => 'a handler run in the background after one of the shop\'s events',
        'personal_data fn(person)' => 'what the extension keeps of a person besides the records and fields that name the customer or an order of theirs, for the export of their data under a privacy request; `on person_erased` is its counterpart for erasing',
        'job "name" fn(payload)' => 'a handler run in the background by jobs.push(name, payload, { at, key }), which answers an id jobs.cancel(id) takes back',
        'every "hourly|twicedaily|daily|weekly" fn()' => 'a handler run on a schedule',
        'fn name(args) { … }' => 'a function of the extension\'s own, callable from its other functions and the console',
        'test "name" { example: "two-parcels", http: { "POST https://…": { status, json } }, now: "2026-11-07 10:00", settings: { key: value }, shop: { "shop.customers.find": { … }, \'shop.products.find(7)\': null } } fn() { … assert … }' => 'a test of the extension\'s own: run in the situation of its file examples/two-parcels.json when it names one, with what it writes itself over it; http answered from the map, time standing at now, the settings given, the reads named in shop answered from it (shop.*, objects.<type>.find|query|count, fields.get|of: any call, or a call of the JSON arguments; amounts as money("9.00"); writes stay the test\'s own), jobs recorded, records rolled back',
    ];

    /**
     * What each of the shop's events hands `on <event> fn(event)`: `event.arguments` in this order, and the first
     * under its own name (`event.order`, `event.product`, `event.cart`, `event.customer`, `event.subscriber`).
     */
    public const array EVENTS = [
        'order_placed' => 'arguments: [order number]; event.order is the number. A customer placed an order.',
        'order_paid' => 'arguments: [order number]; event.order. The money came, however it came.',
        'order_changed' => 'arguments: [order number]; event.order. The shop changed its items, its customer\'s details or whose order it is.',
        'order_status_changed' => 'arguments: [order number, new status, previous status]; event.order.',
        'order_refunded' => 'arguments: [order number, amount (decimal text), whether the order is now refunded in full (boolean)]; event.order.',
        'order_note_added' => 'arguments: [order number, the note, whether it is for the customer (boolean)]; event.order.',
        'order_needs_attention' => 'arguments: [order number, the reason]; event.order.',
        'agent_checkout_completed' => 'arguments: [order number, the platform (the host of the agent\'s profile, as in the order\'s source)]; event.order. A buyer placed the order an AI agent\'s checkout session prepared.',
        'order_deleted' => 'arguments: [order number]; event.order. A cancelled or failed order, never paid, was deleted.',
        'order_ready_for_pickup' => 'arguments: [order number]; event.order. The customer can come and collect it; again each time the shop says so.',
        'shipment_booked' => 'arguments: [order number, shipment id, who carries it, its number]; event.order. A courier booked it, or the shop sent it itself.',
        'shipment_delivered' => 'arguments: [order number, shipment id]; event.order. It arrived; the order may have others on their way.',
        'return_status_changed' => 'arguments: [order number, return id, status ("requested", "approved", "refused", "received" or "refunded"), items: list of {line (its place in the order\'s lines, from 0), quantity}]; event.order. A withdrawal is one too.',
        'invoice_issued' => 'arguments: [order number, invoice number]; event.order. Never for a test order.',
        'credit_note_issued' => 'arguments: [order number, credit note number]; event.order. Never for a test order.',
        'customer_registered' => 'arguments: [customer id]; event.customer. They confirmed their email, or the shop made the account.',
        'customer_deleted' => 'arguments: [customer id]; event.customer, the id the account had. May come twice: deleting twice is deleting.',
        'newsletter_changed' => 'arguments: [the sign-up\'s id, whether they are subscribed now (boolean)]; event.subscriber is the id, for shop.newsletter.find. They confirmed their sign-up, or left the newsletter.',
        'record_fields_changed' => 'arguments: ["customer", "order" or "product", its id, the add-on or extension whose fields they are, the names of the fields]; event.customer, event.order or event.product is the id. A field declared shared: true has another value now, whoever changed it.',
        'product_changed' => 'arguments: [product id]; event.product. Its price, options, variations or other commerce details changed.',
        'stock_changed' => 'arguments: [item such as "product:12" or "variation:34", how many could be sold before, how many after (null: stock did not limit it)]; event.product is the item.',
        'cart_item_added' => 'arguments: [product id, variation id or null, how many were added, customer id or null for a guest]; event.cart is the product id.',
        'cart_item_changed' => 'arguments: [product id, variation id or null, new quantity, previous quantity, customer id or null]; event.cart is the product id.',
        'cart_item_removed' => 'arguments: [product id, variation id or null, the quantity it had, customer id or null]; event.cart is the product id.',
        'catalog_items_removed' => 'arguments: [product ids, variation ids, attribute option ids] (lists).',
        'price_rules_changed' => 'arguments: [the scopes before and after the change: list of {groups, products, categories, brands}, each a list of ids, empty for all].',
        'tax_rates_changed' => 'arguments: [tax group id].',
        'settings_changed' => 'arguments: [the settings now, the settings before] (maps of the shop\'s settings).',
        'person_erased' => 'arguments: [email, customer id or null]; event.person is the email. The shop is about to erase the person, or their account is about to be deleted, with the records and fields that name the customer or an order of theirs. Whatever else the extension keeps of them is its own to forget here: records found by an email or a phone number, waiting jobs (jobs.forget), a service it sent them to. Every extension declares it, or is not enabled. Answers true once the extension keeps nothing of them any more, also when it had nothing: the shop erases its own part only once every extension has answered so. false, no answer and any failure leave the person where they are and have every extension asked again later. One that keeps nothing of anybody declares on person_erased nothing, needs no permission for it and is not asked. With an event it needs customers: read, and personal_data beside it. Runs once or more for one person, so pass over what is gone. While an extension that takes the event is switched off, the shop erases nobody.',
    ];

    /**
     * The permission a declaration needs for what its handler is given, and what that is: an order with its
     * customer's email and addresses, or the customer themselves. Null for one that is given neither. A carrier,
     * a payment gateway and a mailing list are given an address or an email as what they are for, and say so by
     * their kind.
     *
     * @param string|null  $name      the declaration's name, an `on`'s event
     * @param list<string> $functions the functions the declaration has
     *
     * @return array{string, string}|null
     */
    public static function handlerNeeds(string $kind, ?string $name, array $functions): ?array
    {
        return match (true) {
            $kind === 'order_column', $kind === 'order_action' => ['orders:read', 'the order, with its customer\'s email and addresses'],
            $kind === 'order_adjuster' => ['customers:read', 'the customer\'s id and email'],
            $kind === 'checkout_field' && \in_array('check', $functions, true) => ['customers:read', 'the customer\'s id and email (in check\'s context)'],
            $kind === 'slot' && $name === 'account_after' => ['customers:read', 'the customer viewing their account'],
            $kind === 'on' && $name === 'person_erased' => ['customers:read', 'the email of the person erased'],
            $kind === 'on' && $name === 'order_note_added' => ['orders:read', 'every note written on an order, those for the staff only included'],
            $kind === 'on' && $name === 'order_needs_attention' => ['orders:read', 'the order and why it needs attention'],
            $kind === 'order_filter' && \in_array('find', $functions, true) => ['orders:read', 'what the staff type to search the orders (often a customer\'s email, name or phone)'],
            $kind === 'cart_rule' => ['cart:read', 'every shopper\'s cart, with the customer\'s id'],
            $kind === 'on' && \in_array($name, ['cart_item_added', 'cart_item_changed', 'cart_item_removed'], true) => ['cart:read', 'what every shopper puts in the cart and takes out, with the customer\'s id'],
            $kind === 'personal_data' => ['customers:read', 'the email and id of the person who asks for their data'],
            default => null,
        };
    }

    /**
     * The permission a declaration needs for what it does, and what that is: the manager who enables the extension
     * reads that it sets what customers pay, takes it, or writes to them. Null for one that does none of these.
     *
     * @return array{string, string}|null
     */
    public static function needsToAct(string $kind): ?array
    {
        return match ($kind) {
            'price_adjuster', 'order_adjuster', 'order_fee' => ['prices:change', 'changes what customers pay'],
            'payment_gateway' => ['payments:take', 'takes customers\' payments'],
            'email' => ['email:send', 'is sent from the shop\'s address'],
            default => null,
        };
    }

    /** What the storefront passes each slot, as `context.arguments` of `slot "<name>" fn(context)`. */
    public const array SLOTS = [
        'product_before_form' => '[product id]: the product shown',
        'product_after_form' => '[product id]',
        'product_after_details' => '[product id]',
        'cart_before' => '[] (read the cart through its page)',
        'cart_after_totals' => '[]',
        'cart_after' => '[]',
        'checkout_before_details' => '[]',
        'checkout_after_details' => '[]',
        'checkout_after_billing' => '[]',
        'checkout_after_shipping' => '[]',
        'checkout_before_place_order' => '[]',
        'account_after' => 'needs customers: read. [section ("orders", "order", "downloads", "addresses", "emails", "wishlist", "assistants", "tax-exemptions"; null for a visitor), customer {id, email, first_name, last_name}]: the customer viewing their account; a who: account route of the extension can serve them',
        'receipt_after' => '[order number]: the order the customer is looking at',
    ];

    /**
     * Where no frame of an extension's stands by itself: next to what pays for the order, as the shop lays the checkout
     * out (design 87). The storefront's script looks again where the owner moved it (extension-frame/storefront.ts).
     */
    public const array BY_THE_PAYMENT = [
        'checkout-shipping' => ['after'],
        'checkout-payment' => ['before', 'after'],
        'checkout-terms' => ['before', 'after'],
        'checkout-place-order' => ['before', 'after'],
    ];

    /** The shop's blocks a site_block or a product_block may stand beside (`beside`). */
    public const array BESIDE = [
        'cart-actions', 'cart-coupons', 'cart-cross-sells', 'cart-items', 'cart-notices', 'cart-totals',
        'checkout-account', 'checkout-billing-address', 'checkout-business', 'checkout-contact', 'checkout-coupons', 'checkout-form',
        'checkout-gift-cards', 'checkout-items', 'checkout-note', 'checkout-payment', 'checkout-place-order', 'checkout-questions',
        'checkout-shipping', 'checkout-shipping-address', 'checkout-terms', 'checkout-totals', 'order-addresses', 'order-again',
        'order-answers', 'order-delivery', 'order-downloads', 'order-facts', 'order-items', 'order-messages',
        'order-notices', 'order-pay-now', 'order-returns', 'order-thanks', 'order-totals', 'product-back-in-stock',
        'product-choices', 'product-contents', 'product-downloads', 'product-excerpt', 'product-gallery', 'product-image',
        'product-personalisation', 'product-price', 'product-promotions', 'product-quantity', 'product-rating', 'product-reviews',
        'product-share', 'product-sku', 'product-specifications', 'product-stock', 'product-title', 'product-wishlist',
    ];

    /**
     * What each handler receives and answers, and the maps those arguments are made of: the written guide
     * explains them, this is the list a model can look up.
     */
    public const array HANDLERS = [
        'order_adjuster.adjust(query)' => 'needs customers: read. query: { lines[{index, product_id, variation_id, name, quantity, net}], currency, customer_id, email, order_number, fields }; fields are the answers so far to checkout\'s questions by field id as text (a ticked box "1", an unticked one absent; the checkout prices again when a box or choice changes; an edited order brings its own). Answers a list of price.adjustment(label, amount, line?, reason?), amount below zero to take off. The order keeps each as an adjustment with this adjuster\'s id as source.',
        'order_adjuster.take(order)' => 'called when an order this adjuster changed the price of is placed, with it: what it writes is saved with the order or not at all. order: { number, customer_id, currency, test, adjustments[{label, amount, reason}] }, its own adjustments. Take here what they were given for: fields.increment("customer", order.customer_id, "points", points * -1), then answer text when the sum fell below 0. Answers null, or why the order cannot be placed, which the customer reads. http cannot be used in it (jobs.push can).',
        'price_adjuster.adjust(query)' => 'query: { product_id, variation_id, quantity, customer_id, price, regular_price, currency }. Answers the new price (money or text) or null.',
        'order_fee.fee(query)' => 'query: { items[{product_id, variation_id, name, quantity, unit_price, total}], subtotal, shipping, shipping_option, payment_method, country, customer_id, currency }. Answers fee.of(label, amount, taxable?, tax_group_id?, as_line?) or null.',
        'cart_rule.check(cart)' => 'cart: { customer_id, currency, lines[{id, product_id, variation_id, sku, name, quantity, unit_price}] }. Answers a list of cart.refuse(message) and cart.refuse_line(line_id, message), empty or null for none.',
        'checkout_field.check(answer, context)' => 'needs customers: read. answer: the text given (a ticked box "1"); context: { email, billing_country, shipping_country (null when nothing ships), customer_id }. Answers null or true to accept, or the message to show.',
        'order_action.available(order) / run(order)' => 'needs orders: read. order: the order map. available answers a boolean; run does the work and answers the message to show.',
        'order_column.value(order) / product_column.value(item)' => 'an order_column needs orders: read. order: the order map; item: { product_id, variation_id, sku, name, … }. Answers the text of the cell.',
        'order_filter.find(text) / product_filter.find(text)' => 'text: what was searched. Answers a list of ids under the filter, [] for none.',
        'route … fn(request)' => 'request: { method, path, params, query, body (the JSON body as a map, or null), headers (lower-case names), user: { id, logged_in, manager (a full manager), rights (the words of the staff rights the caller holds, such as "view_orders") } }. Answers a map or list sent as JSON, or respond.json(data, status?), respond.error(status, message), respond.redirect(url, status?), respond.html(template, data?, status?). A script of the extension\'s in a frame (a file under assets/ that a slot, a page, a block or an admin screen names under assets) calls one with orillacart.api(method, "/addons/x/<extension>/<path>", body), as whoever is looking, and gets { ok, status, data } or { ok: false, status, code, message, violations, retryAfter }.',
        'page … fn(request)' => 'request: as a route\'s, with the page\'s query string. Answers the template\'s data. The page shows where the Extension page block is placed (see the page declaration): the assistant places it with create_landing_page and publish_page.',
        'admin_page … fn(request)' => 'request: as a route\'s, with the screen\'s query string, as the manager. Answers the template\'s data; fail refused(message) shows the message instead of the screen.',
        'slot … fn(context)' => 'context: { slot, arguments }; see slots for what each passes. Answers a map added to the template\'s context.',
        'on <event> fn(event)' => 'event: { event, arguments, order | product | cart | person }; see events for the arguments.',
        'personal_data fn(person)' => 'needs customers: read. person: { email, customer_id (null for a guest) }. Answers a list of maps, each a record of theirs as the export shows it (name: value), or [] for none; at most 200. Any other answer, more records and any failure stop the export, which would not be whole.',
        'job … fn(payload)' => 'payload: what jobs.push gave (money as money).',
        'assistant_tool.run(arguments, call)' => 'arguments: as the tool\'s input schema; call: { user_id, key_name }. Answers the tool\'s result (a map or text).',
        'payment_gateway.start(session, settings) / notified(notification, settings) / …' => 'session: { payment_id, order_number, amount, currency, return_url, cancel_url, notification_url, items[{name, sku, quantity, unit_amount}], breakdown, included_tax, email, … }; notification: { headers, body, json, query }; see the guide\'s §8 for each gateway and courier handler.',
        'the product map' => 'shop.products.find(id): { id, name, type, sku, price (money), regular_price, for_sale, available, on_backorder, variations[{ id, label, sku, price, regular_price, for_sale, available }], published, attributes[{ id, name, required, options[{ id, name }] }], category_ids, brand_ids (each with those above it) }, as shop.products.search, create and change answer it too; product_block.render(product, settings): product is { id, name, url, sku, price, regular_price, for_sale, available, rating, reviews, … }, the product shown; product_column.value(item) and product_filter rows: { product_id, variation_id, name, sku, price }. A product field of the extension\'s is read with fields.get("product", id, name).',
        'the customer map' => 'shop.customers.find(id): { id, email, first_name, last_name, registered_at, billing, shipping_address, group_ids, orders, addresses_from_order, test }: where the account keeps no address, billing and shipping_address are the latest order\'s and addresses_from_order its number (null when they are the account\'s)',
        'the order map' => '{ number, status, placed_at, paid_at, email, customer_id, source (null for the shop\'s own checkout; "agent:<platform>" when an AI agent prepared it), billing{first_name, last_name, street, city, postcode, country, state, phone}, shipping_address, lines[{product_id, variation_id, sku, name, quantity, unit_price, total, tax, personalisation, type, add_on_type, adjustments[{kind, source, label, amount, scope, reason}]}], subtotal, discount, shipping_total, tax, total, refunded, currency, shop_currency, exchange_rate (both null in the shop\'s own currency; else an amount / num(exchange_rate) is in shop_currency), language (such as "de_DE"), payment, transaction_id, shipping, shipping_option, note, fields, fees, test, erased (its customer asked to be forgotten: keep no person for it) }: as shop.orders.find, order_action, order_column and the events\' lookups give it. A line\'s adjustments are the changes to its price as the order keeps them: kind coupon | automatic | manual | add_on | adjuster, source the coupon\'s code or the extension\'s or adjuster\'s id, amount money (below zero for a discount), scope line or order (a share of a change to the whole order). shipping is the option\'s name as the customer read it, shipping_option its id ("rate:4", "carrier:12:express", or "pickup:12:3" for a pickup point; as order_fee\'s query and shop.orders.create name it), null when nothing ships.',
    ];

    /** What an extension's template may hold (ViewParser): HTML and these tags, nothing else. */
    public const array TEMPLATES = [
        '{{ name }}, {{ order.total }}' => 'a value of the data, escaped; HTML only from html.clean() or view()',
        '{{ . }}' => 'the current item of a section',
        '{{ "Add to cart" }}' => 'words, in the language shown, from the extension\'s translations',
        '{{#items}}…{{/items}}' => 'the section for each item of a list, once for a map or a value that is set, not at all when it is empty, false or missing',
        '{{^items}}…{{/items}}' => 'the section when the value is empty, false or missing',
        '{{> parts/card.html }}' => 'another template of the extension\'s own, with the same data',
        '{{! note }}' => 'nothing: a note for whoever reads the template',
    ];

    /** What an extension may ask for under `needs`, and what each grants. */
    public const array PERMISSIONS = [
        'orders: read' => 'shop.orders.find, search, is_marked, quote; the order map in handlers (order_action, order_column)',
        'orders: write' => 'shop.orders.mark and unmark',
        'orders: create' => 'shop.orders.create: places real orders and takes stock; with email_customer it emails the customer, which needs email: send too; its own permission, granted on purpose',
        'products: read' => 'shop.products.find, search, is_marked; shop.attributes.sets, shop.categories.list, shop.brands.list, shop.makers.list',
        'products: write' => 'shop.products.mark and unmark; create, change, add_variation and change_variation (drafts until published); shop.attributes.save_set, shop.categories.ensure',
        'products: publish' => 'shop.products.publish, unpublish and trash: what shoppers see; its own permission, granted on purpose',
        'customers: read' => 'shop.customers.find, search, groups; the customer in handlers (order_adjuster, a checkout_field\'s check, the account_after slot)',
        'customers: create' => 'shop.customers.create: real customer accounts, made as the shop makes one by hand (no email sent); its own permission, granted on purpose',
        'customers: group' => 'shop.customers.join, leave and fill_group: who is in which customer group, and so which prices they pay; its own permission, granted on purpose',
        'coupons: make' => 'shop.coupons.create and withdraw: codes that take money off orders, 500 an hour; it withdraws its own only; its own permission, granted on purpose',
        'newsletter: read' => 'shop.newsletter.is_subscribed and find: who is on the shop\'s newsletter, with their name and email',
        'prices: change' => 'price_adjuster, order_adjuster and order_fee: the extension sets what customers pay, down to nothing',
        'cart: read' => 'cart_rule and on cart_item_added, cart_item_changed and cart_item_removed: every shopper\'s cart; orillacart.cart.show() in the extension\'s frames: what the shopper has in the cart',
        'cart: change' => 'shop.cart: reads the cart of the shopper whose page calls a route of the extension\'s, and adds, changes and removes its items at the shop\'s prices; orillacart.cart.add in a frame on the checkout',
        'checkout: show' => 'the extension\'s frames on the checkout: a slot or a block there that names assets; never beside the payment or the order button',
        'payments: take' => 'payment_gateway: the extension takes customers\' payments, and says which orders are paid',
        'email: send' => 'shop.email.send and send_own: email in the shop\'s layout, from its address, five a run',
        'http: ["host.example", …]' => 'http.* calls to those hosts over HTTPS; the manager grants each host',
        'embed: ["host.example", …]' => 'the other sites the extension shows and links to: pages, pictures and films in its frames (<iframe>, <img>, <video>, <audio>, over HTTPS), and links and pictures in its HTML on the shop\'s pages, the emails it sends and its email parts; those of a site not named are left out; the manager grants each host',
        'embed_forms: ["host.example", …]' => 'those of the sites under embed whose pages, in the extension\'s frames, may also send forms and open windows, as a sign-in or a booking does; without it they do neither; the manager grants each host',
        'assets: serve' => 'the package\'s scripts, stylesheets and SVG under assets/, for the extension\'s frames: what a slot, a page, a block or an admin screen names under assets loads there, and never in the shop\'s own pages',
        'browser: keep' => 'orillacart.keep() and kept() in the extension\'s frames on the shop\'s pages: a few small values in the shopper\'s browser, where the owner\'s setting and the visitor\'s consent allow it; never on the checkout',
    ];

    /** The kinds a declaration may use for its settings and fields. */
    public const array KINDS = [
        'settings' => 'text, secret, boolean, number, choice { of: list or value → label map }; each takes label, required, help',
        'object fields' => 'text { longest }, number, money, boolean, date, datetime, choice { of }, list, map, product, order, customer, object; each takes required and default; index: [fields] names what query and order_by may use',
        'fields on product|order|customer' => 'the same kinds plus the options label, help, required, default, readonly, filter (a product field as a search facet), column (false to leave it out of exports), shared (other add-ons may read it, such as to group customers by it; not a list, a map or a record)',
        'checkout_field' => 'kind text | textarea | checkbox | choice { choices }; section billing | shipping | order; label, required, help, longest',
    ];

    /** The budgets one handler call has. */
    public const array LIMITS = [
        'steps' => 100000,
        'seconds' => 2,
        'memory_bytes' => 16777216,
        'calls' => 5000,
        'http_calls' => 5,
        'queries' => 50,
        'queries_per_item' => 5,
        'emails' => 5,
        'emails_per_hour' => 50,
        'http_calls_per_hour' => 500,
        'jobs' => 100,
        'jobs_per_hour' => 10000,
        'events_per_hour' => 10000,
        'job_payload_bytes' => 65536,
        'nesting_depth' => 200,
        'query_records' => 200,
        'query_in_values' => 100,
        'object_list_or_map_bytes' => 65536,
        'cache_value_bytes' => 65536,
        'cache_longest_seconds' => 2592000,
        'cache_values' => 1000,
        'cache_total_bytes' => 8388608,
        'log_lines_per_run' => Context::MOST_LOG_LINES,
        'job_due_within_days' => HostRules::JOB_DAYS_AHEAD,
        'search_reach' => HostRules::SEARCH_REACH,
        'regex_pattern_length' => 1000,
        'regex_matches' => 1000,
        'webhook_tolerance_seconds' => 300,
        // Each extension's public routes that change something, per caller in 10 minutes, unless a route declares
        // its own limit; signed-in callers are not counted, a public read only once it spends (design 74).
        'public_route_writes_per_10_minutes' => 1200,
        'route_cache_longest_seconds' => 3600,
        // A template rendered outside a run (a slot, a page, an admin screen); in a run, the run's own budget.
        'template_steps' => Views::STEPS,
        'template_bytes' => Views::BYTES,
        'template_partials_deep' => Views::PARTIALS,
        'template_sections_deep' => ViewParser::DEPTH,
    ];

    public function __construct(private HostCatalog $catalog) {}

    /**
     * @return array{language: string, declarations: array<string, string>, functions: list<array{name: string, summary: string, arguments: array{int, ?int}, needs: ?string, made_in_tests: bool}>, filters: list<string>, tests: list<string>, keywords: list<string>, events: array<string, string>, slots: array<string, string>, beside: list<string>, frame: array{methods: list<string>, properties: list<string>, events: list<string>}, handlers: array<string, string>, permissions: array<string, string>, kinds: array<string, string>, limits: array<string, int>, templates: array<string, string>}
     */
    public function reference(): array
    {
        return [
            // The language is frozen (Domain\Language): it changes only by adding, and this counts what was added.
            'version' => Language::VERSION,
            'language' => 'At the top level, beside the declarations: fn name(args) { } and constants, let NAME = a value written out (a number, a string, true, false, null, money("9.00"), a list or a map of those). Statements: let x = …, x = …, if … { } elif … { } else { }, for item in list { }, for key, value in map { }, while … { }, return, break, continue, try { } catch e { }, fail unavailable("…") | refused("…") | error("…") (also as a value: x ?? fail refused("…")), assert test, "message". Expressions as in Twig: a.b, a["b"], list[-1] (the last), a|filter(args), a is test, a ~ b, a ?? b, a ? b : c, a..b, a ** b, in, not in, starts with, ends with, text matches "/pattern/flags" (i, m, s, x), and, or, not (not a == b is refused: write a != b or not (a == b)); // divides to a whole number, rounded down, and % is what it leaves, with the sign of the divisor; ~ joins after + and - add ("Total: " ~ a + b), as in Twig 4. Values: null, booleans, numbers (1_000, 1e3; whole-number arithmetic past 9223372036854775807 is an error), money(amount), strings ("…" with escapes and #{expression}, \'raw\', """lines""" dedented to the closing quotes), [lists], { maps } ({} is an empty map, written {} as JSON), fn(args) { }. A variable lives in the block that declares it (a branch, a loop, try, catch) and is declared once; each pass of a loop has its own, so a closure made in a loop keeps its pass. Code nests at most 200 deep. A filter or test takes as many arguments as it is written to. A fn(…) { } value sees and changes the variables around it; it may call itself by the name let gives it. Money with a number is money (price + 1, price * 1.2, price / 3, exact to four decimals, rounded half away from zero); price == 0 compares the amount; money / money is a number. A function is called with as many arguments as it takes; a parameter may have a default, written out (fn label(order, short = false)), and those come last. True is everything but null, false, 0, money of nothing, "" and an empty list or map ("0" is true). list[-1] = x changes the last item and list[len(list)] = x adds one; a place further out is an error. A line that only works a value out (a == 2, a sum carried on with + at the start of a line) is a finding. There is no &&, ||, !, ===, +=, ++, else if or // comment: and, or, not, ==, x = x + 1, elif, #. A statement ends at the end of its line; in a list or map written over several lines, the end of a line separates entries as a comma does.',
            'declarations' => self::DECLARATIONS,
            'functions' => array_values(array_map(static fn(HostFunction $function): array => [
                'name' => $function->name,
                'summary' => $function->summary,
                'arguments' => [$function->leastArguments, $function->mostArguments],
                // What a test's body alone may call takes no permission; its summary says where it works.
                'needs' => $function->needs === HostFunction::TESTS ? null : $function->needs,
                // Called in a test's body, it needs no permission: it makes what the test needs, undone with it.
                'made_in_tests' => $function->madeInTests !== null,
            ], $this->catalog->all())),
            ...Scripts::vocabulary(),
            'keywords' => Parser::KEYWORDS,
            'events' => self::EVENTS,
            'handlers' => self::HANDLERS,
            'permissions' => self::PERMISSIONS,
            'kinds' => self::KINDS,
            'limits' => self::LIMITS,
            // What an extension's templates (slots, pages, view()) may hold: nothing but these tags (design 83).
            'templates' => self::TEMPLATES,
            'slots' => self::SLOTS,
            'beside' => self::BESIDE,
            'frame' => self::frame(),
        ];
    }

    /**
     * What a script in a frame of the extension's may do to what it drew, from the list the frame itself goes by
     * (config/frame.json, assets/admin/extension-frame/allowed.ts).
     *
     * @return array{methods: list<string>, properties: list<string>, events: list<string>}
     */
    private static function frame(): array
    {
        $list = json_decode((string) file_get_contents(\dirname(__DIR__, 3) . '/config/frame.json'), true, flags: \JSON_THROW_ON_ERROR);
        $list = \is_array($list) ? $list : [];
        $said = [];
        foreach (['methods', 'properties'] as $kind) {
            $said[$kind] = [];
            foreach (\is_array($list[$kind] ?? null) ? $list[$kind] : [] as $name => $rule) {
                // A property's rule is its type, then its elements; a method's its elements alone.
                $elements = $kind === 'properties' && \is_array($rule) ? ($rule[1] ?? null) : $rule;
                $said[$kind][] = $name . (\is_array($elements) ? ' (' . implode(', ', array_filter($elements, \is_string(...))) . ')' : '');
            }
        }

        return $said + ['events' => array_values(array_filter(\is_array($list['events'] ?? null) ? $list['events'] : [], \is_string(...)))];
    }
}
