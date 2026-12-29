# 79 · Safe by construction: one owner for each rule, safeguards that cannot be skipped

Status: approved (2026-12-19), being built. PLAN items 1063 onwards.

A review of `a83002ac` found 57 problems. A second set of reviewers checked each against the code: 56 hold.
Most of them have one of four causes, and each cause has been fixed before, one case at a time:

1. **A rule is written out again instead of called.** An order's price is rebuilt by hand in five places from a
   function with 18 optional inputs; each fix reached one copy (the history shows three). The same with the
   queue's "is there work left" count (six places, four wrong), the zip's file filter against the package's own
   path rule, uninstall against install, the payment gateway's errors in `close()` against `check()`.
2. **A safeguard exists, but each place must remember it.** Sending after the commit (`OnceKept`), locks, the
   script budget checked before the output is built, rights checked for the data a route returns; on the admin
   screens the latest answer winning (`useLatest`), the leave guard, the money field.
3. **The fakes are kinder than the real thing.** The entity manager in the tests cannot close, the in-memory
   stores take two rows with one key, the gateways never answer 409, no test runs with a shop zone other than
   UTC or under a small memory limit. The unit tests stayed green on exactly what production does.
4. **A change is made before the request is checked**, and the error is taken to mean nothing changed.

This design removes the causes, not the cases. Where a mistake can be made impossible (by a type, the database,
or one entry point), it is; where it cannot, a check refuses it; what neither can catch is named for review.

## Decisions

The owner asked for the strongest, enterprise-grade choice in each case (2026-12-19).

### 1. One owner for each decision, reached through a typed request

