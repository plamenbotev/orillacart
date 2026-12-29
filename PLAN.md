# OrillaCart 2 — plan

What is to be done, what waits and what is put off. What is done is in [docs/plan-done.md](docs/plan-done.md), by the same
numbers; how the plugin is built is in [docs/architecture.md](docs/architecture.md).

Status: 🔄 in progress · ⬜ to do · 📝 needs a design approved before building · ➖ not now. A row that is done moves to the
end of `docs/plan-done.md`, marked ✅, in the commit that does it.

## To do

| | # | P | What |
|---|---|---|---|
| ⬜ | 217 | P3 | Later: a catalog shared by a network's language sites, one stock |
| 📝 | 694 | P3 | Extensions add capabilities ([design 75](docs/designs/75-shoppers-agents.md)) |
| ⬜ | 957 | P3 | Opengrep over the codebase: the user runs it (the permission classifier refused installing semgrep here); its findings become rows |
| ⬜ | 1178 | P3 | Left by 1021: an agent cannot pass on the buyer's answers (a gift note) or choices (a bundle's parts, a text to print); a protocol extension of the shop's own would carry them. Deferred by the owner (2026-12-29); it needs a web address its description is published at, not chosen yet |
| ⬜ | 1449 | P3 | Later, once a shop uses two or more live couriers (decided 2026-12-29): the checkout calls all its live couriers asynchronously, at the same time, and waits once. Measured 2026-12-29: it asks them one after another, and a script adds 1 ms to a courier's answer, so three couriers that take 0.4 s each hold a new address or cart for 1.24 s where 0.42 s would do (the answers are then kept ten minutes). A shop with one live courier gains nothing. Two scripts may not be half done at once, as a script's limits are one set for the process (`Ops`): either those limits move into the run, or a courier says its request and reads its answer in two functions, and the shop sends all the requests together. Each request stays held to today's rules (hosts granted, public addresses only, counted). A script sending several of its own at once (`http.all([…])`) could use the same sending |
| ⬜ | 1494 | P1 | An erased customer's answers stay on their order in the shop's own wording, which staff see, and their account number on the carts they left. Both go with the erasure |
| ⬜ | 1495 | P2 | A courier is told each parcel of a split order is worth the whole order, before discounts; and in a shop that measures in metres many tiny items have no volume. The declared value is what the customer paid for the items sent, tax included (decided 2026-12-29) |
| ⬜ | 1496 | P2 | A customer's data file leaves out store credit, linked assistants, invoices, groups and parts of their orders; the manager can read "nothing found" after something was erased; and nothing tells who adds a table with personal data that it needs both |
| ⬜ | 1497 | P2 | With a courier that finds its offices by city, the pickup points differ between checkout, the order screen and the check of the order. The city goes along everywhere |
| ⬜ | 1498 | P2 | The delivery page, a product's delivery date and the setup check promise what checkout does not give: rates to one state read as the whole country, and couriers that are switched off count |
| ⬜ | 1499 | P2 | Tracking stops for newer parcels once 1000 older ones never report anything new: one asked about without news goes to the end of the line |
| ⬜ | 1500 | P2 | An invitation goes out in the staff member's language, and the answer to a withdrawal whose order is not found in the site's, not the customer's |
| ⬜ | 1501 | P2 | "Send me a test" and "Send again" say sent for a test order whose email is held back; four emails the server can send again are not offered; the staff's welcome lacks the link to set a password it is said to have |
| ⬜ | 1502 | P2 | A copied product loses backslashes, its linked products and whether reviews are open; the products file has no tax group, shipping class, price visibility or download limits. A copy keeps them, and the file gets the columns (decided 2026-12-29) |
| ⬜ | 1503 | P3 | Variations of a product that is no longer sold are listed as low in stock |
| ⬜ | 1504 | P3 | The assistant asks about a coupon for "category 14" without its name, takes any file as a category's picture, shows three groups of tools under internal names, and working out a refund counts as a change |
| ⬜ | 1505 | P3 | The add-on guide says waiting jobs of an erased person are removed, which they are not; two comments name what does not exist, and the list of emails is short of a dozen |
| ⬜ | 1506 | P3 | Seven mail jobs each repeat the rule for trying again, and three methods copy every field of a product to change a few |
| ⬜ | 1507 | P3 | About 1,600 lines of tests prove nothing more: scripts that need the old plugin, ten package stores beside a shared one, set-ups written out again |
| ⬜ | 1508 | P3 | A translated product page shows the barcode and part number of the translation; they come from the original, as the price and SKU do, and upsells stay a language's own (decided 2026-12-29) |
| ⬜ | 1509 | P3 | A coupon use keeps an erased customer's account number, so a coupon for one use stays used; the privacy text does not say so (kept, decided 2026-12-29) |
| 📝 | 1510 | P3 | Erasing a person searches their order's notes for their name, email, phone and street, which can miss some and harm others. Notes staff typed are told apart from the shop's own and emptied, without a search |
| ⬜ | 1204 | P4 | The language contracts pass with English and German in Polylang. CI caches its ZIP by version and checks it on every run. WPML still needs a licensed installation with two languages |
| ⬜ | 1490 | P4 | 172 database migrations become one, once, when the tables are settled and before the first shop goes live |

## Not now

