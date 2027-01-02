# Extension scripts

An extension adds to a shop without a PHP plugin: a payment or shipping provider, endpoints and pages,
records and fields, templates, handlers that run after the shop's events. It is written in the shop's own
script language, lives in the site's database, and runs in a sandbox with a budget and the permissions a
manager granted it (design 56). Write one on Settings › Extensions, or let an agent write it through the
assistant's `extensions_*` tools; the same reference is the MCP resource `orillacart://extensions/reference`.
This is the catalogue: every declaration, function, filter and test in a line. The guide to writing one,
with what each handler receives and answers and how a script fails, is `companions/orillacart-extensions/docs/extension-scripts-guide.md`.
Editors: Settings › Extensions checks and completes as you type; VS Code does the same through
`tools/vscode`, a language server that asks the site.

## How a script reads
At the top level, beside the declarations: fn name(args) { } and constants, let NAME = a value written out (a number, a string, true, false, null, money("9.00"), a list or a map of those). Statements: let x = …, x = …, if … { } elif … { } else { }, for item in list { }, for key, value in map { }, while … { }, return, break, continue, try { } catch e { }, fail unavailable("…") | refused("…") | error("…") (also as a value: x ?? fail refused("…")), assert test, "message". Expressions as in Twig: a.b, a["b"], list[-1] (the last), a|filter(args), a is test, a ~ b, a ?? b, a ? b : c, a..b, a ** b, in, not in, starts with, ends with, text matches "/pattern/flags" (i, m, s, x), and, or, not (not a == b is refused: write a != b or not (a == b)); // divides to a whole number, rounded down, and % is what it leaves, with the sign of the divisor; ~ joins after + and - add ("Total: " ~ a + b), as in Twig 4. Values: null, booleans, numbers (1_000, 1e3; whole-number arithmetic past 9223372036854775807 is an error), money(amount), strings ("…" with escapes and #{expression}, 'raw', """lines""" dedented to the closing quotes), [lists], { maps } ({} is an empty map, written {} as JSON), fn(args) { }. A variable lives in the block that declares it (a branch, a loop, try, catch) and is declared once; each pass of a loop has its own, so a closure made in a loop keeps its pass. Code nests at most 200 deep. A filter or test takes as many arguments as it is written to. A fn(…) { } value sees and changes the variables around it; it may call itself by the name let gives it. Money with a number is money (price + 1, price * 1.2, price / 3, exact to four decimals, rounded half away from zero); price == 0 compares the amount; money / money is a number. A function is called with as many arguments as it takes; a parameter may have a default, written out (fn label(order, short = false)), and those come last. True is everything but null, false, 0, money of nothing, "" and an empty list or map ("0" is true). list[-1] = x changes the last item and list[len(list)] = x adds one; a place further out is an error. A line that only works a value out (a == 2, a sum carried on with + at the start of a line) is a finding. There is no &&, ||, !, ===, +=, ++, else if or // comment: and, or, not, ==, x = x + 1, elif, #. A statement ends at the end of its line; in a list or map written over several lines, the end of a line separates entries as a comma does.

A package is one or more `.ocs` files, compiled together, plus templates under `templates/`. Declarations
at the top level say what the extension adds; the functions inside them are what the shop calls. A top-level
`fn` is the extension's own, callable from its other functions and the console. The check reads the
declarations as the shop will: a kind, option, function, event, schedule, slot or permission it does not
have, a function the shop gives fewer arguments than it takes, one a kind cannot do without, a job or object
the code names but no declaration makes, are findings, each naming what was meant where it can tell.

```
extension "payfast" {
  name: "PayFast"
  version: "1.0.0"
  needs: { orders: read, payments: take, http: ["api.payfast.example"] }
}

settings {
  secret: secret { label: "API secret", required: true }
}

payment_gateway "payfast" {
  name: "Pay with PayFast"
  fn start(session, settings) {
    let answer = http.post("https://api.payfast.example/sessions", {
      json: { amount: session.amount, currency: session.currency, return_url: session.return_url },
      headers: { Authorization: "Bearer " ~ settings.secret },
    })
    if answer.status != 200 { fail unavailable("PayFast answered " ~ answer.status) }
    return payment.redirect(answer.json.url, answer.json.id)
  }
}
```

## Permissions

An extension declares in `needs` what it must reach, and a manager grants it when enabling it. Each is
listed with what it opens:

