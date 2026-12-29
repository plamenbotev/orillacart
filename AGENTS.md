# Working on OrillaCart

For whoever changes this repository, person or agent. It says what to run and which rules the checks hold you
to; how the plugin is built is in [docs/architecture.md](docs/architecture.md), what is planned is in
[PLAN.md](PLAN.md), and what was done is in [docs/plan-done.md](docs/plan-done.md).

OrillaCart is a WordPress shop plugin: PHP 8.5 on Doctrine, Symfony's container and Twig; the admin screens are
React and TypeScript on WordPress's components; the storefront is blocks, Twig templates and one script.

## Before you call a change done

```
bin/check          # every check that needs no WordPress: PHP, scripts, workflows and shell scripts
bin/check site     # the build, the integration tests and the browser tests (npx wp-env start first)
bin/check changed  # only the groups whose files changed since they last passed
```

`bin/check` runs every step even after one fails and lists the failed ones. CI runs the same command (all but
the look-alikes step, which runs on your machine only), so run it after your last edit, not before it. A change that touches the database, WordPress hooks, the container
(`config/services.php`) or anything a shopper or the admin sees needs `bin/check site` too.

Do not quiet a check to get past it: no baseline, no ignore comment, no skipped test, no rule switched off for
one file. Fix what it found, or change the rule for everyone and say why in the config.

## Setting up

