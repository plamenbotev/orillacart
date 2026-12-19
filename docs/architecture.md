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
| Extensibility | Extension (the public API), Scripting (the extension language), Packages (installed extensions) |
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
- **Application**: the use cases (`CartService`, `CheckoutService`, `AgentCheckouts`) and their DTOs, and an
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
| 5. The edges | Storefront, Scripting, Setup, Assistant, Agents, Packages |

A lower module that needs something of a higher one declares an interface the higher one implements, or reacts to
its events through an interface of its own (see below). There are no exceptions: a module that uses another it
may not fails CI.

## Start-up and wiring

```
orillacart.php → Plugin::boot()
                   ├─ activation, deactivation and upgrade (migrations on the first request after an update)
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
  A start loads the compiled classes the list names from the signed store, which checks them as ever, and they
  register what they declare; no row is read, so the database layer does not start for them. An extension's row is
  read when something of it is used (`LoadedPackage::$package`). A class the store lacks (a new server, a cache
  emptied) is compiled from the row.
  A list that said an extension runs after it was switched off would keep it running, so a list is believed only
  while it carries the current mark: saving or removing an extension changes the mark, as the change is written
  and again once its transaction is kept, and whoever reads the rows to make a list takes the mark first. A list
  made from rows read before a change carries an old mark and is read anew. What comes back from the option is
  believed only in the shape it was written in. Whoever changes the extensions' table by hand (a migration)
  changes the mark too: activating or upgrading the plugin does.
- **Attributes are the registration.** A new hook, route or listener is a class with its attribute; there is no
  list to keep.
- **Multisite**: each site has its own container (`SiteKernels`), its own tables, pages and roles; sharded
  networks work too (design 54).
- **The database** is Doctrine ORM over WordPress's connection. The schema changes only by
  [migrations](../migrations/). Personal and secret columns are `sealed_json` / `sealed_string`, encrypted.

## A request

Every route the plugin answers (REST, admin-post, the shop's pages) goes through one `HttpKernel`, a PSR-15
pipeline:

```
the WordPress adapter (REST, page) → HttpKernel
   ErrorMiddleware          exceptions as JSON errors; Retry-After
   AuthorizationMiddleware  the route's capability: public, signed, or a shop capability
   CsrfMiddleware           a nonce for writes authenticated by cookie
   tagged middleware        rate limits per guard, and the rest
   ActionDispatcher         → the #[Route] action → an Application service
```

The first three are constructor parameters, not configuration, so no route is served without them.
`RouteSecurityGateTest` lists every public and signed route, so a new one is a decision someone reads. The same
attributes give the [REST reference](rest-api.md) (`bin/rest-docs`) and the assistant's tools (`#[Tool]`).

## How modules work together

- **Calls**: an Application service calls another module's (`AgentCheckouts` uses `CartService` and
  `CheckoutService`).
- **Events**: a module tells what happened and others react, without it knowing them. `CartService` dispatches
  `CartOrdered` and `CartClaimed`; the Agents module's listener completes or moves its sessions. The Cart module
  knows nothing of agents.