- `orders: read`: shop.orders.find, search, is_marked, quote; the order map in handlers (order_action, order_column)
- `orders: write`: shop.orders.mark and unmark
- `orders: create`: shop.orders.create: places real orders and takes stock; with email_customer it emails the customer, which needs email: send too; its own permission, granted on purpose
- `products: read`: shop.products.find, search, is_marked; shop.attributes.sets, shop.categories.list, shop.brands.list, shop.makers.list
- `products: write`: shop.products.mark and unmark; create, change, add_variation and change_variation (drafts until published); shop.attributes.save_set, shop.categories.ensure
- `products: publish`: shop.products.publish, unpublish and trash: what shoppers see; its own permission, granted on purpose
- `customers: read`: shop.customers.find, search, groups; the customer in handlers (order_adjuster, a checkout_field's check, the account_after slot)
- `customers: create`: shop.customers.create: real customer accounts, made as the shop makes one by hand (no email sent); its own permission, granted on purpose
- `customers: group`: shop.customers.join, leave and fill_group: who is in which customer group, and so which prices they pay; its own permission, granted on purpose
- `coupons: make`: shop.coupons.create and withdraw: codes that take money off orders, 500 an hour; it withdraws its own only; its own permission, granted on purpose
- `newsletter: read`: shop.newsletter.is_subscribed and find: who is on the shop's newsletter, with their name and email
- `prices: change`: price_adjuster, order_adjuster and order_fee: the extension sets what customers pay, down to nothing
- `cart: read`: cart_rule and on cart_item_added, cart_item_changed and cart_item_removed: every shopper's cart; orillacart.cart.show() in the extension's frames: what the shopper has in the cart
- `cart: change`: shop.cart: reads the cart of the shopper whose page calls a route of the extension's, and adds, changes and removes its items at the shop's prices; orillacart.cart.add in a frame on the checkout
- `checkout: show`: the extension's frames on the checkout: a slot or a block there that names assets; never beside the payment or the order button
- `payments: take`: payment_gateway: the extension takes customers' payments, and says which orders are paid
- `email: send`: shop.email.send and send_own: email in the shop's layout, from its address, five a run
- `http: ["host.example", …]`: http.* calls to those hosts over HTTPS; the manager grants each host
- `embed: ["host.example", …]`: the other sites the extension shows and links to: pages, pictures and films in its frames (<iframe>, <img>, <video>, <audio>, over HTTPS), and links and pictures in its HTML on the shop's pages, the emails it sends and its email parts; those of a site not named are left out; the manager grants each host
- `embed_forms: ["host.example", …]`: those of the sites under embed whose pages, in the extension's frames, may also send forms and open windows, as a sign-in or a booking does; without it they do neither; the manager grants each host
- `assets: serve`: the package's scripts, stylesheets and SVG under assets/, for the extension's frames: what a slot, a page, a block or an admin screen names under assets loads there, and never in the shop's own pages
- `browser: keep`: orillacart.keep() and kept() in the extension's frames on the shop's pages: a few small values in the shopper's browser, where the owner's setting and the visitor's consent allow it; never on the checkout

A function that needs one the extension was not granted is refused by the static check before, and by the
runtime after. Nothing else is reachable: no PHP, no files, no queries, no WordPress. In a test's own
body, the functions marked `in tests: none` need no permission: they make the customers, products and
orders the test needs, inside its rolled-back transaction.

## Budgets and failures

A run has 100 000 steps, 2 seconds, 16 MB of values held at once, 5 000 calls (every function that reaches the shop or past it; the functions without a namespace, json, time, regex, crypto, url, base64, html, webhook, the filters and the extension's own functions only work a value out and are steps), 5 HTTP calls, 5 emails, 100 jobs pushed and 50 queries,
five more for each item when it is asked about a cart or an order (cart_rule, order_fee, order_adjuster)
(a search counts one more for every five records it reads, and what a shop function gives counts against
the values). A function checks the room left before it makes what it gives, so a value too large for
the budget stops the run before it is made: what a function sends on too (an HTTP call's body and query,
a route's answer, written as JSON once the run ended) is held to the room the run has left, and a value kept
with a cap (a cached value, a job's payload, a record's list or map field) is refused before it is written
when it takes far more than its cap. A run that exceeds them is stopped; the script cannot catch that. `fail unavailable("…")` says a provider cannot be
reached (the shop tries later), `fail refused("…")` is an answer to show whoever asked (from a courier's
`create_shipment`, the sure word that it did not book the shipment: the shop lets its items go; any other
failure there leaves the shipment unanswered, its items held until staff checked with the courier), any other failure is
a problem the shop logs. The extension stays enabled: Home and the Extensions screen say which function failed,
its runs there say why, and the shop writes to the owner, at most once a day for each extension (a failure
inside the extension's own tests is in the tests' report alone). Over all its runs, an extension sends at most 50 emails, makes 500
HTTP calls and pushes 10 000 jobs an hour; past that, or past a route's limit for its caller, the run
stops as unavailable, the script cannot catch it either, and it is not a failure of the
extension. Amounts a run answers the shop with (a rate, a fee, an
adjustment) are in the currency it was asked in: money in another is an error, never taken as this one.

Routes are counted as the shop's own are (design 74). Signed-in callers are not counted, and a public read
only from its first call that writes, mails, calls out or pushes a job, when it is counted as a public
write is and over the limit answered 429. Otherwise reads are not counted: a
customer, a manager, an admin screen's `window.orillacart.api()` and an app with a key or token call as
often as they need. Stopping a flood is the site's firewall's or CDN's work, before PHP starts; what a
route runs is bounded by the run's budget above. A `public` route that changes something (POST, PUT,
PATCH, DELETE) is counted per caller, as the shop's own forms are, against what a firewall cannot tell
from use: codes tried one after another, the extension's hourly email and HTTP allowance spent by one
visitor. All of an extension's such routes together take 1 200 per caller in 10 minutes, two a second,
as many as a payment provider's webhooks may send, so services posting to a route are not turned away.
A route sets its own with `limit: 20` (in 10 minutes, counted for it alone; for a route that checks a
code) or `limit: none`. A caller is its account when signed in, else its IP address (an IPv6 /64). One
over is answered 429 `orillacart_too_many_requests`, with `retry_after` and the `Retry-After` header
saying the seconds until the window ends, and the handler does not run. A public route's body also
passes the site's human check (a captcha add-on may refuse it) and loses the field
`orillacart_website`. A site changes the limits with the filter `orillacart_rate_limits` (the guards
`addon:extension_public`, and `addon:extension_route` for every route's own), raising or lowering them but
never switching them off.

A public GET route that declares `cache: 300` (seconds, up to 3 600) answers a visitor from what an
earlier visitor got: kept by its path, parameters and query (in any order), the language and currency
shown, the extension's build and settings, and the shop's search index, so a product whose price, stock
or text changes is answered anew. Only answers that went well (200) are kept, and a signed-in caller's
are never, as they may be theirs alone; the header `X-Addon-Cache` says `hit` or `miss`. A landing
page's filters then cost the shop once per choice, not once per visitor.

## Declarations
- `extension "id" { name, version, language, description, needs: { orders: read, customers: [read, create], products: [read, write], email: send, http: ["host"], assets: serve } }`: what the extension is and what it asks for; language is the version of the script language it was written for (1): a shop that reads an older one refuses it
- `settings { key: text|secret|boolean|number|choice { label, required, help, of } }`: the settings a manager fills in; read with settings.get(key)
- `payment_gateway "id" { name, description; headers: ["x-acme-signature"]; answers: "OK"; settings {…}; fn start(session, settings); fn not_ready(settings, currency, decimals); fn reference(back); fn returned(reference, back, settings); fn notified(notification, settings); fn check(reference, transaction_id, settings); fn refund(request, settings) }`: a payment provider; description is a note for whoever reads the script, shown nowhere
- `shipping_method "id" { name, description; settings {…}; fn quote(shipment, settings); fn is_ready(settings); fn pickup_points(query, settings); fn create_shipment(request, settings); fn label(number, settings); fn cancel_shipment(number, settings); fn track(number, settings) }`: a shipping provider; description is a note for whoever reads the script, shown nowhere
- `cart_rule "id" { fn check(cart) }`: refusals of a cart, with cart.refuse() and cart.refuse_line()
- `order_fee "id" { fn fee(query) }`: a fee on the order, with fee.of()
- `price_adjuster "id" { fn adjust(query) }`: a product's price for a shopper
- `order_adjuster "id" { fn adjust(query), fn take(order) }`: amounts added to or taken off an order, with price.adjustment()
- `checkout_field "id" { label, kind, section, required, choices, help, longest; fn check(answer, context) }`: a field at checkout
- `order_action "id" { label; fn available(order); fn run(order) }`: a button on an order
- `order_column "id" { label; fn value(order) }, product_column "id" { label; fn value(item) }`: columns of the exports
- `order_filter "id" { label; fn find(text) }, product_filter "id" { label; fn find(text) }`: filters of the lists, marked with shop.orders.mark() / shop.products.mark(), and searches
- `home "id" { fn tiles(); fn needs_you() }`: tiles and lines on the Home screen, with home.tile() and home.line()
- `assistant_tool "name" { title, description, input, read_only, risk, right; fn run(arguments, call) }`: a tool of the assistant, offered to whoever holds its right (as a route's): a full manager when it names none
- `product_block "id" { title, description, beside: { "product-price": "after" }, template, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html"; fn render(product, settings) }`: a block for product pages: render answers its HTML, which is cleaned, or with a template the template's data; with assets it shows in a sandboxed frame of its own (as a slot's)
- `site_block "id" { title, description, settings: { key: text|number|boolean|choice|image|link|color|product|category|rich_text|list { label, help, of, fields } }, inner: true, editor: "file.js", beside: { "cart-totals": "after" }, template, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html"; fn render(settings, context) }`: a block for anywhere on the site (the editor and the Site Editor), its settings filled by the owner in the block's sidebar, its HTML cleaned (design 73): image { id, url, alt, width, height }, link an address, color "#rrggbb", product and category ids, rich_text cleaned as a post, list a list of maps of its fields; context { post_id, preview, content }: with inner: true, context.content marks where the blocks the owner places inside go; editor a script of its own editing the settings in a sandboxed frame of the sidebar, as an admin page's (orillacart.block.get() / set({ … })); with a template, render answers its data, and with assets (not with inner) the block shows in a sandboxed frame of its own (as a slot's)
- `pattern "id" { title, description, categories, file: "patterns/x.html" }`: a layout of blocks the editor offers to insert (design 73), the package's file its block markup, cleaned of anything that runs; one whose blocks' attributes hold HTML is left out
- `email_part "id" { title, description, about: "order"|"customer"|"product" or a list; fn pieces(email) }`: something the extension says in the shop's emails about these, which the owner places in each (design 91): pieces answers a list of maps, each a piece the shop writes in the owner's look, up to 30: { type: "text"|"heading", text, align, color, background, size, level }, { type: "list", items, numbered }, { type: "button", text, url, link, align }, { type: "picture", image (its id) or src (its address), alt, width, align, url }, { type: "columns", columns: [[…], […]], widths }, { type: "line" }, { type: "space", height }; [] for nothing. A text takes <strong>, <em>, <u>, <s>, <br> and links: escape what a person typed. email is { kind, order, customer, product, for_shop, preview }, the number or id of what it is about, null for the others; about "customer" needs customers: read. Links and pictures are the site's own, or of the hosts under needs: { embed }. It only reads, and one that fails is left out of the email
- `email "id" { title, values: { first_name: "First name" }, places: { gift: "The gift" }, samples: { first_name: "Ada" }, subject, pieces: […] }`: an email of the extension's own, sent with shop.email.send_own and laid out by the owner beside the shop's (Shop → Settings → Emails): the subject and the pieces it starts with name its values, as {first_name}, and its buttons lead to its places (to: "gift") or to an address; pieces are written down, each as an email_part's, and all its words are translated; {site_name} and to: "shop" are always there
- `event "name" { says: "A customer has 100 points", values: { customer: customer, points: number } }`: something the extension tells the shop's add-ons and the other extensions happened, with events.announce(name, values): says is what an owner picks it by; values are what it gives, each its name and its kind (customer, order or product: its id or number; number, text or boolean). Anyone may hear it: ids, never a name or an email. Another extension hears it with `on addon_x_<extension>_<name>`
- `mailing_list "id" { name; fn subscribe(subscriber); fn unsubscribe(email); fn forget(email) }`: a list the newsletter signs up to
- `route METHOD "/path/{param}" { who: public|server|account|manager, right, tool: true|false|"name", title, description, input, risk, limit: n|none, cache: seconds, headers: ["x-acme-signature"] } fn(request)`: a REST route under /orillacart/v1/addons/x/<extension>/, answering a map or respond.json(), respond.redirect(), respond.error(), respond.html(); who: manager (the default) is for a full shop manager, or with right: for the staff who hold that right, one of orders, view_orders, refunds, customers, view_customers, catalog, view_catalog, marketing, view_marketing, view_reports, settings, view_settings, extensions, view_extensions (changing includes looking; a wrong word leaves the route a full manager's); a browser sends the REST nonce on anything but GET, an app its key or token; a public route that changes something counts each caller (1200 in 10 minutes for all the extension's, or its own limit: n, or limit: none), reads and signed-in callers are not counted; a public GET with cache: seconds (up to 3600) answers a visitor from what an earlier one got, kept by path, query, language and currency, anew when a product changes
- `page "/path" { template, title, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html" } fn(request)`: a storefront page of the extension's own, with a URL of the site's, rendered by the shop's Extension page block: place the block on a WordPress page (the editor, or the assistant's create_landing_page then publish_page with the content <!-- wp:orillacart/extension-page {"extension":"<id>","path":"/path"} /-->); the handler's map is the template's data; with assets it shows in a sandboxed frame of its own (as a slot's), titled as declared
- `admin_page "/path" { title, template, right, assets: ["screen.js", "screen.css"] } fn(request)`: a screen of the extension's own in the Shop menu of wp-admin (design 60), for the full shop manager, or for whoever holds the staff right it names (right: view_orders, as a route's): the entry is titled as declared and placed after the shop's groups, before System; the handler's map is the template's data; the screen shows in a sandboxed frame of its own (design 83): the stylesheets it names under assets (with assets: serve) load there, and its scripts run in a worker with a document that begins as the template and is drawn as it changes (React and Preact too; forms, canvas and dialog allowed, no script, meta or on… attributes, an iframe only of a site named in needs: { embed: ["its.host"] }); they have no cookies, no nonce and no network, and reach out through orillacart: api(method, "/addons/x/<extension>/…", body) for the extension's own routes only, notice(text, tone), navigate(url) to a screen of the Shop menu (admin.php?page=orillacart-…) or to the shop's products in the admin (their list, a new one, the editor of one) and to no other address of the admin, media({ type, multiple }), measure(element), canvas(element) for an OffscreenCanvas; a form's submit event sends nothing by itself: read new FormData(form) and call api()
- `slot "product_after_details" { template, assets: ["app.js", "app.css"], theme: false, height: 300, meanwhile: "plain.html" } fn(context)`: a template printed in a storefront slot, as HTML of the page; with assets (and assets: serve) it shows in a sandboxed frame of its own instead (design 83), its scripts in a worker as an admin page's, with forms, canvas and any CSS, wearing the theme (its styles, fonts, and --oc-theme-text, -background, -link, -button… as variables) unless theme: false; height: the pixels it takes until it shows; meanwhile: a template of plain HTML, cleaned as the page is, that stands there until its scripts ran, which search engines read too; an ordinary <iframe>, <img> or <video> of another site shows there (a map, a video) when needs: { embed: ["its.host"] } names the host; there orillacart has api() for the extension's own routes as the shopper, cart.add({ product_id, quantity, option_ids, bundle_choices }) → { ok, items } or { ok: false, message, violations }, cart.open() (the theme's cart drawer, false when it has none), navigate(page of the site), notice(text, tone), page { product, category }, measure() and canvas(); cart.add, cart.open and navigate only within five seconds of a click or a key in the frame; an event "orillacart:cart-changed" on its window when the cart changed; on the checkout (needs: { checkout: show }) it shows under the extension's name, shows no other site, fills the cart only with needs: { cart: change }, and never stands before the order button or next to the payment; no frame shows in the account, on a receipt or in an email
- `object "type" { fields: { name: kind { options } }, index: [field, …] }`: a kind of record of the extension's: objects.<type>.create/find/update/delete/query/page/count/upsert/increment/update_where/delete_where; a query filters on indexed fields, reference fields, id, created_at and updated_at with = != < <= > >= in, not in, and null
- `fields on product|order|customer { name: kind { label, help, required, default, of, readonly, filter, column, shared } }`: fields the extension adds to the shop's records: fields.get/set/of; edited in the "Extensions" section of the record's screen and shown in its REST view under extensions.<id>, in templates under ext.<id>.product|order|customer; a column of the export unless column: false; a product field with filter: true a facet of the search index, named by its label; with shared: true other add-ons may read it, such as to group customers by it (not a list, a map or a record), and record_fields_changed tells of each change
- `on order_placed fn(event)`: a handler run in the background after one of the shop's events
- `personal_data fn(person)`: what the extension keeps of a person besides the records and fields that name the customer or an order of theirs, for the export of their data under a privacy request; `on person_erased` is its counterpart for erasing
- `job "name" fn(payload)`: a handler run in the background by jobs.push(name, payload, { at, key }), which answers an id jobs.cancel(id) takes back
- `every "hourly|twicedaily|daily|weekly" fn()`: a handler run on a schedule
- `fn name(args) { … }`: a function of the extension's own, callable from its other functions and the console
- `test "name" { example: "two-parcels", http: { "POST https://…": { status, json } }, now: "2026-11-07 10:00", settings: { key: value }, shop: { "shop.customers.find": { … }, 'shop.products.find(7)': null } } fn() { … assert … }`: a test of the extension's own: run in the situation of its file examples/two-parcels.json when it names one, with what it writes itself over it; http answered from the map, time standing at now, the settings given, the reads named in shop answered from it (shop.*, objects.<type>.find|query|count, fields.get|of: any call, or a call of the JSON arguments; amounts as money("9.00"); writes stay the test's own), jobs recorded, records rolled back

The shop's blocks a block may name in `beside`: `cart-actions`, `cart-coupons`, `cart-cross-sells`, `cart-items`, `cart-notices`, `cart-totals`, `checkout-account`, `checkout-billing-address`, `checkout-business`, `checkout-contact`, `checkout-coupons`, `checkout-form`, `checkout-gift-cards`, `checkout-items`, `checkout-note`, `checkout-payment`, `checkout-place-order`, `checkout-questions`, `checkout-shipping`, `checkout-shipping-address`, `checkout-terms`, `checkout-totals`, `order-addresses`, `order-again`, `order-answers`, `order-delivery`, `order-downloads`, `order-facts`, `order-items`, `order-messages`, `order-notices`, `order-pay-now`, `order-returns`, `order-thanks`, `order-totals`, `product-back-in-stock`, `product-choices`, `product-contents`, `product-downloads`, `product-excerpt`, `product-gallery`, `product-image`, `product-personalisation`, `product-price`, `product-promotions`, `product-quantity`, `product-rating`, `product-reviews`, `product-share`, `product-sku`, `product-specifications`, `product-stock`, `product-title`, `product-wishlist`.

## In a frame

The script of a frame of the extension's draws with `document`, and of what it drew only this reaches the page. Any other method is an error, and any other property says nothing to the page.

- Methods: `focus`, `blur`, `click`, `scrollIntoView`, `scrollTo`, `setPointerCapture`, `releasePointerCapture`, `select (input, textarea)`, `setSelectionRange (input, textarea)`, `setCustomValidity (input, textarea, select)`, `reportValidity (input, textarea, select, form)`, `reset (form)`, `show (dialog)`, `showModal (dialog)`, `close (dialog)`, `showPopover`, `hidePopover`, `play (audio, video)`, `pause (audio, video)`, `load (audio, video)`. `scrollTo` takes `{ left, top }`; there is no `scrollBy`.
- Properties set: `value (input, textarea, select)`, `checked (input)`, `indeterminate (input)`, `selected (option)`, `scrollTop`, `scrollLeft`, `currentTime (audio, video)`, `volume (audio, video)`, `playbackRate (audio, video)`, `muted (audio, video)`, besides text, attributes, classes and styles.
- Events: `click`, `dblclick`, `auxclick`, `contextmenu`, `mousedown`, `mouseup`, `mousemove`, `mouseover`, `mouseout`, `mouseenter`, `mouseleave`, `pointerdown`, `pointerup`, `pointermove`, `pointerover`, `pointerout`, `pointerenter`, `pointerleave`, `pointercancel`, `gotpointercapture`, `lostpointercapture`, `touchstart`, `touchend`, `touchmove`, `touchcancel`, `wheel`, `keydown`, `keyup`, `keypress`, `focus`, `blur`, `focusin`, `focusout`, `input`, `beforeinput`, `change`, `invalid`, `reset`, `submit`, `select`, `compositionstart`, `compositionupdate`, `compositionend`, `copy`, `cut`, `paste`, `dragenter`, `dragover`, `dragleave`, `drop`, `load`, `error`, `scroll`, `scrollend`, `resize`, `toggle`, `beforetoggle`, `close`, `cancel`, `transitionstart`, `transitionend`, `transitionrun`, `transitioncancel`, `animationstart`, `animationend`, `animationiteration`, `animationcancel`, `play`, `playing`, `pause`, `ended`, `timeupdate`, `volumechange`, `loadedmetadata`, `loadeddata`, `canplay`, `canplaythrough`, `durationchange`, `seeking`, `seeked`, `waiting`, `ratechange`.
- `getBoundingClientRect()`, `offsetWidth` and the like answer as of the last event: for what was drawn since, ask `await orillacart.measure(element)`.

## Functions

Every call out of a script is one of these; `[needs …]` is the permission it takes.


### Without a namespace

- __("words"): the words in the language shown, as the extension's translations or the shop's give them; written as a string, values put in after (|replace)
- _n("one", "many", count): the form the count takes in the language shown
- _nx("one", "many", count, "context"): as _n(), with a context
- _x("words", "context"): as __(), told apart from the same words meaning something else by the context
- debug(value): marks the value in a debugger's recording (design 71) and answers it; does nothing in a run not recorded, so it may stay in
- error(message, data?): the error value of a problem to log
- in_language("de_DE", fn() { … }): what the function answers, its words (__ and the others) in that language, such as an order's for an email to its customer; words not translated into it stay as written
- keys(map): its keys as a list
- language(): the locale words are shown in, as "de_DE"
- len(value): how many items a list or map has, or characters a string
- max(a, b, …) or max(list): the greatest
- min(a, b, …) or min(list): the least
- money(amount, currency?): a money value from a number or a decimal string, exact to four decimals (a number with more is rounded half away from zero), in the currency given ("USD"); amounts the host gives with a currency are in it. Amounts in two currencies are never added, subtracted, compared or divided: amount.currency says which it is
- num(value): the number a text says ("3", "2.5", "1e3"), or the amount of money as a number; a text is no number in arithmetic until num() makes it one
- refused(message, data?): the error value of an answer to show whoever asked
- str(value): the value as text
- unavailable(message, data?): the error value of a provider that cannot be reached; the shop tries again later
- values(map): its values as a list
- view("card.html", data?): one of the extension's templates rendered with the data, as HTML another template prints as it stands

### base64

- base64.decode(text): what base64 text (either kind) holds; text that is not base64 is an error
- base64.encode(text, for_urls?): the text in base64, as HTTP Basic sign-in and many providers take it; for_urls true writes the URL-safe kind (- and _, no =)

### cache

- cache.forget(key): drops the value kept under the key
- cache.get(key): the value kept under the key, or null when nothing is or it expired
- cache.remember(key, seconds, fn() { … }): the value kept under the key; when there is none, what the function gives, kept for so many seconds (null is not kept)
- cache.set(key, value, seconds): keeps the value (64 KB at most as JSON; money stays money) for up to so many seconds (30 days at most); a value kept is the extension's own, every run reads it; what a run that only reads keeps, only such runs read; an extension keeps at most 1000 values and 8 MB at a time, and past that a new one takes the place of those that end soonest

### cart

- cart.refuse(message): the cart cannot be ordered as it is; the message says why
- cart.refuse_line(line_id, message): one line cannot be ordered as it is

### crypto

- crypto.equals(expected, given): whether two strings are the same, in a time that tells nothing of where they differ: compare signatures with it, never with ==
- crypto.hash("sha256", data, "hex"?): the digest of the data (sha256, sha384, sha512, or sha1 and md5 where a provider signs with them), written as hex or base64
- crypto.hmac("sha256", data, key, "hex"?): the HMAC of the data with the key (sha256, sha384 or sha512), written as hex or base64
- crypto.random(bytes?, "hex"?): that many random bytes (16 when not said, at most 256), written as hex or base64: a nonce, a state to check on return
- crypto.sign("rsa-sha256", data, private_key, "base64"?): the signature of the data with an RSA private key in PEM (rsa-sha256, rsa-sha384 or rsa-sha512; PKCS #1 v1.5), written as base64 or hex
- crypto.uuid(): a new random UUID (version 4), as a provider's idempotency key takes one
- crypto.verify("rsa-sha256", data, signature, public_key, "base64"?): whether the signature of the data is the RSA key's, given as a public key or a certificate in PEM; the certificate's dates and issuer are not looked at. What is no signature is false, a key that is none an error

### events

- events.announce(name, { value: … }?): tells the shop's add-ons and extensions that the event the extension declares by this name happened, with the values it declares; one left out is null. Heard once what the run saved is kept, in the background; 10 000 an hour

### fee

- fee.of(label, amount, taxable?, tax_group_id?, as_line?): a fee added to the order

### fields

- fields.get(kind, id, field): the extension's field on a product, order or customer
- fields.increment(kind, id, field, by?): adds to a number field of the extension's on a product, order or customer (1 when not said, -1 to take away; one not set counts from 0), at once for every run: two adding together both count; answers what it is now
- fields.of(kind, id): every field of the extension's on the record
- fields.set(kind, id, field, value): writes the extension's field on a product, order or customer; null clears it

### home

- home.line(text, url?, tone?): something that waits, on the Home screen, after "Extension", the extension's name and id; tone attention, warning or info
- home.tile(label, value, detail?, url?): a figure on the Home screen, its label after "Extension", the extension's name and id; url a Shop page ("orders?status=processing"), an admin page, a path or an http(s) URL of the site

### html

- html.clean(html): the HTML with what a page may not hold taken out (scripts, styles, frames, handlers), to print in a template as it stands
- html.escape(text): the text safe inside HTML

### http

- http.delete(url, { query?, json?, body?, form?, headers?, timeout? }): a DELETE to a declared host; query a map added to the address, encoded; answers { status, headers, body, json, truncated } (the body cut at 1 MB says truncated: true, with no json); headers of one line each [needs http]
- http.get(url, { query?, json?, body?, form?, headers?, timeout? }): a GET to a declared host; query a map added to the address, encoded; answers { status, headers, body, json, truncated } (the body cut at 1 MB says truncated: true, with no json); headers of one line each [needs http]
- http.patch(url, { query?, json?, body?, form?, headers?, timeout? }): a PATCH to a declared host; query a map added to the address, encoded; answers { status, headers, body, json, truncated } (the body cut at 1 MB says truncated: true, with no json); headers of one line each [needs http]
- http.post(url, { query?, json?, body?, form?, headers?, timeout? }): a POST to a declared host; query a map added to the address, encoded; answers { status, headers, body, json, truncated } (the body cut at 1 MB says truncated: true, with no json); headers of one line each [needs http]
- http.put(url, { query?, json?, body?, form?, headers?, timeout? }): a PUT to a declared host; query a map added to the address, encoded; answers { status, headers, body, json, truncated } (the body cut at 1 MB says truncated: true, with no json); headers of one line each [needs http]

### jobs

- jobs.cancel(id): takes back the job jobs.push gave this id, unless it runs now; whether it was waiting
- jobs.forget(name, { key: value }): takes back every job of that name whose payload has these values, waiting or failed, as when the person in them is erased; how many
- jobs.push(name, payload?, { at?, key? }): runs the extension's job of that name later, in the background, with the payload (at most 64 KB as JSON; money stays money); not before `at` (a moment within 90 days, in the shop's timezone unless it names one; a text alone is `at`); one job per `key` while it waits, pushed again it takes the newer payload. Gives the job's id, for jobs.cancel

### json

- json.parse(text): the value the JSON text holds; {} is an empty map, whole numbers too large for a number are strings
- json.text(value): the value as JSON; {} an object

### log

- log.error(message, data?): a line in the run's record, with the data as JSON (500 characters at most, a value too long to show named instead; a run keeps 20 lines of log.info and 20 of log.warn and log.error); also in the shop's log, where the shop manager sees problems
- log.info(message, data?): a line in the run's record, with the data as JSON (500 characters at most, a value too long to show named instead; a run keeps 20 lines of log.info and 20 of log.warn and log.error)
- log.warn(message, data?): a line in the run's record, with the data as JSON (500 characters at most, a value too long to show named instead; a run keeps 20 lines of log.info and 20 of log.warn and log.error); also in the shop's log, where the shop manager sees problems

### objects

- objects.<type>.count({ where }): how many match
- objects.<type>.create(data): a new record of the declared kind; answers it with its id
- objects.<type>.delete(id): removes the record; whether there was one
- objects.<type>.delete_where(where): removes the records that match, at most 200 at a time; how many it removed (200: there may be more)
- objects.<type>.find(id): the record, or null
- objects.<type>.increment(id, field, by?): adds to a number field (1 when not said, -1 to take away), at once for every run: two adding together both count; answers the record, or null
- objects.<type>.page(query): as query, with where the next page starts: { records, next, has_more }; give `after: page.next` for the next
- objects.<type>.query({ where, order_by, limit, after }): the records that match (at most 200). where filters on indexed fields, references, id, created_at and updated_at: { state: "open", "priority >": 2, "state in": ["open", "new"], closed_at: null }; order_by a field, "-" before it for the other way
- objects.<type>.update(id, data): changes the fields given; answers the record, or null
- objects.<type>.update_where(where, data): changes the fields given on the records that match, at most 200 at a time; how many it changed
- objects.<type>.upsert(field, data): changes the record whose indexed field has the data's value, the oldest of several, or makes one; two runs at once make one; answers it

### payment

- payment.cancelled(reference): the customer gave up
- payment.completed(reference, transaction_id, amount?, currency?): the payment is made
- payment.disputed(reference, reason, transaction_id?): the customer disputes it with the provider
- payment.failed(reference, transaction_id?): the payment failed
- payment.held(reference, transaction_id?): the provider holds it for review
- payment.offline(): the order is placed and paid outside the shop (a transfer)
- payment.pending(reference): nothing is known yet; the shop asks again later
- payment.post(url, { field: value, … }, reference): send the customer to a provider that wants a form posted from their browser, over https to a host declared under needs.http; the fields go in the order written, as text; the reference names the payment from then on
- payment.redirect(url, reference): send the customer to the provider, over https to a host declared under needs.http; the reference names the payment from then on
- payment.refund_done(reference): the refund is made
- payment.refund_pending(reference): the provider will refund; the shop checks later
- payment.refunded(reference, refund_id, amount, currency?, transaction_id?, request?): the provider refunded this much

### price

- price.adjustment(label, amount, line?, reason?): an amount taken off (negative) or added to the order or one of its lines
- price.text(amount): the money written as the shop writes prices ("$4.90"), in its own currency, never converted; for a sentence a template prints (a template prints money so by itself)

### regex

- regex.find(text, "/pattern/flags"): the first match, as { text, at, groups, named }, or null
- regex.find_all(text, "/pattern/flags"): every match, as regex.find gives one (the first 1000)
- regex.replace(text, "/pattern/flags", with): every match replaced: with a text ($1, ${2} for groups), or fn(match) { … } given { text, groups, named }
- regex.split(text, "/pattern/flags"): the pieces between the matches (at most 1000)

### respond

- respond.error(status, message): refuse the request with a status of 400 to 599 and a message
- respond.html(template, data?, status?): one of the extension's templates rendered with the data; a route answers it as JSON { html }
- respond.json(data, status?): the data as JSON
- respond.redirect(url, status?): send a visitor (301, 302, 303, 307 or 308; 302 when not said) to a path or address of the site, or to a host the extension declared under needs.http; a signed-in caller gets 409

### settings

- settings.get(key): the value of one of the extension's settings, as the manager saved it (or settings.set in this run); null when none
- settings.set(key, value): saves one of the extension's declared settings, as a manager would (a renewed token, a date it last synchronised); null clears it; settings.get gives the new value at once

### shipping

- shipping.booked(number, tracking_url?, parcels?): the shipment the courier booked; its link is of the site, or of a host declared in needs.http or needs.embed
- shipping.label(content, mime_type?): the label file's bytes
- shipping.pickup_point(id, name, address, hours?): an office or locker the customer may choose
- shipping.rate(code, name, price, delivery_days?, to_pickup_point?): one way to ship, offered at checkout
- shipping.tracking(status, description?): where a shipment is: booked, on_the_way, delivered or returned

### shop

- shop.attributes.save_set({ id, name, attributes: [{ name, options, required }], active }): makes an attribute set (no id) or replaces one's attributes, keeping the ids of those named alike [needs products:write; in tests: none]
- shop.attributes.sets({ limit, page }): the attribute sets by name, each { id, name, active, attributes: [{ id, name, required, options: [{ id, name }] }] }; with no map all of them as a list (a run without room for them all stops: read pages), else a page: { sets, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 end); a query more for every five sets [needs products:read]
- shop.brands.list({ limit, page }): the product brands, as shop.categories.list gives the categories: each { id, name, parent_id, path, products }, all of them as a list, or with a map a page: { brands, next } [needs products:read]
- shop.cart.add({ product_id, quantity, option_ids, bundle_choices }): puts a product in the cart at the shop's price, as its button does, and answers the cart as show() does; what the shop refuses (sold out, a cart rule, a product with questions of its own) fails with the words for the shopper. The page draws its cart anew by itself [needs cart:change]
- shop.cart.change(line_id, quantity): how many of a line the shopper has from now on, 0 to take it out; answers the cart, and refuses as add() does [needs cart:change]
- shop.cart.remove(line_id): takes a line out of the cart; answers the cart [needs cart:change]
- shop.cart.show(): the cart of the shopper whose page calls the route: { items, subtotal, currency, orderable, lines[{ id, type (product | given | add_on), product_id, variation_id, sku, name, quantity, unit_price, total, changeable, removable, problem }] }. shop.cart works in a route that is no GET, called by orillacart.api() or the shop's own script; show() also in a slot of the cart or the checkout [needs cart:change]
- shop.catalog.list({ words, category_id, tag_id, brand_ids, filters: { key: [values] }, price_min, price_max, in_stock, featured, on_sale, sort, page, per_page, facets, cards }): a page of the products shoppers find, as the shop's own listing finds them, only what is on sale, in the shopper's language and currency, priced as shown to them: { products: [{ id, name, type ("physical" or "virtual"), url, image { url, alt, width, height } or null, price, regular_price, highest_price (each text for money(), or null), with_tax, for_sale, in_stock, on_backorder, featured }], total, page, pages, per_page, facets: [{ key, label, values: [{ value, label, count, chosen }] }] (with facets: true), price_range { low, high }, cards (the shop's cards as HTML, with cards: true), sorts }; per_page up to 24, sort relevance (with words), order, newest, name, price_asc or price_desc
- shop.categories.ensure("Lighting > Desk lamps"): the category's id, made with its parents where missing [needs products:write; in tests: none]
- shop.categories.list({ limit, page }): the product categories, each { id, name, parent_id, path, products }; with no map all of them as a list, by path (a run without room for them all stops: read pages), else a page of them, oldest first: { categories, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 end) [needs products:read]
- shop.coupons.create({ discount: percent|order_amount|item_amount|free_shipping, amount, prefix, description, ends_at, uses, min_subtotal, product_ids, category_ids, exclude_sale_items, combines, first_order_only, group_ids }): makes a coupon and answers { id, code }; the shop makes the code, one nobody can guess, after the prefix; it is for one order unless uses says how many (null: any number). 500 an hour [needs coupons:make]
- shop.coupons.withdraw(id): takes back a coupon the extension made, whose code no longer works; false for none of its own [needs coupons:make]
- shop.customers.create({ email, first_name, last_name, billing, shipping_address, test }): makes the customer's account as the shop does by hand, no email sent, and answers the customer map; billing and shipping_address are optional addresses ({ first_name, last_name, street, city, postcode, country, state, phone }), saved as the ones checkout starts from. In a test it is a test customer and needs no permission in the test's body [needs customers:create; in tests: none]
- shop.customers.fill_group(group_id, customer_ids): the group has these customers and no others from now on, at most 10000; an empty list empties it, and an id that is no customer's is left out. In a test nothing changes [needs customers:group]
- shop.customers.find(customer_id): the customer ({ id, email, first_name, last_name, registered_at, billing, shipping_address, group_ids, orders, addresses_from_order, test }), or null; where the account keeps no address, billing and shipping_address are their latest order's and addresses_from_order its number (else null) [needs customers:read]
- shop.customers.groups(): the shop's customer groups by name, [{ id, name }]. A test has none, unless its shop map says so [needs customers:read]
- shop.customers.groups_pricing(customer_id, product_id): the ids of the customer's groups that have a price rule of their own for the product now; say so to the customer where your extension filled the group. A test has none, unless its shop map says so [needs customers:read]
- shop.customers.join(customer_id, group_id): puts the customer in the group, whose prices are theirs from now on; one who is in it stays. In a test nothing changes [needs customers:group]
- shop.customers.leave(customer_id, group_id): takes the customer out of the group; one who is not in it is left as they are. In a test nothing changes [needs customers:group]
- shop.customers.search({ email, words, limit, page }): the shop's customers with that email (the whole address, any case), or with the words in their email or name, newest first: { customers, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 found end; a page can hold fewer than the limit and not be the last); a query more for every five found [needs customers:read]
- shop.email.send(to, subject, html, reply_to?, language?): an email in the shop's layout, from its address, in the reader's language ("de_DE", as an order's language) or the site's; write the subject and the body in it with in_language(); true when the mail system took it [needs email:send]
- shop.email.send_own(name, to, { value: text }, reply_to?, language?): the extension's email of that name (email "name" { … }) as the owner laid it out, with what its values say, as plain text, and where its places lead; one left out says nothing, and the text that names only it is left out; true when the mail system took it [needs email:send]
- shop.email.shop_address(): where the shop's own emails go, such as the one about a new order, for what the extension has to tell the owner. In a test it is shop@example.com, unless its shop map says otherwise [needs email:send]
- shop.makers.list(): who makes the shop's products and who answers for them in the EU, by name, each { id, name, address, country, contact, responsible_id, in_eu }: the ids of a product's safety.maker_id and safety.responsible_id. The owner adds them under Products > Makers [needs products:read]
- shop.newsletter.find(id): the sign-up of an event's subscriber ({ id, email, first_name, last_name, customer_id, subscribed, signed_up_at }), or null once it was erased [needs newsletter:read]
- shop.newsletter.is_subscribed(email): whether the address is on the shop's newsletter now: signed up, confirmed where the shop asks for it, and not left. Ask right before each email that needs their consent. In a test nobody is, unless its shop map says so [needs newsletter:read]
- shop.orders.create({ email, customer_id, billing, shipping_address, items: [{ product_id, quantity, option_ids, unit_price }], shipping_option, payment, paid, note, fields, email_customer, test }): places the order as the shop does by hand, and answers the order map; email_customer true sends the customer the shop's order email (needs email: send, counts as one of the run's emails), test true makes it a test order, never emailed, invoiced or counted; an order whose items all download or are services takes no shipping_option. In a test it is a test order, never emailed, and needs no permission in the test's body [needs orders:create; in tests: none]
- shop.orders.find(number): the order, or null [needs orders:read]
- shop.orders.is_marked(number, filter_id): whether the order is under the filter [needs orders:read]
- shop.orders.mark(number, filter_id): puts the order under the extension's order filter; false when there is no such order [needs orders:write]
- shop.orders.quote({ …as shop.orders.create }): what the order would cost and how it could ship and be paid, nothing placed: { needs_shipping, shipping_options: [{ id, carrier, name, price, tax, total, to_pickup_point }], shipping_option, payments, subtotal, shipping, tax, total, currency } [needs orders:read]
- shop.orders.search({ status, text, customer_id, placed_from, placed_before, paid, test, limit, before }): the orders found, newest first: { orders, next }; status one or a list (processing, completed…), text a number or part of an email, name, address or SKU, paid unpaid|paid|partly_refunded|refunded, test true for test orders only (false, none of them, when not said); limit 20, at most 100; give `before: next` for the next page; a query more for every five found [needs orders:read]
- shop.orders.unmark(number, filter_id): takes the order out of the filter [needs orders:write]
- shop.products.add_variation(product_id, { options: { Colour: "Red" }, price, sku, sale_price, stock, barcode, part_number }): a variation of the options the product offers; price is the product's when left out. In a test's body it needs no permission for a product the test made [needs products:write; in tests: none]
- shop.products.change(product_id, { …as create }): changes what the map gives; attributes replace the product's own, keeping the ids of those named alike [needs products:write; in tests: none]
- shop.products.change_variation(product_id, variation_id, { price, sku, sale_price, stock, barcode, part_number }) [needs products:write; in tests: none]
- shop.products.create({ name, price, type, sku, sale_price, description, short_description, categories: ["A > B"], tags, stock, stockrooms: { id: level }, stock_mode: tracked|always_available|unavailable, weight, featured, attributes: [{ name, options, required }], attribute_set_ids, maker_id, responsible_id, safety_exemption, safety_warnings, barcode, part_number, no_barcode, customs_code, origin_country, customs_description }): makes a draft product, as an import row would, and answers the product map; shop.products.publish puts it on sale. In a test's body it needs no permission [needs products:write; in tests: none]
- shop.products.find(product_id): the product as shoppers see it now ({ id, name, type, sku, price, regular_price, for_sale, available, on_backorder, variations[{ id, label, sku, price, regular_price, for_sale, available, barcode, part_number }], published, attributes[{ id, name, options }], barcode, part_number, customs: { code, origin_country, description, no_barcode } }), or null [needs products:read]
- shop.products.is_marked(product_id, filter_id): whether the product is under the filter [needs products:read]
- shop.products.mark(product_id, filter_id): puts the product under the extension's product filter [needs products:write]
- shop.products.publish(product_id): puts the product on sale; shoppers see it. In a test's body it needs no permission for a product the test made [needs products:publish; in tests: none]
- shop.products.search({ sku, words, category_id, limit, page }): products by SKU, name or category, drafts too, newest first: { products, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 found end; a page can hold fewer than the limit and not be the last); a query more for every five found [needs products:read]
- shop.products.trash(product_id): moves it to the trash; placed orders keep it [needs products:publish; in tests: none]
- shop.products.unmark(product_id, filter_id): takes the product out of the filter [needs products:write]
- shop.products.unpublish(product_id): takes it back to a draft [needs products:publish; in tests: none]

### time

- time.add(moment, "30 days"): the moment later by that much ("-2 hours" earlier); a month or a year later ends on the month's last day when the day is not in it ("2026-01-31" and "1 month" is "2026-02-28")
- time.diff(from, to): the seconds between
- time.format(moment, "d.m.Y"): the moment written with PHP's date format
- time.now(): this moment, as "2026-11-07T09:30:00+02:00"
- time.parse(text): a date or moment written any usual way, as time.now() writes it; one without a zone is the shop's
- time.today(): the day, as "2026-11-07"

### url

- url.decode(text): the text an address part holds, its %xx decoded
- url.encode(text): the text safe in a part of an address: a space as %20, & and + escaped
- url.query({ key: value, … }): the map as an address's query, without the "?": email=a%2Bb%40example.com&page=2; a list or map inside as key[]=… or key[name]=…

### views

- views.show(kind, name, { settings, query, arguments, product }): one of the extension's views drawn as the shop draws it, { html, data }: a site_block or product_block with its settings, a page, an admin_page or a GET route with its query, a slot or an email_part with its arguments ([{ kind, order, customer, product, for_shop }] for an email part); a product_block for the product mockup of the id product, else the first. In a test's own body alone

### webhook

- webhook.verify(request, secret, "stripe"|"standard"|"github"): whether the route's request (or a gateway's notification) is signed with the secret as that provider signs (Standard Webhooks is Svix's and others'); a signature more than five minutes from now is no match

## Filters

`abs`, `amount`, `capitalize`, `column`, `default`, `filter`, `find`, `first`, `group_by`, `intersect`, `join`, `json`, `keys`, `last`, `length`, `lower`, `map`, `merge`, `number`, `reduce`, `replace`, `reverse`, `round`, `slice`, `sort`, `sort_by`, `split`, `sum`, `title`, `trim`, `unique`, `upper`, `values`, `without`

## Tests

`defined`, `empty`, `even`, `has`, `iterable`, `list`, `map`, `money`, `null`, `number`, `odd`, `string`
