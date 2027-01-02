# Architecture

OrillaCart is a WordPress plugin built as a modular application: one folder per part of the shop, each in the same
four layers, with WordPress kept at the edges. A fixed request pipeline, domain events and a versioned extension
API join the parts. Why each part is as it is lives in [the designs](designs/); what is being done, in
[PLAN.md](../PLAN.md).

## Modules

`src/` holds a module per part of the shop:

| Part | Modules |
| --- | --- |
| Selling | Catalog, Inventory, Cart, Checkout, Ordering, Payment, Shipping, Tax, Coupons, GiftCards, Returns, Invoicing |
| People | Customers, Reviews, Newsletter, Notifications |
| Running the shop | Reports, Exchange (import and export), Jobs, Audit, Search, Settings, Setup, Translations, Geography, Forms |
| Outward | Storefront (blocks and pages), Integrations (API keys, OAuth), Assistant (MCP for the shop's manager, [assistant.md](assistant.md)), Agents (UCP for shoppers' agents, [shoppers-agents.md](shoppers-agents.md)) |
| Extensibility | Extension (the public API), Records (what add-ons keep), Scripting (the extension language), Packages (installed extensions) |
| Base | Shared (what every module builds on), Platform (start-up and wiring) |

## Layers

A module is built of up to four layers, each a folder of its own, made when the module has something for it:
most have all four, the assistant has no Domain and the script language no Http. `Shared`, `Platform` and
`Extension` are built otherwise (below). [deptrac.yaml](../deptrac.yaml) holds the rules, and CI runs Deptrac
without its cache:

```
        Http ───────────► Application ◄─────────── Infrastructure
                               │                      │  Doctrine, WordPress,
                               ▼                      │  Symfony, outside APIs
                            Domain ◄──────────────────┘
```

- **Domain**: entities and value objects (`Cart`, `AgentCheckout`), repository interfaces, domain events
  (`CartOrdered`, `CartClaimed`). Only Doctrine's mapping attributes and collections, and the shared domain
  types: no WordPress, no container, no HTTP.
- **Application**: the use cases (`CartAdding`, `OrderPlacement`, `AgentCheckouts`) and their DTOs, and an
  interface for each thing they need from outside (`CheckoutPrefills`, `AgentEndpoints`, `RateLimiter`). They may
  call other modules' Application services; never WordPress.
- **Http**: an action class per route, declared by its attribute
  (`#[Route('/ucp/mcp', methods: ['POST'], capability: Route::PUBLIC, signed: true)]`). It turns the request into a
  call of the Application layer. No WordPress here either.
- **Infrastructure**: what implements those interfaces: Doctrine repositories, WordPress options and hooks, HTTP
  clients, event listeners. The only layer that calls WordPress.

A module reaches WordPress only through an interface its Application layer declared, so most of the shop is
tested without WordPress, with in-memory fakes (`tests/Fixtures`).

`Shared` is split in two: `SharedDomain` (money, identifiers, the shared exceptions) and `SharedKernel` (HTTP,
security, routing). `Platform` is the one place that sees every layer. `Extension` is the API add-ons are given:
interfaces and value types only, in folders by subject, not by layer. Type aliases that cross modules
(`@phpstan-import-type`) belong to the `TypeAliases` layer.

## Modules among themselves

[deptrac.modules.yaml](../deptrac.modules.yaml) holds the modules in six tiers. A module may use the modules of
the tiers below its own and, in its own tier, only those its rule names, so the modules make no cycle:

| Tier | Modules |
| --- | --- |
| 0. The extension API | Extension |
| 1. Base | Jobs, Geography, Translations, Settings, Audit |
| 2. What is sold and to whom | Inventory, Catalog, Forms, Customers, Tax, Newsletter |
| 3. Selling | Ordering, Payment, GiftCards, Coupons, Cart, Shipping |
| 4. What follows from orders | Reports, Returns, Invoicing, Checkout, Notifications, Search, Exchange, Reviews, Integrations |
| 5. The edges | Storefront, Records, Scripting, Setup, Assistant, Agents, Packages |

A lower module that needs something of a higher one declares an interface the higher one implements, or reacts to
its events through an interface of its own (see below). There are no exceptions: a module that uses another it
may not fails CI.

## Start-up and wiring

```
orillacart.php → Plugin::boot()
                   ├─ activation, deactivation and upgrade (migrations on the first request after an update)
                   ├─ leaving every hook before its own files are replaced (`ReplacedFiles`): the rest of that request
                   │  would load the new version's classes
                   └─ Kernel → Symfony container (compiled at the release build, cached in var/cache in development)
                                └─ WordPressIntegration::register()
                                     ├─ #[AsHook] classes        → add_action / add_filter
                                     ├─ #[Route] actions         → REST routes (RestRouteRegistrar)
                                     └─ #[AsEventListener]       → Symfony's event dispatcher
```

- **The container** is autowired from [config/services.php](../config/services.php). Only Application services
  are public. Each interface is aliased to its implementation there by name.
- **A service is made when it is first used** (`LazyServicesPass`, PLAN 1026). A hook's class is built when its
  hook runs, and the container hands it everything its constructor names; without this, that would build what
  those name too, and so most of the shop on a request that uses little of it. Each service of the shop whose
  constructor is given something is therefore an empty object of its class until something reads it; the database
  layer, the serializer, the validator and Twig, made by factories, say `->lazy()` in `config/services.php`; and a
  WP-CLI command is made when it is run. So **a constructor only keeps what it is given**: one that calls what it
  was handed (to register a listener, say) starts it for every request. `RepositoriesStartNothingTest` holds the
  repositories to that.