- **Interfaces the other side implements**: Checkout declares `CheckoutPrefills`; Agents implements it.
  Customers declares `CustomerOrders` (counts, lifetime value, guest orders, a privacy request's pages of
  orders); Ordering, above it, implements it in `OrderCustomers`. What is about orders and customers both (an
  account's orders, moving an order to an account, test data) lives in Ordering.
- **Erasure**: when a privacy request erases someone, Customers and Ordering call every `ErasesPersonalData`
  (in Shared) first: the modules below them (Audit, Jobs, Forms) forget their part there. Modules above them may
  listen to `PersonErased`, `CustomerErased` and `OrderAnonymised` instead.

## Work in the background

`Jobs` is the shop's own queue, worked by WP-Cron or by WP-CLI workers (`wp orillacart jobs work`): the search
index, mail, retention, and timed tasks such as forgetting agents' old sessions. See [workers.md](workers.md).
Retention follows the module rule: Settings keeps the "Keep history for" days and declares `KeptHistory`; each
module that keeps history implements it, and the daily task gathers them by tag.

## Extensibility

1. **The extension API** (`src/Extension`) is the one stable surface, versioned by `Version::CURRENT`. Other
   plugins register providers there through `Registry`: payment, shipping, tax, the catalogue, and more. The
   closed Platform plugin (`../orillacart-platform`) may use only this API and WordPress, as its own Deptrac rules
   hold. See [extensions.md](extensions.md).
2. **Extension scripts** (`src/Scripting`): a sandboxed language compiled to PHP, whose output is checked against
   an allowlist (`GeneratedCodeGate`). Scripts reach the shop only through host functions, each behind a
   permission the extension declares: routes, admin pages, blocks, templates, tests, and a debugger. See
   [extension-scripts.md](extension-scripts.md) and [the guide](extension-scripts-guide.md).
3. **Packages** (`src/Packages`): installing, versioning, uploading and exporting extensions as zips; their routes
   (limits, cache) and files. Their code in the browser runs in a sandboxed frame (design 73).

## The browser's side

- `assets/admin/<screen>/`: a React and TypeScript app per admin screen, on WordPress's components and DataViews;
  what screens share is in `assets/admin/shared`.
- `assets/storefront`: the shop's own script. The shop's pages are blocks (`blocks/`), whose PHP in Storefront
  renders Twig templates (`templates/`).

Which script may import which is in [.dependency-cruiser.cjs](../.dependency-cruiser.cjs), what Deptrac is to the
PHP; `npm run lint:deps` checks it, and so does CI. Nothing is excepted:

| Folder of `assets/admin` | Holds | May import |
| --- | --- | --- |
| `shared/`, `mount.tsx` | What every screen uses: the UI parts, money, dates, the API helpers | Itself and packages |
| Domain folders: `catalog/`, `inventory/`, `balances/`, `discounts/` | The parts and requests several screens share about one subject (the coupon form, the balance card) | `shared/`, each other, any folder's data modules |
| A screen's folder (every other one) | `index.tsx` that webpack builds, the screen's components (`.tsx`), its data modules (`.ts`: requests, types, labels) | Its own files, `shared/`, the domain folders, and other screens' data modules |
| `extension-frame/` | What runs in an extension's sandboxed frame; `host.ts` is the admin's end | Itself only; the admin imports `host.ts` alone |

- A screen never imports another screen's component: one that two screens show moves to a domain folder or to
  `shared/`. A new domain folder is named in the config's `DOMAIN_FOLDERS`.
- A data module imports no component of its folder, so importing a screen's requests brings no screen along.
- Nothing imports an entry (`index.ts(x)`), a test folder, or itself through its imports (types included).
- The admin and the storefront import nothing of each other.

## Tests and checks

- **Unit** (`tests/Unit`): no WordPress, fakes in `tests/Fixtures`.
- **Integration** (`tests/Integration`): real WordPress and MySQL in wp-env (`npm run test:integration`).
  `self::kernel()` builds a fresh container at each call, and only Application services can be fetched from it.
  Each class leaves the database as it found it (`KeptDatabase`, a PHPUnit extension: the tables are copied to
  `<db>_kept` before the first class and put back after each class that changed them), so a class may clear a
  table to count what it makes, and the classes pass in any order (`--order-by=random`).
  The usual site keeps what earlier runs left, and a test may pass there only because of it:
  `npm run test:integration:clean` runs them on a site made new, as CI does.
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
- **What changes together and what is read again** (PLAN 732–733): a change to a cart or an order runs in a
  transaction (the in-memory repositories fail a test that writes outside one), on the aggregate read again under
  its lock; `FreshEntitiesTest` holds the mappings and the statements that go past entities to it.
- **Every change in a transaction** (design 79, PLAN 1064–1067): Doctrine's `onFlush` listener
  (`FlushInTransaction`) holds a `Contract` that a save runs inside `Transactions::run()`. A contract is a rule of
  the code: it throws in tests and with `WP_DEBUG`, and is logged on a live shop (`Contract::configure()` in
  `Plugin::boot()`); PHP's `assert()` is not used for it, since production servers switch it off. An integration
  test that writes by itself does so through `RestTestCase::saved()`. A save that fails closes Doctrine's entity
  manager; `ReopenedEntityManager` opens it again at the next transaction (`FailedFlushTest`), so one refused
  row does not break the rest of a worker's batch. The in-memory stores refuse a second row with a unique key, as
  the database does (`MappedKeys::refuseDuplicate()` reads the mapping; `StrictFakesTest` finds a store that does
  not ask it). Two containers on WordPress's one database handle (a site's each, on a network) nest: a
  transaction begun where another is open is a savepoint in it, never a START TRANSACTION that would commit the
  other half done (`WordPressConnection`). The integration tests run in a shop whose zone is Europe/Sofia, so a date written in UTC where the
  shop's zone was meant shows.
- **When the database gives a transaction up** (PLAN 1013): a deadlock's loser loses its whole transaction.
  `Transactions::runRetrying()` runs the outermost work once more, then refuses with "the shop is very busy"
  (`Contention`). Between the error and the rollback the driver (`StrictMysqli\LostTransaction`) lets nothing
  more run on the connection, so no statement is kept outside the transaction it was written for. The shop locks
  rows and reads them as they are then, so a second request waits for the first; MariaDB from 11.6.2 by default
  refuses such a read instead (`innodb_snapshot_isolation`), and the connection switches that off for its session.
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
  | | Styles, known vulnerabilities, the unit tests | stylelint, `npm audit`, Jest |
  | `repo` | The workflows, and what an attacker could use in them; the shell scripts | actionlint, zizmor, shellcheck, at the versions `bin/check` pins |

- **The extension API changes only by adding** (`Extension\Version`), and a file holds it to that:
  `tests/Fixtures/Extension/api.txt` has a line for every class, constant, property and method of
  `OrillaCart\Extension`, and a unit test fails when the code and the file differ. `bin/extension-api` writes the
  file: it refuses a line that goes or changes (a method removed, an argument one must now give, another return
  type) unless `--breaking` says add-ons are meant to change, and a new line needs a higher `Version::CURRENT`.
- **The checks where they cannot be forgotten**: `bin/install-hooks` puts `bin/check changed`, the groups whose
  files changed since they last passed, into a git pre-push hook (a push is refused while a check fails) and into
  a Stop hook for Claude Code (`bin/check-on-stop`: a session does not finish on a red check). Both are on the
  developer's machine only, and a push or a stop after a green `bin/check` costs nothing.
