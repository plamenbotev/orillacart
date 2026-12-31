<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * The version of the script language. It is frozen: a script written for a version reads the same, means the same
 * and is given the same on every later one. The language changes only by adding: a function of the shop, an
 * optional argument or a key of a map it takes, a filter, a test, a declaration, an option or a function of one,
 * an event, a slot, a permission, a higher limit. What goes or changes (a function, what it needs, a keyword, a
 * lower limit, a function a declaration cannot do without) breaks scripts and is not done.
 *
 * tests/Fixtures/Scripting/language.txt keeps what a script can use, a line each; `bin/script-docs` writes it,
 * refuses a line that goes or changes, and asks for a higher VERSION, with a line here on what it adds, for
 * anything new. An extension says the version it was written for (`extension "id" { language: 1 }`); a shop that
 * reads an older one refuses it and says so.
 */
final class Language
{
    /**
     * 1: the language as frozen on 2026-12-22, when design 83 took Twig out of extensions before any shop ran one:
     * templates of their own with no logic, `view()` and `html.clean()`, no template_data, no `templates: override`
     * and no `assets: scripts`. The freeze of 2026-12-13 (versions 1 to 5) was started over from here.
     * 2: `assets` on a slot, a page and a block, which then shows in a frame of its own; `template` on a block, whose
     * render answers its data (design 83).
     * 3: `theme: false` on what shows in a frame, which then does not wear the theme (design 83).
     * 4: `needs: { embed: ["host"] }`, the sites an extension's frames show (design 83).
     * 5: the events order_ready_for_pickup, shipment_booked, shipment_delivered, return_status_changed, invoice_issued,
     * credit_note_issued, customer_registered and customer_deleted (design 84).
     * 6: `needs: { prices: change }` and `needs: { payments: take }`, `take` on an order_adjuster, fields.increment(), and
     * more queries for a cart rule, a fee and an adjuster asked about many items.
     * 7: `headers` on a route and on a payment gateway, the signature headers of a provider the shop does not know, for it
     * to check; `notified` gets those and the usual ones, no more every header of the request.
     * 8: `beside` on a site_block and a product_block, which then takes its place by itself beside a block of the shop's
     * (design 86).
     * 9: `shop.cart`, the cart of the shopper whose page calls a route, with `needs: { cart: change }`; `assets` on the
     * slots of the checkout but the one before the order button, with `needs: { checkout: show }` (design 87).
     * 10: `email_part`, something the extension says in the shop's emails, where the owner puts it (design 91). In its place the slot email_after_order is
     * gone, taken back before any shop ran an extension: its HTML went into the emails past the part's rules. And
     * links and pictures of any site: those of the shop's own and of `needs.embed` show, others are left out.
     * 11: `example` on a test, which then runs in the situation of a file of the extension's, examples/<name>.json (design 93).
     * 12: `views.show` in a test: one of the extension's views drawn as the shop draws it, { html, data } (design 93).
     * 13: `needs: { embed_forms: ["host"] }`, the sites of `embed` whose pages may send forms and open windows (design 83); `cart: read`, for
     *     `orillacart.cart.show()` in a frame; `height` and `meanwhile` beside `assets`, what keeps a frame's place until it shows;
     *     `browser: keep`, for `orillacart.keep()` and `kept()` in a frame.
     * 14: no limit any more on how often an extension may fail: nothing but its owner switches one off. The limit
     *     errors_in_a_row_before_stopped is out of version 1's list too, frozen anew before any shop ran an extension.
     * 15: a cart_rule and the events of the cart (cart_item_added, cart_item_changed, cart_item_removed) need `cart: read` or
     *     `cart: change`, since they are given every shopper's cart. What the shop registers by a name (a gateway, a rule, a field, a
     *     block) has one it takes: lowercase letters, digits and _, up to 40, not `x_` first; a tool's begins with the
     *     extension's id.
     * 16: every extension says what it keeps of people before it is enabled (design 94): `on person_erased fn(event)` answers
     *     true once it is done, and one that keeps nothing of anybody writes `on person_erased nothing`, which needs no permission.
     *     Nobody is looked for by their email in records and jobs any more: `jobs.forget(name, values)` takes back the jobs
     *     that name them.
     * 17: a payment provider that takes customers by a form and signs with RSA keys: `payment.post`, `crypto.sign` and
     *     `crypto.verify`, `answers` on a payment_gateway, and `form` of a notification. A secret setting holds 8000 characters.
     * 18: the event newsletter_changed, and `needs: { newsletter: read }` with shop.newsletter.is_subscribed and find.
     * 19: in_language(), and the language of shop.email.send.
     * 20: `needs: { customers: group }` with shop.customers.join and leave, and shop.customers.groups.
     * 21: `needs: { coupons: make }` with shop.coupons.create and withdraw.
     * 22: `email`, an email of the extension's own that the owner lays out, sent with shop.email.send_own.
     * 23: `group_ids` of shop.coupons.create: a coupon for customer groups only.
     * 24: `erased` of an order: its customer asked to be forgotten.
     * 25: shop.email.shop_address, where the shop's own emails go.
     * 26: shop.customers.fill_group, a customer group the extension keeps, and shop.customers.groups_pricing;
     *     shop.cart.show in the slots of the cart and the checkout.
     * 27: shop.brands.list.
     * 28: events of the extension's own, `event "name" { says, values }` and events.announce; fields other add-ons may read,
     *     `shared: true`, and on record_fields_changed.
     * 29: `who: server` of a route, for a webhook.
     * 30: shop.makers.list, `safety` of a product, and maker_id, responsible_id, safety_exemption and safety_warnings of
     *     shop.products.create and change.
     * 31: `customs` of a shipment request, what customs is told of a parcel; barcode, part_number and customs of a
     *     product, and barcode, part_number, no_barcode, customs_code, origin_country and customs_description of
     *     shop.products.create and change, the first two of its variations too.
     */
    public const int VERSION = 31;
}