- **The list of extensions** is kept beside the options (`RunningExtensions`, PLAN 1027), as WordPress keeps the
  list of its active plugins: each installed extension's id, name, state and the checksum of the scripts it runs.
  A start loads the prepared programs the list names from the sealed store, which opens only what it sealed, and they
  register what they declare; no row is read, so the database layer does not start for them. An extension's row is
  read when something of it is used (`LoadedPackage::$package`). A class the store lacks (a new server, a cache
  emptied) is compiled from the row.
  The list is signed with the site's key, and one that is not is no list.
  A list that said an extension runs after it was switched off would keep it running, so a list is believed only
  while it carries the current mark: saving or removing an extension changes the mark, as the change is written
  and again once its transaction is kept, and whoever reads the rows to make a list takes the mark first. A list
  made from rows read before a change carries an old mark and is read anew. What comes back from the option is
  believed only in the shape it was written in. Whoever changes the extensions' table by hand (a migration)
  changes the mark too: activating or upgrading the plugin does.
- **Attributes are the registration.** A new hook, route or listener is a class with its attribute; there is no
  list to keep.
- **OrillaCart Extensions** (`companions/orillacart-extensions`) is a plugin of its own, released with the shop, for what the
  WordPress.org directory does not take in it: the extensions and their script language. It is built as any company's
  plugin is ([design 84](designs/84-plugins-on-the-public-api.md)): of the shop it names the public API alone
  (`deptrac.extensions.yaml`, and `bin/check-build.php` in the release). It has a container of its own
  (`Platform\Services`), made with the registry WordPress's action passes; its tables, its libraries under
  `OrillaCartExtensions\Vendor`, its text domain and its uninstall. `OnTheShop` says what it puts on the registry, and
  `OnWordPress` is where it hooks itself into WordPress. While its tables are not ready it is left out of the request
  whole, and the shop goes on. The shop's container holds the shop's services alone.
- **Multisite**: each site has its own container (`SiteKernels`), its own tables, pages and roles; sharded
  networks work too (design 54). A container is told its site by its kernel (`KernelSite`) and its tables are that
  site's; what WordPress calls back (hooks, blocks, routes, scheduled tasks) runs on the shop of the site the process
  is on, through `SiteKernels::onProcessSite()`.
- **Add-ons' own tables** ([design 84](designs/84-plugins-on-the-public-api.md)) are made and changed by `AddOnTables` as an
  add-on registers, under the upgrade's lock (`UpgradeLock`), and written through `AddOnDatabase`. OrillaCart
  Extensions keeps its files, versions, runs and recordings so (`ExtensionTables`); `npm run db:diff` leaves such tables
  alone.