### Updates on a network (2026-10-28)

| | # | P | What |
|---|---|---|---|
| ➖ | 210 | P3 | Not now (decided 2026-10-28: not a problem at today's sizes). An idle network worker builds every shop and runs a claim on each, every round. When a network grows large: one query per few hundred sites asking each `{prefix}orillacart_jobs` whether anything is due, with the claim's own condition and lane filter (and `index_jobs` if the worker serves it), then switch only into those; the shop list read with direct queries instead of every site's options; sleep only when the whole network is idle. Measure an idle and a busy round on a few hundred test sites first; keeping recently used shops built only if building them shows up in that measurement; a network-wide "work waiting" table only for tens of thousands of sites |

### Review of 9b4683d3 (2026-11-10)

| | # | P | What |
|---|---|---|---|
| ➖ | 519 | P3 | Kept as it is. `PrivatePages::hold()` buffers every front-end page until the end, so a Cart or Checkout block outside the content (a sidebar, a footer, a pattern, the theme's PHP) can still send the no-cache headers; which pages have one cannot be known before they render. A classic theme loses its early flush (the first byte waits for the whole page); a block theme renders the whole template before any output anyway. To look at again if a shop measures it: hold only where a shopper's block was seen before, or a filter for themes that never place one outside the content |

### Shoppers' agents: the Universal Commerce Protocol (2026-11-13)

| | # | P | What |
|---|---|---|---|
| ➖ | 685 | P1 | Agents that pay: design ([design 75](docs/designs/75-shoppers-agents.md)). Written 2026-12-17 as [design 77](docs/designs/77-agents-that-pay.md); not now (the owner, 2026-12-24): agents do not pay at all until the shop has a userbase and a community; 686–690 wait with it |
| ➖ | 686 | P1 | Payment handlers in the profile ([design 75](docs/designs/75-shoppers-agents.md)) |
| ➖ | 687 | P1 | Placing the order from the session ([design 75](docs/designs/75-shoppers-agents.md)) |
| ➖ | 688 | P2 | Google Pay ([design 75](docs/designs/75-shoppers-agents.md)) |
| ➖ | 689 | P2 | AP2 mandates ([design 75](docs/designs/75-shoppers-agents.md)) |
| ➖ | 690 | P3 | More payment handlers ([design 75](docs/designs/75-shoppers-agents.md)) |
| ➖ | 691 | P3 | ACP: the product feed ([design 75](docs/designs/75-shoppers-agents.md)) |
| ➖ | 692 | P3 | ACP's checkout endpoints ([design 75](docs/designs/75-shoppers-agents.md)) |

### Extensions and OrillaScript as a companion plugin (design 81, 2026-12-22)

| | # | P | What |
|---|---|---|---|
| ➖ | 1248 | P2 | The libraries only the companion needs (the PHP parser) shipped with it, renamed so they never meet another plugin's copy |
| ➖ | 1250 | P2 | The core alone installs and passes its tests, with no companion on the site; the layer rule that no core code names the companion's is in place (`deptrac.companions.yaml`) |
| ➖ | 1252 | P3 | What the admin sees without the companion: no Extensions menu; with it at another version, a notice saying which to install |
| ➖ | 1253 | P3 | Uninstalling the companion removes its tables and files; the core keeps the shop's own data |
| ➖ | 1254 | P3 | Docs: the guide, the reference, the generated pages and the book's script course move to the companion's docs; the core's docs name it |
| ➖ | 1255 | P3 | The VS Code extension talks to the companion's routes; its docs say it needs the companion |
| ➖ | 1256 | P3 | Release: both zips built and signed from one tag; the readme of the core names the companion without offering to download it (guideline 8) |
| ➖ | 1257 | P3 | Ask the directory's review team (plugins@wordpress.org) about the core before submitting it |
| ➖ | 1259 | P2 | Ask the review team whether the core's Twig template editor (emails, storefront; sandboxed) counts as code insertion; move it to the companion if it does |
| ➖ | 1260 | P2 | A check that what companions use of the core does not change within a minor series, as the add-on API's check does, so a fix release of the core never switches a companion off |
| ➖ | 1274 | P2 | A container for each plugin joined by a registry: not done (2026-12-22, easiest to secure). It would make hundreds of core services public; one container per request, compiled at release, keeps them private and runs every check when it is built |

### What extensions show (design 83, 2026-12-22)

| | # | P | What |
|---|---|---|---|
| ➖ | 1290 | P3 | File uploads from an extension's frame: put off by the owner (2026-12-22), since a stranger's file stays on the server; what it needs first is in design 83, "Put off" |

## Waiting on others

- 26 Carrier integrations such as DPD (2026-10-18): not now. DPD was the example that shaped the extension API (27); couriers' add-ons come later, on that API.

- PayPal against the real sandbox: needs sandbox credentials.

## Deliberately not carried over

Per-file prices and choosing which files to buy; download limits multiplied by quantity; editing the country list (ISO
3166 comes complete); SEO fields (SEO plugins do this); image size and template settings (WordPress image sizes and
theme templates); the old and/or/not shipping operators (replaced by item 17); shipping groups that affected nothing
(replaced by item 15). Each variation as its own card in the shop's lists (1.x "List variations in categories"): skipped (2026-10-21).