A decision the shop makes in more than one place (an order's price, a coupon's refusal, which stock an order
holds, what a provider's error means) lives in one method, and callers cannot build its input themselves.

- **Pricing** takes one `PricingRequest`, made only by its named constructors: `forCart()`, `forOrder()` (from
  the order as kept, with its kept prices, changes, charges, answers, gift and add-on lines and the import
  decision it was made on) and `forManual()`. Editing an order and paying again both price with
  `PricingRequest::forOrder($order)` and its withers (`withEdits()`, `plusChange()`, `plusCharge()`,
  `atCatalogPrices()` …). The goods' reverse charge is decided inside pricing, once, and comes back with the
  price. An order line keeps whether the shop set its price (that price stands when a failed order is paid again)
  and whether a given item was the shopper's own; an edit that leaves the items alone keeps the import decision,
  and one that changes them decides it again on what the customer pays for them. A field's answer keeps the value
  the form sent beside the words shown, so add-ons price the order again from the same answer.
- **Gateways** translate a provider's answer in one place each, into one of three: refused (final), not now
  (try again, keep it pending) and still in flight (the same key is being worked on: keep it pending).
- **Coupons** have one `Coupon::customerRefusal()` for every rule about who the customer is.
- **Orders** say which stock they hold (`Order::stockHeld()`), whatever their status or payment; removing a test
  order gives that stock back in the same change (`Order::discardTest()`).
- **An order line's name** is the order's to say (`OrderView::lineAt()`), item or charge alike: returns, the
  withdrawal's confirmation, refund emails and the assistant read it there.

**Checked:** a PHPStan rule refuses a public method in `Application` or `Domain` with more than 6 parameters or
more than 3 optional ones. A wide list of optional inputs is how a forgotten one compiled. A method an interface
of the extension API declares keeps the parameters the API gave it: the API changes only by adding.

**Checked too:** jscpd (`.jscpd.json`, in `bin/check js`) refuses a block of 15 lines and 120 tokens or more
found twice in `src` or `assets`, PHP and scripts alike, tests left out. Lines that import (`use`, `import …
from`) are not counted: two routes with the same imports share no logic. It catches a copy word for word, not a
rule written again in other words; that is still the owner's to see. When it was switched on it found the cache
of a list kept for the request written out in six repositories (now `KeptForTheRequest`) and the products,
categories and brands pickers in the coupon and price-rule forms (now `CatalogScope`).

**The rule in other words:** `bin/look-alikes` (PLAN 1205) finds the rule written again in other words, which
jscpd cannot see. It reads each function's body as tokens with local names and literal values blanked out and compares
runs of six tokens: two bodies sharing most of them are one rule with names or a line changed, and a small body
found almost whole in a larger one is a rule written again inline. Runs that many functions share are idiom and
left out of both sides of the share (PLAN 1469): counted on one side alone, as at first, two identical bodies made
mostly of idiom scored 39 % and passed. From the code graph (graphify, pinned in
`tools/code-graph`) it also takes what each function calls and reads: two that share nearly all of it, weighted
to what few functions use, make the same decision however they are written. Pairs join into families, those
spread over files first. `bin/check` fails on a family across files, on the developer's machine only (the
owner's choice: CI does not build the code graph); siblings in one file are only listed. Some look-alikes are
meant to be (one action per route, two payment providers), so `tools/code-graph/look-alikes.toml` names them,
each entry with why, and excuses a pair only when it names both: a new copy still fails. An entry for a copy not
yet fixed names its PLAN row. An entry that excuses nothing any more fails the check, so the list cannot outlive
what it excuses, as a baseline would. Its first run found 32 families across files; 14 rules written twice
became PLAN 1206–1219, among them a page that lost two safeguards its copy keeps (1215).

### 2. Nothing leaves the shop while a transaction is open

A mail, a webhook or a call to a mailing list made inside a transaction cannot be taken back when it rolls back.

- **Mail goes through the queue.** `Mailer::send()` called inside a transaction does not send: it pushes a mail
  job in the same transaction, so the mail is kept or dropped with the data it is about. Outside a transaction
  it sends at once, as now. The queue's table is in the shop's database, so this is one commit.
- **Outbound requests** (`OutboundRequests`) refuse to run inside a transaction: a payment provider is asked
  before the transaction that records its answer, or after it, never in it.
- **Pricing in a transaction asks no one.** Editing an order and taking one by hand price it first with
  `OutsideAnswers::gathering()` on the request, which asks the couriers (rates, offices) and the tax service
  once each and keeps their answers. The request is then sealed, and the pricing inside the transaction reads only
  those answers. A question that was not asked before is a broken contract. It is refused, never sent. The order's
  own stock is checked only in the transaction, and its own coupon uses never count against it, so the two
  pricings ask the same questions.

**Checked:** a contract (decision 9) in `OutboundRequests`; the in-memory transactions of the unit tests keep
the same rule, and so does a test of `Mailer`.

### 3. Two writers cannot overwrite each other; the database holds shared limits

- **Every entity that is changed after it is made carries a version** (`#[ORM\Version]`). Doctrine refuses to
  save a copy someone else changed in the meantime (`OptimisticLockException`). The caller is answered 409, "it
  was changed meanwhile: look again"; the work is not run again (PLAN 1227). An entity that is only ever added is marked `readOnly`.
- **A statement that goes past the entities** (`increment`, bulk updates) adds one to the version too.
- **A limit shared by several buyers** (a delivery slot's orders a day) is one row changed by a conditional
  update (`… SET booked = booked + 1 WHERE booked < limit`): when no row changed, it is full. Two rows that must
  not exist are a unique key.

**Checked:** `FreshEntitiesTest` fails for an entity that is neither versioned nor `readOnly`, and for a
statement on a versioned table that does not move its version. The in-memory stores read the same mapping
(decision 5), so they refuse a stale copy and a second row with one key, as MySQL does.

### 4. A change is whole or not at all

- **Every change runs in a transaction.** The in-memory stores already refuse a write outside one; Doctrine does
  too now: a flush with no transaction open is a contract failure. So a refusal found halfway rolls everything
  back, and "refused, so nothing changed" becomes true.
- **Whole or nothing is tested on the database.** The in-memory stores hold the entities themselves, which the
  work changes in place, so they cannot roll a change back as the database does; a refusal found halfway is
  tested in the integration tests, where the flush contract above holds every change to a transaction.
- **A failed flush no longer poisons the request.** Doctrine closes its entity manager after a failed flush; the
  container's entity manager is now one that is opened again (`ReopenedEntityManager`): the retry, the next job of
  a worker and the next request in the same process each get an open one.
- **One transaction a database handle.** Doctrine shares WordPress's connection, and two of the shop's
  containers can share that handle (one per site on a network whose sites share a server). MySQL's START
  TRANSACTION commits what is open on the handle, so the second container's transaction committed the first's
  work half done. The driver counts transactions per handle, and one begun where another is open is a savepoint
  in it (`WordPressConnection`).
- **A request says what it means.** No "an empty list means everything", no create that quietly overwrites:
  "all" is said by leaving the field out, and a create refuses what exists.

**Checked:** the contract in the flush listener (`FlushInTransaction`); the in-memory stores' own check of a
write outside a transaction; a test of the work after a failed flush (`FailedFlushTest`); a test of two containers on one handle
(`OneTransactionPerHandleTest`).

### 5. The fakes are as strict as the real thing

- **The in-memory stores read each entity's Doctrine mapping** (`MappedKeys`): a second row with one unique key
  fails the unit test as it fails MySQL. `StrictFakesTest` fails for a store of such an entity that does not
  check. (A stale copy cannot happen in memory, where every reader holds the same object: two writers are tested
  as two processes, `AtOnce`.)
- **A port with both a real and a fake implementation has one contract test**, run against the fake in the unit
  tests and against the real one in the integration tests (the search index, the job queue, the gateways'
  answers, the clock). `PortContractsTest` lists them and fails for a fake whose port has none.
- **The integration tests run in a shop whose zone is not UTC** (Europe/Sofia), and the tests of the script host
  functions run under a small memory limit.

### 6. Rights and limits are decided by what is returned, not by the route

- **A view names the right it needs** (`#[Shows(Capability::VIEW_ORDERS)]` on `OrderView`). The responder refuses
  to send a view to a caller without that right, whichever route made it. A route that previews an order under
  Settings can no longer leak one.
- **Script host functions build their output through the budget** (`Context::room()` before, never only after).
  A limit the host enforces is an error a script cannot catch.
- **One rule for time**: text without a zone is read in the shop's zone; moments are stored and compared in UTC;
  dates are made only through the clock.
- **What the caller only says is never trusted as who they are or what they signed**: the shop's own address is
  the signed authority, and stored errors are keyed on proven callers only.

**Checked:** `ShownViewsTest` fails for a view without `#[Shows]`; disallowed calls (decision 8); one test that
gives every host function the largest input the budget allows, in a process with a 128 MB limit, and expects a
budget error, never a crash.

### 7. Admin screens and the storefront share one way to load, save and send

- **Server data on the admin screens goes through TanStack Query** (`@tanstack/react-query`): only the latest
  answer for a key is shown, a save updates the record everywhere it is shown, and a record is one shape whether
  it came from a read or a save (one presenter per record kind on the server).
- **Forms use one `useForm` hook**: the draft, the saved copy, the leave guard and the busy flag in one; a save
  keeps what was typed while it ran.
- **Pickers keep ids**, never names. **Amounts** are `MoneyControl`.
- **The storefront sends through one `send(form, …)`**: locks the form, drops a stale answer, opens it again
  after the browser's Back.

**Checked:** ESLint rules: no `apiFetch` outside the data modules, no `.then(setX)` on a request, no amount in a
plain `TextControl`.

### 8. Calls that belong to one owner are refused elsewhere

`spaze/phpstan-disallowed-calls` (already in use for hooks) refuses, outside the one class that owns each:
`get_the_title()` (the stored name is read raw; only the breadcrumbs and the legal pages show a title to
visitors), `WP_User::set_role()` (the shop's own role is added or removed), `wp_mail()` (the Mailer queues it in
a transaction) and `date_default_timezone_get()`/`_set()` (the zone is the shop calendar's). Tests may set roles
and read titles as a visitor would.

Time has its own rule (`ZonedDatesRule`): in the shop's code, `new \DateTimeImmutable($text)` names the zone the
text is in. `Shared\Domain\ShopTime` is the one reader: `moment()` reads text without a zone in the shop's zone
and keeps it in UTC, `day()` reads a day of the shop's calendar, `kept()` reads a moment the shop wrote itself.

`json_decode()` and `http_build_query()` were on the first list. They are left free: every call reads or writes
data the code checks right after, and their faults found by the review (a script building a query string or
reading JSON past its budget) are bounded where the script host builds output (decision 6).

### 9. Contracts in the code

PHP's `assert()` is switched off on production servers and cannot be switched on from the code, so the shop
does not rely on it. Two kinds of check instead:

- **An invariant** of the shop's data (a refund never above what is left, a stock level never below zero where
  it may not be) throws always, in production too, with a domain error.
- **A contract** of the code (no mail sent inside a transaction, no flush outside one, an entity manager open
  when used) is `Contract::holds($condition, $message)`: in the tests and with `WP_DEBUG` it throws
  (`ContractBroken`); in production it logs the failure with its trace and carries on, so a shop is never
  stopped by a programming mistake it could live with, and the mistake is still seen.

The admin scripts have `invariant()` for the same purpose: it throws in development builds and logs in
production builds.

## What this makes impossible, what it only catches

| Impossible | Caught by a check | Still for review |
| --- | --- | --- |
| A forgotten pricing input; mail for data that was rolled back; one writer silently undoing another; a second row with one key; half a change kept; an order leaked through another area's route; a stale answer shown; a script catching a host limit | A fake that drifts from its port; a broken round trip (export → import, install → uninstall, reprice unchanged); a call reserved to its owner; a copied block | The same rule written twice in other words |

## Build order

1. The checks and the contracts: `Contract`, the PHPStan rules, the flush listener, `MappedKeys` in the
   in-memory stores, `PortContractsTest`, the Sofia zone, `ReopenedEntityManager` (fixes 1, 8).
2. Versions and shared limits (fixes 15, 34, 43, 6).
3. Mail through the queue, outbound requests outside transactions (fixes 38).
4. One pricing request (fixes 4, 11, 13, 14) and the other single owners (3, 7, 9, 10, 35, 36, 37).
5. Views name their right, script budgets, time, callers' claims (20–23, 26, 27, 44, 47–49).
6. Import and export round trips, search, jobs (12, 16–19, 39–42, 45).
7. Admin and storefront on the shared layer (2, 5, 28–33, 52–56).
8. The rest (24, 25, 50, 51, 57), then a fresh review for the four causes above.

## The fresh review, and what it added (PLAN 1118, 1123–1154)

The review found each cause again where the first round had not reached, and each fix closed the cause rather than
the case:

- **One owner:** a shop's money decimals (`SettingsView::decimalsOf()`) and a payment API's minor units
  (`MinorUnits`); what refunding items is worth (`ItemRefunds`, the returns' rule, which the refund form only
  shows); what moving an order to a status does (`Order::move()`, which the approval page reads); who bought a
  product (`Order::isPurchase()`); token digests (`IssuedTokens`).
- **Safeguards that cannot be skipped:** a transaction is the database handle's, so a second container on the
  same handle is inside it; only the shop's transactions satisfy the flush check; what must outlast a rollback
  waits for `Transactions::afterwards()`; files go through `OnceKept`; a rollback in which WordPress wrote lets go
  of its object cache; a queued email waits sealed in its own row and its job names only the row; a job's payload
  is shown through its handler's allow-list; every JSON answer is held to the views' rights.
- **Fakes as strict as the database:** every stored moment is UTC (`UtcDateTimeType`); text longer than its
  column is refused; keys compare as the `_ci` collation does, rows saved with their parent included; the test
  transactions roll back what the stores wrote, record locks and refuse a lock after an unlocked read.
- **Checked before changed:** a unit change converts the catalog in the transaction that saves it; a settings
  file is checked whole before it is written; a courier's booking frees its items only on a sure refusal;
  "everything" is a field left out; the block editor saves the product's details before the post.

What the review's checks could not close without a hand list (which AGENTS.md forbids) stays as PLAN rows: the
real and fake pairs without a contract test, the screens that still put an answer into state by hand, and plain
SQL writes outside the shop's transactions.

## The third round (PLAN 1155–1168, 1017, 1021, 1034)

- **Writes in the transaction.** Every write statement of the plugin passes `StrictMysqli\WritesInTransaction`:
  outside `Transactions::run()` it breaks a contract; migrations and uninstall run `apart()`. Listeners that write
  (`CatalogItemsRemoved`) are sent inside the transaction. A refused commit rolls the object cache back too (1166).
- **Fakes held to the database.** `PortContractsTest` finds every real/fake pair and names the ones without a
  contract; 24 are held, and the first contracts found 21 fakes that differed from MySQL and two real bugs. A row
  removed by a statement is let go with the rows loaded under it (`DoctrineLoadedEntities`).
- **One owner each:** measures in other units (`MeasureConversion`, the SQL written from it, 1167); a request's
  language (`RequestLanguage`, reached through `AskedLanguage`; only a language the shop has, `LanguageTags`,
  1017); whether a product needs choices (`ProductChoices::wantsChoices()`, asked by adding and by the agents'
  catalog, 1021); token digests (`IssuedTokens::digest()`, 1164); the one stock lock, also for money that arrives
  for a closed order (1155).
- **What a request says:** a charge named at 0 is 0 (1158); a provider's id is checked as it arrives, never cut
  (1168); a refund by hand remembers the coupon share it kept back (1157).
- **Shown only as far as allowed:** an error's details pass the same `#[Shows]` check as an answer (1165); each
  job handler says what of its payload and key may be shown (1163).
- **Bound before you build** now covers every package host function (1161).
- **The latest-answer rule follows the answer**, not a setter's name; what an action answers once goes through
  `useAction()` (1162).
- **Reports** mark each customer's first paid order as they write its facts (1034); the mark is kept by a statement
  inside the store's transaction, under the customer's locked orders.

## The fourth round (PLAN 736, 1160 continued, 1169–1181, 1183, 1184)

- **Small services.** `CartService` (15 collaborators) and `CheckoutService` (32) are gone: each job has its class
  (`CartChanges` owns the locked first read, `ProductChoices` whether a product needs choices, `MinimumOrder` the
  least order, `OrderRecording` the lock order). Callers use the class they need; there is no facade.
- **Claims and problems on the shop's connection:** `KeptClaims` (a kernel interface, its Doctrine side in the
  platform) and the problem log after `afterwards()` (1172). The object store opens no transaction of its own, and
  an extension's test is a shop transaction always undone (1173).
- **Tool answers** of the assistant pass the same `#[Shows]` check as REST answers (1174); a script error quotes its
  input by an excerpt (1175).
- **Statements past the entities** reread what the request loaded, keys of several columns too (1184); a refund is
  read locked the first time (1169); a parcel's numbers have a column of their own, which the search reads (1170).
- **Fakes:** 27 ports held by contracts; the coupon, price-rule and price-history fakes refuse writes outside a
  transaction (1171); the contract setup is one trait that makes real orders instead of switching keys off (1183).
- **Paging** from the order last shown, or from the nearer end (`OrderSeek`, 1179); Home reads no queue counts it
  does not show (1180); the buyer's language is kept with the agent's session and carried to the handover (1177).

## The fifth round (PLAN 1160 continued, 1185, 1187, 1188)

- **Contracts for 54 of 124 ports.** They found test versions that sorted, searched or compared text otherwise than
  MySQL (`MappedKeys::contains()` compares letter by letter, as `LIKE` does: "ß" is not "ss" there), accepted
  writes outside a transaction, or did nothing where the store forgets. Three real bugs came with them: a
  back-in-stock request was `readOnly` yet counted its refusals on itself, so it was retried forever (a
  `readOnly` entity is never changed after it is made: one that records on itself carries `#[ORM\Version]`);
  back-in-stock wrote outside a transaction; a payment reminder and its "sent" mark were not one transaction.
- **Checkout in small parts:** the payment and shipping choices (`CheckoutPayment`, `CheckoutShipping`), the
  summary's prices, its questions and an order's addresses have a class each; each refusal lives with its owner,
  in the same order as before.
- **Claims:** one list of their prefixes (`ClaimPrefix`); a clean-up deletes only rows named as a claim is named,
  never all that match a prefix (an allow-list); run-out claims are cleared daily.
- **Scripts read the shop's lists in parts** (`Categories::slice()`, `AttributeSets::slice()`, API 38): a run stops
  at its room before the rest is read.

## The sixth and seventh rounds (PLAN 1160 finished, 1189–1197)

- **Every port with a real and a test version has one contract run on both** (124; mailing lists are an add-on's
  kind of provider and have none). The contracts found well over a hundred test versions that differed from the
  real thing. Four of them were security drift: the rights, nonce, rate-limit and staff-role fakes allowed what the
  site refuses, so a test of a refusal passed whatever the code did. A fake never allows more than its real side.
- **"Now" is the clock's** (`ClockedNowRule`), and a transient goes through `Transients::keep()`, which refuses
  0 seconds (WordPress would keep it for ever).
- **A pattern's `$` lets a trailing line break through:** `"EUR\n"` passed as a currency. Anchor with `\z` or `D`;
  a currency code is checked only by `Currency::isCode()`.
- The translations table is written in the caller's transaction; option-backed test versions roll back with a
  failed transaction but do not refuse a write outside one, as their real side does not.