- **The database** is Doctrine ORM over WordPress's connection. Every table, an add-on's too, is made with the options of `TableOptions`
  (InnoDB, `ROW_FORMAT = DYNAMIC`, the collation of WordPress's own tables), never the server's defaults; only the list of migrations run is Doctrine's own. The schema changes only by
  [migrations](../migrations/). Personal and secret columns are `sealed_json` / `sealed_string`, encrypted.
  What the shop hands out and must recognise again (OAuth tokens, an API key's secret, an authorization code) is
  kept only as its digest, by `Shared\Domain\IssuedTokens::digest()` alone (PLAN 1128, `TokenDigestsTest`).

## A request

Every route the plugin answers (REST, admin-post, the shop's pages) goes through one `HttpKernel`, a PSR-15
pipeline:

```
the WordPress adapter (REST, page) → HttpKernel
   ErrorMiddleware          exceptions as JSON errors; Retry-After
   AuthorizationMiddleware  the route's capability: public, signed, or a shop capability; and on the way
                            out, the rights the answer's views name (#[Shows])
   CsrfMiddleware           a nonce for writes authenticated by cookie
   tagged middleware        rate limits per guard, and the rest
   ActionDispatcher         → the #[Route] action → an Application service
```

The first three are constructor parameters, not configuration, so no route is served without them.

A route's right says who may call it; what the answer shows is decided by the answer (design 79). Every view
names the right it needs with `#[Shows(Capability::VIEW_ORDERS)]` (orders, invoices, returns, shipments),
`#[Shows(Capability::VIEW_CUSTOMERS)]` (customers, their addresses, notes, sign-ups, exemptions), or
`#[Shows(Shows::ROUTES_RIGHT)]` when the route's right covers it; on a property, the right is needed when the
property holds something (an email preview of an order). `JsonResponder` names the rights of every view in the
answer, however deep, in an answer written as given (`exact()`) too, where a view made plain by `normalized()`
keeps the rights it needed (`NormalizedView`, PLAN 1152), and `AuthorizationMiddleware` refuses the answer (403) to a member of staff without them,
whichever route made it, so a route under Settings cannot hand out an order. An error's details (the record that
conflicted) are held to the same rights (PLAN 1165): `error()` names them too, and `ErrorMiddleware` checks those
of an error thrown past the route's checks, answering 403 to staff without them. A customer's own account and the
public routes prove whose record it is themselves, so the check holds for staff routes. A route that changes
something first asks `RouteAccess::mayShow()` before it answers with a view; `ShownViewsTest` fails for a view
that names no right.
A page a link opens that changes something (a cart brought back from a reminder, an agent's cart handed over)
asks first, through `Shared\WordPress\AskFirst` (PLAN 1215): the page is never cached, indexed or shown inside
another site's frame, and the answer counts only when posted from the shop's own pages (`Sec-Fetch-Site`, or an
`Origin` of the shop), so another site cannot press the button for the shopper.
`RouteSecurityGateTest` lists every public and signed route, so a new one is a decision someone reads. The same
attributes give the [REST reference](rest-api.md) (`bin/rest-docs`) and the assistant's tools (`#[Tool]`).

## How modules work together

- **Calls**: an Application service calls another module's (`AgentCheckouts` uses `CartReads`, `CartAdding`,
  `CartClearing` and `CheckoutSummary`).
- **Small services, one job each** (PLAN 736): a module's busy use case is split by what is done, and callers use
  the piece they need, with no facade over them. The cart: `CartChanges` (which cart is the owner's, claimed when
  they log in, read locked first in a change, and every change whole in one transaction), `CartAdding`,
  `CartLineChanges`, `CartReads`, `CartCodes`, `CartContacts`, `CartJoins` (a reminder's or an agent's cart joined
  to the browser's), `CartPlacing`, `CartClearing`, `CartRetention`, with `ProductChoices`, `CartRules` and
  `CartAddOnLines` as the owners of what adding asks, what a change must pass and the add-ons' lines. Checkout:
  `CheckoutSummary`, which prices the cart through `SummaryPrices` (the reverse charge and the free items kept in
  step with the address) at the addresses `CheckoutEstimates` gives, and asks `CheckoutQuestions` what the form
  asks; and `OrderPlacement`, which runs `OrderChecks` (with `PlacedAddresses`: the addresses required and checked,
  and `SeenPrices`: the order priced as the shopper saw it), `CheckoutAccounts`, `UnpaidOrderLimit` (the shopper's
  turns), `NewOrders`, `OrderRecording` (the order, its stock, coupons and gift cards under the cart's lock, in one
  transaction) and `OrderPaymentStart`. `CheckoutShipping` (the pickup points and delivery days offered, and the
  way to ship an order is placed with), `CheckoutPayment` (gift cards first, then the ways to pay offered, their
  fees and the one an order is placed with), `CheckoutCart` and `MinimumOrder` own what both of them ask.
- **Events**: a module tells what happened and others react, without it knowing them. The Cart module dispatches
  `CartOrdered` and `CartClaimed`; the Agents module's listener completes or moves its sessions. The Cart module
  knows nothing of agents.
- **Interfaces the other side implements**: Checkout declares `CheckoutPrefills`; Agents implements it.
  Customers declares `CustomerOrders` (counts, lifetime value, guest orders, a privacy request's pages of
  orders); Ordering, above it, implements it in `OrderCustomers`. What is about orders and customers both (an
  account's orders, moving an order to an account, test data) lives in Ordering.
- **Erasure**: when a privacy request erases someone, Customers and Ordering call every `ErasesPersonalData`
  (in Shared) first: the modules below them (Audit, Jobs, Forms) forget their part there. Modules above them may
  listen to `PersonErased`, `CustomerErased` and `OrderAnonymised` instead. What each keeps of a person it gives to
  their export as a `PersonalDataSource`; `TablesWithPeopleTest` lists every table with a customer, an email or a
  buyer, and what gives and forgets it.

## Work in the background

`Jobs` is the shop's own queue, worked by WP-Cron or by WP-CLI workers (`wp orillacart jobs work`): the search
index, mail, retention, and timed tasks such as forgetting agents' old sessions. See [workers.md](workers.md).
Retention follows the module rule: Settings keeps the "Keep history for" days and declares `KeptHistory`; each
module that keeps history implements it, and the daily task gathers them by tag. An add-on's, and the extensions' run
log, go in a daily schedule of their own, which asks `Registry::shop()->historyDays()`.

## Extensibility

1. **The extension API** (`src/Extension`) is the one stable surface, versioned by `Version::CURRENT`. Other
   plugins register providers there through `Registry`: payment, shipping, tax, the catalogue, and more. The
   closed Platform plugin (`../orillacart-platform`) may use only this API and WordPress, as its own Deptrac rules
   hold. See [extensions.md](extensions.md).
2. **Extension scripts** (OrillaCart Extensions, `src/Scripting`): a sandboxed language whose compiler writes plain data, which the
   `Engine` makes into objects of known operations (design 82): no PHP is made from a script, written or
   evaluated. Scripts reach the shop only through host functions, each behind a
   permission the extension declares: routes, admin pages, blocks, templates, tests, and a debugger. See
   [extension-scripts.md](extension-scripts.md) and [the guide](../companions/orillacart-extensions/docs/extension-scripts-guide.md).
3. **Packages** (its `src/Packages`): installing, versioning, uploading and exporting extensions as zips; their routes
   (limits, cache) and files. Their code in the browser runs in a worker inside a sandboxed frame, and draws there through the shop's script (design 83).

4. **Records** (`src/Records`): the one store of what add-ons keep, PHP plugins and their parts: objects
   of their own (`addon_records`), and the values their queries go by and their fields on products, orders and customers
   (`addon_fields`). Each call is for one owner (`RecordOwner`: a plugin, or one part of a plugin), so
   none reads another's. A person's export and erasure cover all of it (design 84). A plugin declares what it keeps
   (`Registry::store()`); OrillaCart Extensions is such a plugin, each script extension a part of it (`ExtensionStore`),
   and turns a script's values into the store's and back (`ExtensionRecords`, `StoredValues`). `RecordFields` puts the
   fields on the records' screens (`/record-fields/{kind}`), in the REST answers,
   in the templates and among the search filters. `AddOnStores` (Platform) keeps whose each plugin's part is.

## The browser's side

- `assets/admin/<screen>/`: a React and TypeScript app per admin screen, on WordPress's components and DataViews;
  what screens share is in `assets/admin/shared`.
- `assets/storefront`: the shop's own script. The shop's pages are blocks (`blocks/`), whose PHP in Storefront
  renders Twig templates (`templates/`). A page in blocks ([design 86](designs/86-storefront-laid-out-in-blocks.md);
  the cart, the checkout, an order's page, the account, the product list and the form that buys a product) is a block that `HoldsBlocks`: it reads the data once for
  the parts inside (`PageData`: `CartOnPage`, `CheckoutOnPage`, `OrderOnPage`, `AccountOnPage`; what one part alone shows, that part
  reads), draws only the state that holds, and
  owns the default layout. What an order needs and the page left out, `CheckoutOnPage` puts back above the order
  button. The script draws anew the parts that are marked (`PartOfPage::of()`), never those a shopper fills in. A
  template writes one part and places none beside another (`TemplatesDrawOnePartTest`). An add-on's block that takes its place by itself
  (`StandsBeside`) stands there by WordPress's block hooks, which `HookedLayout` also asks for the default layouts.

Which script may import which is in [.dependency-cruiser.cjs](../.dependency-cruiser.cjs), what Deptrac is to the
PHP; `npm run lint:deps` checks it, and so does CI. Nothing is excepted:

| Folder of `assets/admin` | Holds | May import |
| --- | --- | --- |
| `shared/`, `mount.tsx` | What every screen uses: the UI parts, money, dates, the API helpers | Itself and packages |
| Domain folders: `catalog/`, `inventory/`, `balances/`, `discounts/` | The parts and requests several screens share about one subject (the coupon form, the balance card) | `shared/`, each other, any folder's data modules |
| A screen's folder (every other one) | `index.tsx` that webpack builds, the screen's components (`.tsx`), its data modules (`.ts`: requests, types, labels) | Its own files, `shared/`, the domain folders, and other screens' data modules |
| `extension-frame/` | An extension's sandboxed frame: `worker.ts` gives the extension's scripts a document (`dom.ts`), `runtime.ts` draws of it what `allowed.ts` lists; `host.ts` is the admin's end and `shop.ts` the storefront's, over one wire (`channel.ts`); `theme.ts` gives a storefront frame the theme, `embeds.ts` places other sites' pages over it | Itself only; the admin imports `host.ts` alone |

- A screen never imports another screen's component: one that two screens show moves to a domain folder or to
  `shared/`. A new domain folder is named in the config's `DOMAIN_FOLDERS`.
- A data module imports no component of its folder, so importing a screen's requests brings no screen along.
- Nothing imports an entry (`index.ts(x)`), a test folder, or itself through its imports (types included).
- The admin and the storefront import nothing of each other.

One way to load, save and send (design 79), which ESLint holds every script to:

- **Server data** on an admin screen is read through `shared/query.ts`, the page's one cache (TanStack Query):
  `useServer(key, load)` for a record or list, `useSearch(key, words, search)` for a search as the owner types.
  Only the answer for the key asked now shows, never an older one that came back late. The keys come from the
  data modules; a product, order or customer is `recordKey(kind, id)` on every screen, and a save puts its answer
  there (`remember`) or asks a list again (`reload`), so the record shows saved wherever it is shown. The server
  answers a read and a save of a record in one shape. What an action answers once, not data kept under a key (a
  test run, a connection checked, a key made and shown only now, what a removal left), shows through
  `useAction(work)`: a second run while one is on its way starts nothing, so only the latest run's answer shows.
  A record of a list is saved through `saveRecord(list, id, data)` (`shared/api.ts`, PLAN 1216): a new one (no id
  yet) is posted to the list, a change is put to the record's own address.
  A read that depends on a click (an email's preview) keys what was asked, with a turn for each click. Only `.ts`
  data modules import `apiFetch`; a request's answer is never put straight into state, in any admin script: the
  `orillacart/latest-answer` rule (`tools/eslint/latest-answer.cjs`, its cases in `tools/eslint/test`) refuses a
  setter given an answer or a value made from one: from `.then()` (its handler's parameter, whatever the handler's
  body), from `await` (`const x = await …`, `x = await …`), or through a function of the file that puts what it is
  given into state. Only the data layer itself (`shared/query.ts`, `useForm`, `useIntent`) keeps answers.
- **Forms** use `useForm(loaded, …)` (`shared/useForm.ts`): the draft, the saved copy, the leave guard and the
  busy flag. A save keeps what was typed while it ran, and the record loaded anew replaces the draft only when
  nothing was typed. A control that saves at once (a group ticked) uses `useIntent`: it keeps the owner's intent
  and sends it in turn, the latest last.
- **Pickers keep ids**, never names. **Amounts** are `MoneyControl` (`negative` where one may be below zero),
  other numbers with decimals `DecimalControl`, never a plain `TextControl` (ESLint refuses a text field whose value
  is named as an amount: `fee`, `amount`, `cap`, `price`, …). Both read what is typed as the
  server does (`readAmount` in `shared/money.ts`, the script's twin of `AmountText`): "19,90" is 19.90, and "1,299",
  which may group thousands, is refused with a word on how to write it.
- **The storefront sends through `send(form, request)`** (`assets/storefront/send.ts`): the form is locked while
  it sends, a second click sends nothing, the answer to a request a newer one replaced for the same input (an
  upload) is dropped, and a form left locked on the way to another page opens again after the browser's Back.
  A form sent on submit goes through `bindSubmit(form, request, sent)` (`submit.ts`, PLAN 1208): it clears the old
  errors, sends, then runs the form's own step, or shows each refusal beside its field (`field` renames the API's
  names to the form's) and the rest as the message. A box that takes a code (a coupon, a gift card) is
  `bindCodeBox()` (`code-box.ts`, PLAN 1211).

## Tests and checks

- **Unit** (`tests/Unit`): no WordPress, fakes in `tests/Fixtures`.
- **Printed invoice prices** (PLAN 1550). With Poppler's `pdftotext` on the path, run
  `vendor/bin/phpunit tests/Pdf/InvoicePricesTest.php`. CI runs it after `bin/check php`. It reads the unit prices,
  line totals and final total from the page and the PDF printed by dompdf for the same order. No shop is needed.
  For a visual check, open the matching HTML and PDF files in `var/phpunit/`. In `invoice-huf-fractional` the
  switch to whole forints before payment must leave 10.50 and 19.50 HUF, with a total of 30.00 HUF. In
  `invoice-huf-whole` the prices are 10 and 20 HUF and the total is 30 HUF. Check that the prices fit in their
  columns without clipping or overlap on A4.
- **Integration** (`tests/Integration`): real WordPress and MySQL in wp-env (`npm run test:integration`).
  `self::kernel()` builds a fresh container at each call, and only Application services can be fetched from it.
  Each class leaves the database as it found it (`KeptDatabase`, a PHPUnit extension: the tables are copied to
  `<db>_kept` before the first class and put back after each class that changed them), so a class may clear a
  table to count what it makes, and the classes pass in any order (`--order-by=random`).
  A REST test that expects a log line reads it with `RestTestCase::withLog()` around the call, including any
  jobs it runs. PHPUnit takes over the error log after `setUp()` (PLAN 1226).
  The usual site keeps what earlier runs left, and a test may pass there only because of it:
  `npm run test:integration:clean` runs them on a site made new, as CI does.
- **Checkout on the oldest supported WordPress** (PLAN 1547). With Docker running and the dependencies and
  assets built (`composer install`, `npm ci`, `npm run build`), run `time bin/test-clean-site --checkout-smoke 6.7.12`
  and then `time bin/test-clean-site --checkout-smoke default`. Use a published 6.7.x patch number for the first
  run. The second follows wp-env's usual release. Each run creates and removes its own site, prints the WordPress
  and PHP versions and checks activation. On PHP 8.5 a test customer sees a product, adds it to the cart and
  orders by bank transfer. The integration test checks the test flag and fails on mail or an HTTP call during
  checkout. Time the whole command to include setup and cleanup. The extra 6.7 run is manual.
- **Language plugins** (PLAN 1204). CI caches the Polylang ZIP by version and checks its SHA-256 sum before every
  installation, including on a cache hit. The integration job finishes by installing it on its disposable test site,
  adding English and German and running `npm run test:languages -- polylang`. For either plugin the command checks
  that it is active and has at least two languages, then runs the content and locale contracts. These include
  finding both pages of a translation from either page and restoring the previous locale after a failure.
  The Polylang run also links two products saved with different prices and stock in German (`de_DE`) and English
  (`en_US`). Trashing or deleting the translation leaves the older product on sale. The translation follows the
  original to the trash and back unless already trashed, and goes with it on permanent deletion (PLAN 1549).
  To run either plugin locally, use a separate wp-env test site (`tests-cli`, normally port 8889). Activate only
  the chosen language plugin alongside the shop and set up English and German on the same domain. For WPML, install
  your licensed WPML Multilingual CMS through the test site's admin, finish its language setup, then run
  `npm run test:languages -- wpml`. Keep the package and registration details out of the repository. This run uses
  the installed plugin. The ordinary suite's simulated WPML filters and string packages belong to separate tests.
- **The starter plugin** (`tests/Starter`): the same, with `examples/orillacart-bookings` on beside the shop
  (`npm run test:starter`). Apart, so that no other test meets a second plugin.
  A race is tested as a race (`SimultaneousRequestsTest`): `AtOnce::together()` runs each request in a PHP
  process of its own, with its own database connection, holds them all at a gate (a database lock) until every
  one has loaded WordPress, then lets them go within a millisecond. The test asserts what must hold however they
  fall (one order from one cart, a piece of stock sold once, one open payment). What a process may do is the list
  in `AtOnce`; a new kind of job is added there.
- **End to end** (`tests/e2e`): Playwright on the same site (`npm run test:e2e`). CI runs them against the
  release zip, not the source (the `built` job): the release prefixes its libraries, and what the prefixing breaks
  shows only there. To do the same here: `bin/build`, unzip the zip into `dist/`, and a `.wp-env.override.json` of
  `{"plugins": ["./dist/orillacart"]}` before `wp-env start`.
- **The release** (`bin/build`, `bin/check-build.php`, `bin/smoke-test-release`): the build is checked for what
  prefixing breaks (a site's constant prefixed, a library class named in a string), then installed on a clean
  WordPress and taken through its life.
- **Licences.** `npm run build` writes `THIRD-PARTY-NOTICES.txt` beside the scripts of each folder it builds
  (`tools/webpack/notices.js`): the licence of every package that is really in them, from the package itself. It
  fails for a package whose licence is not on the list of those that may be part of a GPL 3 work, and for one
  without a licence text; the text its authors publish then goes in `tools/webpack/licences`. The PHP libraries keep
  their own files in `vendor/`, which `bin/check-build.php` looks for.
- **What changes together and what is read again** (PLAN 732–733): a change to a cart or an order runs in a
  transaction (the in-memory repositories fail a test that writes outside one), on the aggregate read again under
  its lock; `FreshEntitiesTest` holds the mappings and the statements that go past entities to it.
- **Every change in a transaction** (design 79, PLAN 1064–1067): Doctrine's `onFlush` listener
  (`FlushInTransaction`) holds a `Contract` that a save runs inside `Transactions::run()`: only the shop's own
  transactions count, as `DoctrineTransactions` marks them, not one a repository begins itself (PLAN 1149). A
  statement written by hand is held to the same (PLAN 1159): the strict connection asks `StrictMysqli\WritesInTransaction`
  of every statement, and one from the plugin's code (`src/`) that is not known to change nothing (a read, a `SET`,
  the transactions' own) breaks the contract when no transaction of the shop's is open on the handle. A store whose
  change is a unit of its own (the job queue's claim, hold and settling, a worker's row, the search index, the
  report tables, the translations) runs it in `Transactions::run()`: the work's transaction when one is open, else
  one of its own; the daily forgetting runs each history in a transaction of its own (`ForgetOldHistory`). What
  the shop keeps of an exchange with the site's translation service (the words its translators finished, the copies
  of what was sent to it) is written in a transaction of its own once the service answered (`TranslationPackages`,
  PLAN 1190). Only the
  migrations and the uninstall change the schema apart (`WritesInTransaction::apart()`), as MySQL commits around a
  change to a table. WordPress's statements go through `wpdb` and are not seen, nor a test's own (the search's note
  that OpenSearch is down, written on a search, is such a statement on purpose: a hint a lost write costs one more
  try, not a record, PLAN 1203); the plugin's own
  rows in WordPress's options table (a yes spent, an agent's idempotency key and answer, a signature taken) are
  written by `KeptClaims` on the shop's connection, each in a transaction of its own, kept whatever becomes of the
  work they guard, and refused inside another transaction, whose rollback would give the claim back (PLAN 1172).
  Their names start with one of `ClaimPrefix`'s cases, the one list of them. A claim is one statement: it inserts
  the row, or takes the place of its key's row that ran out, so claims made at once never deadlock (PLAN 1223).
  `ForgetRunOutClaims` clears what ran out of every kind hourly, at most 10 000 rows each time, in a transaction of
  its own, and nothing else in the options table (PLAN 1188). A task whose interval changes is scheduled anew on
  upgrade (`TaskSchedule`).
  The shop's problems log hands its rows to `ProblemRows`, which writes them once the transaction open then has
  ended (`Transactions::afterwards()`), on the shop's connection (`ShopLogger`). The extensions' object store opens
  no transaction of its own: an increment runs in the caller's, and an extension's test is a transaction of the
  shop's that is always undone (PLAN 1173). Changing
  the weight or size unit saves the unit last, in the transaction that converts the catalog (a few statements over
  the products' and variations' tables, each row's version moved) and the carriers' ranges, so a failure leaves
  both as they were (PLAN 1136); a settings file is checked and written in one transaction too (PLAN 1139). A contract is a rule of
  the code: it throws in tests and with `WP_DEBUG`, and is logged on a live shop (`Contract::configure()` in
  `Plugin::boot()`); PHP's `assert()` is not used for it, since production servers switch it off. An integration
  test that writes by itself does so through `RestTestCase::saved()`. A save that fails closes Doctrine's entity
  manager; `ReopenedEntityManager` opens it again at the next transaction (`FailedFlushTest`), so one refused
  row does not break the rest of a worker's batch. The in-memory stores refuse a second row with a unique key, as
  the database does, comparing text as its `_ci` collations do (letter case, accents and trailing spaces aside),
  and text longer than its column, which the database would cut without a word as WordPress turns strict mode off;
  both also for the rows saved with an entity, such as a product's variations and an order's download grants, and
  the products' store for the SKUs products and variations share; a search by a part of a text (`LIKE`) compares
  letter by letter, so "ß" is not "ss" there as it is for `=` (`MappedKeys` reads the mapping;
  `StrictFakesTest` finds a store, `InMemory…` or `Memory…`, that does not ask it; PLAN 1145, 1147). A provider's
  id (a payment's reference, a transaction's, a refund's, a notification's) longer than its column is refused
  before anything changes (`ProviderId`). Every moment is stored in UTC: `UtcDateTimeType` takes the place of
  Doctrine's `datetime_immutable`, which wrote a moment's wall-clock time and dropped its zone, and SQL written by
  hand passes its moments through `UtcDateTimeType::text()` (PLAN 1143). Two containers on WordPress's one database handle (a site's each, on a network) nest: a
  transaction begun where another is open is a savepoint in it, never a START TRANSACTION that would commit the
  other half done (`WordPressConnection`). The transaction is the handle's, not a container's (PLAN 1150): how
  deep it is and whether the database gave it up (`StrictMysqli\LostTransaction::on()`), and the work waiting for
  it (`AfterCommit`), so the second container sees it open (`Transactions::isOpen()`: nothing leaves the shop), its
  work after commit waits for the first one's commit, and a deadlock in it refuses the first one's work too. A
  rollback of the outermost transaction in which WordPress ran queries lets go of WordPress's object cache, which
  kept what WordPress wrote in it (`RolledBackObjectCache`, PLAN 1137), a commit the database refused as much as a
  rollback (`SettingsCommitFailsTest`, PLAN 1166). What must be kept whatever the work's
  outcome (that an extension's function failed, its run's log line) waits for the outermost
  transaction to end, committed or not (`Transactions::afterwards()`, PLAN 1144), except inside the extension's own
  test run, whose failures are the test's report and are no failure of the live extension (`ExtensionTestRun`); files are deleted once the
  deletion of the rows naming them is kept (`OnceKept::defer()`, PLAN 1151). The integration tests run in a shop whose zone is Europe/Sofia, so a date written in UTC where the
  shop's zone was meant shows.
- **When the database gives a transaction up** (PLAN 1013): a deadlock's loser loses its whole transaction.
  The shop does not run it again (PLAN 1227): `Transactions::run()` refuses with "the shop is very busy"
  (`Contention`, 409), nothing is saved, and the person asks again, on what the database holds then. Inside
  other work the error goes on as it is, so the work around it rolls back too. Once the database has kept the
  work, its answer stands: what waited for the commit (`OnceKept::defer()`, `afterwards()`) and failed, a
  conflict or anything else, is logged, never thrown (PLAN 1224, 1227). An order placed must give back its own
  number even when an add-on told of it then fails, or the person would place it again.
  Between the error and the rollback the driver (`StrictMysqli\LostTransaction`) lets nothing
  more run on the connection, so no statement is kept outside the transaction it was written for. The shop locks
  rows and reads them as they are then, so a second request waits for the first; MariaDB from 11.6.2 by default
  refuses such a read instead (`innodb_snapshot_isolation`), and the connection switches that off for its session.
  Work that sells locks in one order (PLAN 1146): an order the shop edits first, then every item's stock it
  frees and takes, at once and sorted (`StockService::lock()`), then the customer's turn at a first order, then
  the coupons, those it gives back and those it counts in one read (`Discounts::redeemAgain()`); checkout and
  the shop's own orders lock stock, turn and coupons the same way. The fakes record what they lock
  (`ImmediateTransactions::$locks`), and `OrderLockOrderTest` holds the three to it. A row the work locks is
  locked at its first read in the transaction (PLAN 1127): read before, it fixed what the transaction sees, so the
  rows read after waiting for the lock were read as they were before it. The fakes of payments, orders, coupons,
  carts and returns refuse a row read without a lock and then locked in one transaction
  (`ImmediateTransactions::read()`, `lockedFirst()`, the message says where it was read). So: an order read
  through its owner (`OrderChanges::get()`) and a cart a change finds (`CartChanges`) are read locked inside a
  transaction; work that changes many orders lists their ids first (`OrderRepository::idsOfPerson()`); an order
  the shop takes or edits locks, after the stock, the turn and every coupon its pricing may read
  (`Discounts::lockFor()`) before pricing again in its transaction, and an edit reads its order again there,
  refusing a change made meanwhile; a count read after a lock is a locking read (`hasStandingOrder(current: true)`,
  as the coupons' uses). A return is settled (`Returns::settle()`) under the order's lock in a transaction of its
  own, before a view reads it. The fakes
  as strict as the database (`WrittenInTransactions`) are also rolled back as it is: what they held when a
  transaction began is put back when its work throws (PLAN 1144). The test versions of the carts left at checkout,
  the customers' groups, notes and pending accounts, the stock history, the download grants, the payment methods
  and handled notifications, the tax refund reports and the translations refuse a write outside one, as their
  tables do (PLAN 1194, 1195; `WritesNeedATransaction` in their contracts holds both sides). The translations table
  is written in the caller's transaction, never one of its own: an object and its translations are kept together.
  What the site keeps in WordPress's options (the settings, the stock alerted of, import registrations) is written
  on the same connection, so its test versions roll back with a transaction (`RolledBackWithTransactions`) but do
  not refuse a write outside one, as the shop's write check does not see WordPress's statements; a claim (a used
  signature, a spent approval) is refused inside a transaction, as `KeptClaims` is.
- **Now is the clock's** (PLAN 1192): `ClockedNowRule` refuses `time()`, `new \DateTimeImmutable()`, `gmdate()`
  without a moment and their kin in `src`; a class that needs now takes `Psr\Clock\ClockInterface`. Only the
  plugin's start, its upgrades and the logger, which run before or beside the container, read the server's time.
- **A transient ends** (PLAN 1193): WordPress keeps one of 0 seconds for ever, so every transient is kept through
  `Shared\WordPress\Transients::keep()`, which refuses less than a second; PHPStan refuses `set_transient()`
  elsewhere.
- **An order priced twice is priced at one moment** (PLAN 1129): priced before its transaction to ask the
  couriers, the tax service and the add-ons that change its price, and again in it from their answers, both read the time once
  (`OutsideAnswers::moment()`, `PricingRequest::$at`): its sales, price rules, coupons' dates and the day taxed
  are those of the first, so midnight between them changes nothing.
- **Two writers of one record** (design 79, PLAN 1070): an entity changed after it is made carries
  `#[ORM\Version]`, which Doctrine checks and counts up at each save; one only ever added is `readOnly`.
  `FreshEntitiesTest` fails for an entity that is neither, and for a statement past the entities (an UPDATE, an
  ON DUPLICATE KEY UPDATE) that changes a versioned row without `version = version + 1`; such a statement then
  reads its rows again (`LoadedEntities::reread()`, or `refresh()`). A save from a copy someone changed meanwhile
  is refused: the caller is answered 409 `orillacart_changed_meanwhile`, "look again" (`ChangedMeanwhile`;
  `TwoWritersTest`). The plugin's
  kernel serves every request of an integration test in one process: `RestTestCase::request()` has it forget
  what it loaded before each, as a request of its own process would, so a copy kept from before is not saved over
  what the test's own kernels wrote. A record read to be changed under its lock is locked at its first read
  through `LockedReads` (`find()`, `one()`, `all()`), never read and then locked: MySQL fixes what a transaction
  reads at its first plain read, so what is loaded after the wait for the lock (an order's notes and lines) was
  otherwise the copy from before the other's change (`SimultaneousRequestsTest`, staff changing one order at
  once). A copy loaded earlier in the request is read again under the lock with what it owns. `LockOnFirstReadTest`
  fails for a lock mode anywhere else but a read of plain values (a count, a stamp). The isolation stays REPEATABLE
  READ: READ COMMITTED is refused on hosts that log statements for replication.
- **Nothing leaves inside a transaction** (PLAN 1072–1073): the `Mailer` is `OutboxMailer`, which sends at once
  outside a transaction and inside one queues the email as a job (`SendQueuedEmail`, the `mail` lane) in the same
  transaction, so a rollback takes the email with the data it was about (`MailOutboxTest`). The email is kept
  sealed in its own row (`QueuedMail`, a `sealed_json` column) and the job holds only the row's id (PLAN 1148);
  the jobs screens show a job's payload only as its handler allows (`ShowsPayload`, an allow-list of keys, and
  its unique key only where that names no one), which every handler of the shop's declares (`JobsShowPayloadTest`),
  and leave the payload and the unique key of any other type out (`QueuedMailShownTest`). An outbound HTTP
  request inside a transaction breaks a `Contract` (`RequestsOutsideTransactions`, on `pre_http_request`); the
  unit fakes of couriers, VAT registers and mailing lists ask the same (`Outbound::asked()`), and their mail fakes
  keep what was sent until the transaction is kept. A courier is booked in three steps: the shipment is reserved
  (status `booking`), the courier asked outside any transaction, then its answer recorded. Only the courier's sure
  refusal (`ShipmentRefused`) lets the items go; any other failure keeps the shipment `unanswered`, its items held,
  until the shop checked with the courier and cancels it (PLAN 1138).
- **Limits shared by buyers** (PLAN 1071): a delivery slot's orders a day are places in `delivery_bookings`,
  taken in the placing transaction by one conditional statement (`booked < limit`), never counted before;
  `DeliveryDays` owns them, and an order cancelled, failed or refunded gives its place back.
- **One contract for a port's fake and its real side** (PLAN 1068): an abstract `*Contract` test in
  `tests/Fixtures` (the job queue, the clock, the delivery places, the used signatures, the search index) runs on the fake in
  `tests/Unit` and on the real side in `tests/Integration`; `PortContractsTest` fails for a contract that misses
  a side, and for one of those ports without a contract. The search index's contract runs on OpenSearch's side too,
  alone and within the shop's index, against a server in memory behind WordPress's HTTP API
  (`FakeOpenSearchServer`, PLAN 1126). Every port with a real side in `src` and a fake in `tests/Fixtures` is
  held so (PLAN 1160): the orders and download grants, the stock, the payments, refunds and payment methods, the
  coupons and their uses, the carts, the customers' groups, notes and pending accounts, and the carriers, shipments
  and shipping classes, the products, attribute sets and products' posts, the gift cards and invoices with their
  settings, the tax groups, exemptions, import schemes and tax settings, the forms and their uploads, the reviews and
  review settings, the newsletter's sign-ups and settings, the queued and sent emails, the back in stock requests, the
  low stock alerts, the emails the shop wrote, their look and settings, the change log, the agents' checkout sessions and activity
  counts, the product imports, chosen export columns and column names, the reports' facts, the failed jobs, the
  workers' registry and the place jobs run in, the compiled scripts, the customer accounts (real WordPress users,
  made and deleted) and their links, the confirmed emails, the shoppers' turns, the kept shipping answers and the
  assistant's approvals have their contracts, and so do the shop's transactions and what waits for them (kept whole
  or not at all, a failed savepoint undone alone, what waits run after the outermost ends, one that fails stopping
  neither the rest nor hiding the work's own failure, nor refusing a kept work's answer), who the request
  is and what they may do, the nonces and allowed origins, the count of visitors' tries, and the staff roles as a
  key is given them and as the owner changes them (only the shop's rights, never a full manager's); `PortContractsTest` finds each such pair by what the classes implement, and fails for a
  new one without a contract; every pair is held. The
  products' contract converts the whole catalog's measures in a transaction it rolls back, so the site's products
  are left as they were (PLAN 1191). The links the shop sends people to (orders, carts, invoices, withdrawals, the
  confirmations of an email and of a newsletter sign-up, the payment providers' addresses), the mail (the outbox and
  the emails of signing up, gift cards and exemption certificates, caught at `pre_wp_mail` and sent by the shop's
  worker), the site as emails name it, the order lookups, the countries, the shop's calendar, the shopper's currency,
  the tax services' kept answers and reported refunds, the invoice printer and its fonts are held too; the real side
  is taken from the site's own wiring (`SiteWiring`, the plugin's container with the ports' aliases left
  reachable), not put together by hand. VIES, Stripe and PayPal are asked through stand-ins of their APIs behind
  WordPress's HTTP API (`FakeViesServer`, `FakeStripeServer`, which answers with the tests' Stripe, and
  `FakePayPalServer`): never the live services. A mailing list is, like a payment provider or a carrier, what an
  extension adds, so no contract holds it.
- **Measures in other units** (PLAN 1167): `MeasureConversion` owns the rule (the exact product of the measure and
  the factor, rounded half away from zero to four decimals); the catalog's statement that converts every product
  when the shop's units change is written from it (`MeasureSql`, the factor bound as an exact `DECIMAL`), and
  `MeasureConversionInSqlTest` holds the two alike for every pair of units.
- **When CI fails**: the failed tests are annotations on the run (`bin/ci-annotate.php`), readable without a login.
- **Static**, all in one command: `bin/check` runs what follows in CI's order and lists what failed; CI runs the
  same command, a group to a job (`bin/check php`, `js`, `repo`), so what passes here passes there. `bin/check site`
  adds the build and the integration and browser tests, with the test site up.

  | Group | What it checks | With |
  | --- | --- | --- |
  | `php` | Types, and code nothing calls, reads or writes | PHPStan at max with `shipmonk/dead-code-detector`; what only WordPress, add-ons, compiled scripts or the templates call is named in `tools/phpstan/CalledFromOutside.php` |
  | | Layers and modules | Deptrac (`deptrac.yaml`, `deptrac.modules.yaml`), without its cache |
  | | The libraries named against those used | `composer validate`, `composer audit`, `composer-dependency-analyser` |
  | | Style of the PHP and of the templates | php-cs-fixer, twig-cs-fixer |
  | | The unit tests, with the extension API's kept lines | PHPUnit |
  | `js` | Types, and what `tsc` leaves: a promise nobody waits for, a switch that misses a case | `tsc`, ESLint with typescript-eslint's typed rules (`eslint.config.cjs`) |
  | | Which script may import which | dependency-cruiser |
  | | Files, exports and packages nothing uses | Knip (`knip.json`) |
  | | Styles, known vulnerabilities, the unit tests | stylelint, `npm audit`, Vitest |
  | `repo` | The workflows, and what an attacker could use in them; the shell scripts | actionlint, zizmor, shellcheck, at the versions `bin/check` pins |

  `overrides` in `package.json` forces a fixed version where a development tool still asks for one with a known
  vulnerability. An entry goes once its tool asks for a fixed one itself: take it out, install, and `npm audit` (without
  `--omit=dev`, which `bin/check` has as it looks at what ships) says whether it was still needed.

- **The extension API changes only by adding** (`Extension\Version`), and a file holds it to that:
  `tests/Fixtures/Extension/api.txt` has a line for every class, constant, property and method of
  `OrillaCart\Extension`, and a unit test fails when the code and the file differ. `bin/extension-api` writes the
  file: it refuses a line that goes or changes (a method removed, an argument one must now give, another return
  type) unless `--breaking` says add-ons are meant to change, and a new line needs a higher `Version::CURRENT`.
- **The checks where they cannot be forgotten**: `bin/install-hooks` puts `bin/check changed`, the groups whose
  files changed since they last passed, into a git pre-push hook (a push is refused while a check fails) and into
  a Stop hook for Claude Code (`bin/check-on-stop`: a session does not finish on a red check). Both are on the
  developer's machine only, and a push or a stop after a green `bin/check` costs nothing.
- **The code graph and look-alikes** (PLAN 1205): `bin/graphify` runs graphify at the version
  `tools/code-graph/uv.lock` pins (with uv; the environment is made on the first run), and `bin/graphify update .`
  writes the graph of the code to `graphify-out/` (not kept in git). `bin/look-alikes [files]` reports functions
  that look alike, in body or in what they call and read: a rule written in two places
  ([design 79](designs/79-safe-by-construction.md)). `bin/check` runs it with `--check` on the developer's machine
  only, not in CI: a family across files fails unless `tools/code-graph/look-alikes.toml` names it with why.