- PHP 8.5 with Composer, Node 22.22.2 or later in 22 (`.nvmrc`), Docker for the test site, and
  [uv](https://docs.astral.sh/uv/) for the code graph: `bin/graphify` and `bin/look-alikes` run the versions
  `tools/code-graph` pins (its `uv.lock`) and make their environment on the first run.
- `composer install && npm ci && npm run build`, then `npx wp-env start`: the site is at `localhost:8888`, the
  test site the tests use at `localhost:8889`.
- `npm run demo` fills the shop with sample data.
- `bin/install-hooks` puts the checks where they cannot be forgotten, on your machine only: a git pre-push hook
  and a Stop hook for Claude Code, both running `bin/check changed` (the groups whose files changed since they
  last passed). `bin/install-hooks git` or `claude` for one of them, `remove` to take them away.

## Where things are

| Path | Holds |
| --- | --- |
| `src/<Module>/{Domain,Application,Http,Infrastructure}` | The plugin, a folder per module, each in the same four layers |
| `src/Extension` | The extension API: the only classes add-ons may use |
| `companions/orillacart-extensions` | OrillaCart Extensions: the extensions and their script language, a plugin of its own built on the public API alone, as another company's would be ([design 84](docs/designs/84-plugins-on-the-public-api.md)): the same layers and rules inside, a container, tables and libraries of its own |
| `examples/orillacart-bookings` | The starter plugin for other companies: the public API used from outside, tested with the shop |
| `config/services.php` | The container's wiring |
| `migrations/` | Database migrations (`npm run db:diff` writes one from the mappings) |
| `templates/` | Twig templates of the storefront, the emails and the invoices |
| `assets/admin/<screen>/`, `assets/storefront/` | The admin screens and the storefront's script |
| `blocks/` | The blocks' `block.json` files |
| `tests/Unit`, `tests/Integration`, `tests/e2e`, `tests/Fixtures` | Tests without WordPress, with it, in a browser, and the fakes they share |
| `docs/` | The architecture, the add-on and script guides, the REST reference, the designs (`docs/designs`) |
| `bin/` | The build, the checks and the generators of the docs |
| `tools/` | The checks' own rules (`phpstan`, `eslint`, `vitest`), the code graph's pinned tools (`code-graph`), the VS Code extension (`vscode`) |

## Rules the checks hold

**PHP**

- The layers (`deptrac.yaml`): Domain knows no WordPress, container or HTTP; Application calls WordPress only
  through an interface it declares; only Infrastructure calls WordPress. The modules sit in tiers
  (`deptrac.modules.yaml`) and make no cycle.
- No `add_action` or `add_filter` outside the registrars: a hook is a contract with its registrar in
  `Platform\WordPress`, or an `#[AsHook]` class in `<Module>/Infrastructure/WordPress/Hooks`.
- What an Application class needs from the container comes through its constructor and `config/services.php`,
  not through a Symfony attribute in the class.
- PHPStan runs at its highest level with strict rules, and reports code nothing uses. What only WordPress,
  add-ons, compiled scripts or the templates call is named in `tools/phpstan/CalledFromOutside.php`; add to it
  only what truly has such a caller.
- A library the code uses is named in `composer.json`, and one it no longer uses leaves it.
- **The extension API changes only by adding.** After a change in `src/Extension` run `bin/extension-api`: it
  refuses a member that goes or changes, and asks for a higher `Version::CURRENT`, with a line there on what the
  version adds, for anything new.

**Scripts**

- Imports (`.dependency-cruiser.cjs`): `shared/` knows no screen; a screen imports from another only its data
  modules (`.ts`), never a component; a component two screens show lives in a domain folder or in `shared/`.
- A promise is awaited, caught, or marked with `void` where the callee shows its own failure. A `switch` over a
  union names every case.
- No file, export or package that nothing uses (Knip).
- Format with `npx wp-scripts format`, not with Prettier alone.
- No two files whose names differ only in letter case, nor two scripts that differ so without their extension
  (`bin/case-collisions`): on macOS and Windows one hides the other, and an import reaches the wrong one.

**Storefront pages** ([design 86](docs/designs/86-storefront-laid-out-in-blocks.md))

- Blocks say what is where, a template writes one part. What the owner could move or leave out is a block, placed by
  the layout of the block that holds it (`HoldsBlocks`). A template puts in another only where that one is a piece
  named in `TemplatesDrawOnePartTest`, and prints a slot only where it is the slot's.

**Safe to change** ([design 79](docs/designs/79-safe-by-construction.md))

Most bugs found in this code were a rule written out again, or a safeguard one place forgot. So:

- **One owner for each rule.** Before writing a decision (a price, a refusal, which stock an order holds, what a
  provider's error means, how a list cell is written), find its owner and call it; if two places decide it, make
  one call the other in the same change. A fix goes to the owner, never to the copy where the bug showed. A
  block of 15 lines found twice in `src` or `assets` is refused (jscpd, `.jscpd.json`): move it to one owner.
  jscpd sees only text copied as it is. `bin/look-alikes` also finds a rule written again with other names, a
  line changed, or inline in a larger function, and two functions that call and read the same things; `bin/check`
  fails on such a family across files, on this machine only (CI does not run it: it reads the code graph). Make
  one owner in the same change. Where two are meant to change apart, name them in
  `tools/code-graph/look-alikes.toml` with why, the one place this check takes exceptions: an entry says what
  makes them differ, or names the PLAN row of a copy not yet fixed and leaves with the fix. An entry that excuses
  nothing any more fails the check. `bin/look-alikes <files>` lists the families of those files, siblings in one
  file included.
- **The release renames its libraries** into `OrillaCart\Vendor\`: whether a class is the plugin's own is
  `PluginClasses::owns()`, never a test of the name's start, and code a library writes as text at run time needs
  its names renamed too (`scoper.inc.php`). `bin/check-build.php` runs what only shows in the release.
- **Inputs are typed, not wide.** A public method in `Application` or `Domain` takes at most 6 parameters, 3 of
  them optional (a PHPStan rule); more is a request object with named constructors. Some calls have one owner
  (`wp_mail`, `get_the_title`, `set_role`, the default zone, `set_transient` through `Transients::keep()`, which
  refuses 0 seconds): PHPStan refuses them elsewhere. A currency code is checked only by `Currency::isCode()`; a
  pattern's `$` lets a trailing line break through, so anchor with `\z` or the `D` modifier (a PHPStan
  rule).
- **Nothing leaves inside a transaction.** Mail sent in one is queued with it; an outbound request in one is a
  broken contract. Ask a provider before the transaction that records its answer, or after it. A provider's
  failure is a refusal only when it says so (`RefundRefused`, `ShipmentRefused`); any other is an unknown outcome
  that keeps what it reserved.
- **Every change runs in a transaction, and is checked before it starts.** Parse and refuse first, then change.
  A request says what it means: "all" is a field left out, never an empty list; a create refuses what exists.
  Only `Transactions::run()` opens one (a repository never does); what must be kept whatever the outcome (a
  failure counted, a run log) waits for `Transactions::afterwards()`, and a file is deleted through `OnceKept`.
  A write statement of the plugin outside one breaks a contract (`WritesInTransaction`); only migrations and
  uninstall run `apart()`. An event whose listeners write is sent inside the transaction. The plugin's own rows
  in WordPress's options table (claims, idempotent answers, used signatures) go through `KeptClaims`, each in a
  transaction of its own, never inside another.
- **Two writers:** an entity changed after it is made carries `#[ORM\Version]`, one that is only added is
  `readOnly`; a statement past the entities moves the version. A limit shared by buyers is a conditional update
  or a unique key, never a count read before the change. What a transaction will change is read locked at its
  first read (`OrderChanges::get()`, `CartChanges::held()`); a list of what to change is a list of ids. Work that
  sells locks in one order: the order, all its stock sorted, the first-order turn, then the coupons. A statement
  past the entities rereads what the request loaded (`LoadedEntities::reread()`).
- **The fakes are as strict as the real thing.** An in-memory store of an entity with a unique key calls
  `MappedKeys::refuseDuplicate()` (it reads the mapping, refuses text longer than its column and compares keys as
  MySQL's `_ci` collation does), one without keys `refuseTooLong()`; a port with a real and a fake implementation
  has one contract test run on both (`PortContractsTest` finds the pairs and fails for one without a contract; only
  an add-on's kind of provider, such as a mailing list, is named as having none). A fake never allows what its
  real side refuses: the rights, nonce, rate-limit and staff-role fakes once did, and hid security bugs. The test transactions roll back what the stores wrote and refuse a lock after
  an unlocked read of the same row.
- **A view names the right it needs** (`#[Shows]`); the route's right is not enough, and an error's details are
  checked as an answer is, and so are the assistant's tool answers. A job's payload and key show in the jobs screens only as far as its handler's
  `ShowsPayload` says; its `describe()` is always shown and names no one.
- **Bound before you build.** A host function of the script language checks the room left before it makes its
  output; what is sent on (an HTTP body, a route's answer) is held to the room the run has left, and a value kept
  with a cap is walked before it is written (`Ops::jsonOver`). A host limit is not catchable by the script.
- **Time:** text without a zone is the shop's zone; store and compare in UTC; make dates and read "now" through the clock
  (`ClockedNowRule` refuses `time()` and a date without a moment in `src`), and
  read text through `ShopTime` (a PHPStan rule refuses a date made from text without its zone). Every stored moment
  is written in UTC (`UtcDateTimeType`); SQL written by hand passes moments through `UtcDateTimeType::text()`.
- **Money:** a shop's decimals have one owner (`SettingsView::decimalsOf()`); a payment API's minor units go
  through `MinorUnits`. What refunding items is worth is the returns' answer (`ItemRefunds`), never a screen's.
  A measure in other units has one owner (`MeasureConversion`); the SQL is written from it.
- **Contracts and invariants.** Data that must hold (money, stock) is an invariant that always throws. A rule
  of the code is `Contract::holds()`: it throws in tests and with `WP_DEBUG`, and logs in production. Do not
  use PHP's `assert()` for either: production servers switch it off.
- **Admin scripts** load and save through TanStack Query and `useForm` (`orillacart/latest-answer` refuses a
  server's answer put into state by hand, following the answer through every value made from it); what an action
  answers once goes through `useAction()`; pickers keep ids; amounts are `MoneyControl`. **Storefront** forms
  send through `send()`.

**Tests**

- A fix comes with the test that failed before it, and a look for the same mistake elsewhere: the copy that
  was not fixed is the next bug. Unit tests use the fakes in `tests/Fixtures`; a class that
  two tests share has its own file.
- Integration tests leave the database as they found it and pass in any order.
- What two requests at once must not do (place a cart's order twice, sell a piece twice, open a second payment) is
  tested with two requests at once: `AtOnce::together()` in `tests/Integration`, as `SimultaneousRequestsTest` does.
- CI installs the newest WordPress, while the plugin supports older ones: assert what holds on both.

## With every change

- **Docs in the same commit.** What changes behaviour changes its page in `docs/`. The generated ones have a
  command, and a unit test fails when they are stale: `bin/script-docs`, `bin/rest-docs`, `bin/extension-api`.
- **PLAN.md.** A piece of work is a numbered row there. Done, the row moves to the end of `docs/plan-done.md`, marked ✅,
  in the same commit, without the commit's hash: the commit's subject ends with the numbers, as in `… (PLAN 790–798)`,
  and `git log --grep` finds it. What a number in a comment or a design was is looked up there.
- **Say what is left, plainly.** An agent's report on finished work ends with the PLAN rows still open in that
  area: a table of number, priority and one plain sentence each on what is wrong and what the fix would do, with
  no class names or jargon, then the suggested order and what waits for the user. Whoever reads it may not
  remember what each number was.
- **A choice of shop policy is a setting** the owner makes in the admin, not a constant in the code. What a shop
  lists (columns, filters, fields) is open to add-ons through the extension API.
- **Text a person reads is translatable** (`__()` with the `orillacart` domain) and plain: say what happened and
  what to do.
- **New code that acts for a paid order skips test orders**: they never mail, invoice or count.

## Security

Money, personal data and other people's code pass through this plugin.

- Allow what is known, refuse the rest: an allow-list, not a list of the forbidden. A deny-list always leaves an
  escape, something a browser, a parser or another script reads in a way the list did not foresee (PLAN 956
  found three in one deny-list of HTML). This holds for HTML and CSS, file types and names, URL schemes,
  attributes, redirect targets, fields a request may set, and whatever is read from outside. Where the thing
  checked is passed on, pass on what was checked, written anew, not the bytes it was checked from.
- Every route declares who may call it (`#[Route(…, capability: …)]`); a public write is rate-limited. A staff
  route names the right of its work (`Capability`, design 78), and `looking:` where it also shows: one that
  names `MANAGE_SHOP` is a full manager's alone and is listed, with why, in `RouteRightsTest`.
- Extension scripts and others' templates run sandboxed. No PHP is ever made from a script (design 82): the
  compiler writes plain data and the `Engine` makes it into objects of known operations (`Scripting\Application\Nodes`);
  a new operation is a node there, never generated code. No `eval`, no include of a file the plugin wrote, no call
  of a callable made from a value (a PHPStan rule). New template functions need the sandbox policy.
- What is kept of a person is given to their export (`PersonalDataSource`) and goes with their erasure
  (`ErasesPersonalData`, or a listener of `PersonErased`). `TablesWithPeopleTest` fails for a new column that names a
  customer, an email or a buyer and says neither; it cannot see free text, so think of notes and answers yourself.
  On an order's history, `Order::record()` is for a sentence of the shop's own that names nobody and stays at an erasure;
  what anybody typed or answered is its `$words`, or `addNote()`, and is deleted ([design 95](docs/designs/95-order-notes-at-an-erasure.md)).
- Secrets are sealed (`Shared\Security\Secrets`) and never logged; outbound requests go through
  `Shared\WordPress\OutboundRequests`.
- A PHP file the release ships does nothing when a browser opens it: it only declares, returns literals, or starts
  with `defined('ABSPATH') || exit;` (`NothingRunsWhenOpenedTest`). What only an operator may run checks
  `WpCli::running()`, not the request it was reached from.
