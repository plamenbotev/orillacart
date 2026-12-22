# 84. Other companies' plugins: the core stays closed, the public API is the way in

Status: agreed in outline 2026-12-22, being built (PLAN 1293–1315). Built: only OrillaCart's own companion joins the core (1293); one
plugin's failure stays its own (1295); `add()` and the attribute for events (1294);
background work (1296);
routes and staff rights (1297);
"May I?" questions (1299);
more events of the shop's (1298);
admin screens (1301);
a plugin's own tables, and saving together with the shop (1302);
personal data (1303);
events of a plugin's own (1300);
facts of the shop and of the page shown (1309);
jobs that give up, limits, safe calls out, sealed settings (1310);
the shop's cleaning of HTML and SVG, with word of what it took out (1311);
routes finished, and the assistant (1312);
words the owner translates (1313);
a plugin's own event as a webhook (1315);
the store for what plugins keep (1308);
the starter plugin, with a container of its own (1304);
the routes of OrillaCart Extensions and of scripts (1305, in part);
of Extensions' move, the small things it now has of its own: its refusals, amounts, words, signatures and cache folder (1305);
of Extensions' move, the small things it now has of its own: its refusals, amounts, words, signatures and cache folder, and its work in the background, the events it hears and its line on Home, by the public API (1305);
of Extensions' move, the small things it now has of its own: its refusals, amounts, words, signatures and cache folder, and its work in the background, the events it hears and its line on Home, by the public API;
and its own hooks, slots, block, commands, health checks and uninstall.php, by WordPress (1305);
the extensions' own data in tables of their own and in the public store (1314).

## Why

Plugins of other companies are to be the main way to extend the shop. The way a companion joins (design 81) does
not serve them: its services are added to the core's container, so each set of active plugins is a container of its
own (ten plugins make 1,024 sets), a plugin's mistake can stop the whole container from being built, and a plugin
that may use any class of the core breaks when the core changes inside.

## The rules

1. **The core's container is for the core and OrillaCart Extensions only.** A release compiles two: the core alone,
   and the core with Extensions. No other plugin registers a service in it or takes one from it. In the end not even
   Extensions does ("The companion goes last", below), and one container is left.
2. **Other plugins give and take only through the public API**, `OrillaCart\Extension`: versioned, and changed only
   by adding. What the registry hands out (`orders()`, `emails()`…) is made by the core's container behind it.
3. **How a plugin makes its own objects is its own business**: with `new`, or with a container of its own, built and
   shipped with it. What the registry hands out can be services of that container, so its classes ask for the shop's
   `Orders` or `Emails` in their constructors as for its own; a small helper names them for the plugin (PLAN 1304).
   They are the public API's types and nothing else: no container reaches the core's inside, nor another plugin's.
   Two plugins that work together do it through events of their own (1300).

A plugin can add to the shop, influence what the shop decides where the shop asks, and replace the parts made to be
replaced (a tax service, templates). It cannot replace a service inside the core or change the core's tables. What
a company needs and the API lacks becomes a new place in the API, open to every plugin.

This keeps the core free to change and plugins apart. It is no sandbox: a WordPress plugin is trusted by whoever
installs it, and PHP can reach anything. Only script extensions are locked in.

| Who | How | Trust |
| --- | --- | --- |
| The shop's owner, the AI assistant | Script extensions | A sandbox |
| Other companies | PHP plugins on the public API | Trusted by whoever installs them |
| OrillaCart | The Extensions companion, until it moves to the public API | Part of the shop |

## What the API has, and what it lacks

It has (version 38) payments, shipping, prices, fees, cart rules, checkout fields, taxes, e-invoices, mailing lists,
blocks, page slots, columns and filters of lists, assistant tools, Home, templates, and reading and making orders,
products and customers. Seventeen WordPress actions announce what happened, after it is saved.

It lacks the following. The code shows the intended shape, not final names.

### Attributes of our own

The shop cannot read a plugin's Symfony attributes: its own Symfony is renamed in the release, and its container does
not know the plugin's classes. So the API has attributes that belong to it and do not change with a library:

```php
final class Appointments
{
    #[OnEvent(ShopEvent::OrderPaid, background: true)]
    public function book(int $order): void { … }

    #[Route('GET', '/bookings/appointments', Access::ViewOrders)]
    public function list(): array { … }

    #[Every(Interval::Daily)]
    public function remind(): void { … }
}

add_action('orillacart_extensions', static function (Registry $shop): void {
    $shop->add(Appointments::class, static fn(): Appointments => new Appointments());
});
```

The shop reads the class's attributes and asks for the object only when something calls it. Attributes are for
events, routes, jobs and schedules; gateways, couriers and the like stay objects with an interface.

### Events

- **More of them**: shipments, returns, customers, invoices. Each is a promise, so they are chosen, not all opened:
  a shipment booked and delivered, an order ready to collect, a return's status, an invoice and a credit note issued,
  a customer registered and deleted. A return has one event with its status, as an order has.
- **In the background**: a handler that runs in the shop's queue, is tried again when it fails, and shows in the
  jobs screen. Its job names the plugin and what it handles; what it carries is shown only as far as the plugin says.
- **"May I?" questions** before a change, such as deleting an order. The answer is yes, or a reason to show. It is
  asked inside the change, so it may not call out. A plugin that fails to answer counts as a no, said as such.
  Built (1299) for three: deleting an order, someone cancelling an unpaid one, and deleting a product for good. Not
  asked where the law or the money decides (erasing a person, a withdrawal, a payment's outcome, a refund) nor when test
  data is removed. Background work leaves what is refused and goes on. Not opened, until a plugin needs it: changing an
  order's address or items.
- **A plugin's own events**, declared once with the names and kinds of their values. Script extensions and other
  plugins can then listen to them as to the shop's, and the assistant can list them. They are WordPress actions named
  `orillacart_addon_…`, so a plugin's name never meets one of the shop's, now or later. A plugin hears one by an
  attribute of its own, `#[OnAddOnEvent('…')]`: `OnEvent` takes a `ShopEvent`, and the API changes only by adding.
  As a webhook (1315): only an event that says so, since its values then leave the shop. The owner picks it on the
  webhooks screen, and what is sent is queued with the change, as for the shop's own. Test orders are told to none.

### Routes, admin screens, tables, personal data

- **Routes** under the plugin's own prefix. Each names who may call it, with the shop's rights or
  the plugin's own; one that names no one is refused, and a public one that changes something is rate limited.
  As finished (1312): closed to API keys unless the route opens to them, and never the assistant's unless it says so with a
  `#[Tool]`. The assistant's call goes through the shop's HTTP kernel as its own routes' do. A route answers a status, a
  file, a text or a redirect; its headers are an allow-list. OrillaCart Extensions uses nothing else (1305): its own
  routes are under `/addons/extensions/…`, the routes scripts declare under `/addons/x/<extension>/…`. For it the API got a
  refusal with a code, a public route that counts its callers itself, a redirect to hosts the plugin names, and a tool that
  takes a file or runs code.
- **Words the owner translates** (1313): a plugin says which of its things have words; the shop keeps the translations in
  its own table under the plugin's name for them, gives them to WPML's translators and takes them back, and shows them
  under Settings → Advanced. Script extensions are one such plugin, with a screen of their own.
- **Staff rights** of the plugin's own, such as "Manage bookings" (decided by the owner, 2026-12-22): named under the
  plugin's prefix, listed on the roles screen beside the shop's, and held by no role but the full manager's until the
  owner gives them. A plugin cannot change or give out the shop's own rights.
- **Admin screens** in the Shop menu, naming the right they need and their script.
- **Tables** of the plugin's own, below.
- **Personal data**: what the plugin holds of a person joins the shop's export and erasure. As built (1303): it is erased
  in the shop's transaction, person by person and order by order, as the shop's own areas are. A failure undoes that step
  of the erasure and leaves the request open. The shop's part is not kept alone: its orders would no longer be found by
  the person, so what the plugin holds with them would never be asked for again.

### What a plugin keeps

Decided with the owner, 2026-12-22. A plugin keeps its data in the shop's store, unless it needs what only a table of
its own gives:

| It needs | It uses |
| --- | --- |
| Fields of its own on an order, a product or a customer | The store (1308) |
| Objects of its own, such as bookings or tickets, that may belong to one of these | The store (1308) |
| "No two alike", reports that join or sum much, records over 64 KB, millions of them | Tables of its own (1302) |

The store is the one script extensions have had since design 56, moved out of the companion: declared fields, the
indexed ones filtered and sorted by the database, pages, counters, a version against two writers, foreign keys to the
order or product, the shop's transaction, and the shop's export and erasure of a person without a line by the
plugin's author. Scripts and PHP plugins use the same one, each seeing only its own.

It moves first, with no change in what it does, so the scripts' tests prove it; then PHP plugins may use it. A plugin
may name a class of its own for an object: the store fills it when it reads and saves it back.

Doctrine is not exposed, nor an object mapper over a plugin's own tables. A plugin that shared the shop's entity
manager could stop the shop from saving (a failed save closes it) or save the shop's half-made changes, and every
plugin would hold the shop to one version of it. A mapper with attributes of our own can come later, if the starter
plugin or Extensions shows that the store and SQL leave a gap: a promise made is not taken back.

As built (1308): `Registry::store(new StoreDeclaration('bookings', __FILE__, …))` answers a small `Store`: `fields()` and
`setFields()` on the shop's records, and `objects()` or `objectsOf(Appointment::class)` for its own. A plugin's field is its
own until it says that staff see or change it, that templates print it, or that shoppers filter by it. A class is
checked when the plugin registers. An update takes the object as it was read, so no change is written over.

As built (1314): OrillaCart Extensions uses that `Store` as any plugin does. For it, and for every plugin with parts of its
own, the store learned parts (`StorePart`, `StoreParts`): each script is one, so a script and a plugin of one name never
meet. It also learned days, money, longer texts, a field's help, default and check, and `Objects::locked()`. A script's
looser ways are Extensions' own work: an update holds the object and then changes it, and names or values the store does
not take are turned into ones it does and back. A test undone needed nothing new: a throw inside the public
`Transactions::run()` takes everything back.

### A plugin's tables

A plugin gives numbered steps of SQL when it registers. The core upgrades first, by itself, as now; then each plugin,
under the same lock and with the same walk through a network's sites. The shop keeps the last step each plugin
finished on each site and runs the newer ones. A step that fails leaves that plugin alone off, with the reason in the
admin, and is tried again from there; the shop's own upgrade does not count as failed, as it does today for a
companion's. Table names carry the site's prefix and the plugin's. A step makes one change, since MySQL cannot take
back half of one. Deleting the plugin removes its tables, unless the owner keeps them. No Doctrine is needed.

As built (1302): `Registry::tables(new Tables('bookings', __FILE__, [1 => …]))` answers a small `Database` for the
plugin's own tables, or throws and so leaves the plugin out while a step has not run. The steps run where a plugin
registers, so whoever comes to a site first brings it up; one option that WordPress loads anyway says what is done, a
hash for each step, so nothing is asked of the database when nothing is new. The walk through a network runs them after
the shop's upgrade, and begins again when a plugin that is on for the whole network brings new steps. The names are
`{site}orillacart_addon_{plugin}_{table}`: under the shop's prefix, so that they lie on the server the shop's tables of
that site do and go when the shop's data goes, and never meet a table of the shop's. The plugin gives its main file,
so its tables are known when WordPress says it was deleted; its code is gone then.

What a plugin saves together with a change of the shop's must be saved with it or not at all, so the API also has an
official way to join the shop's transaction, with its rules: nothing leaves the shop inside one.

As built (1302): `Registry::transactions()->run()`. The shop's Doctrine uses WordPress's own connection, so on most
sites a write through `$wpdb` is in the transaction too. Under a database drop-in that spreads tables over servers
`$wpdb` picks a connection for each query, and nothing holds it to the shop's. It also answers `false` where the shop's
connection throws, so after a deadlock, which undoes the whole transaction, later writes would be kept on their own. So the plugin writes through the
`Database` it was given, which is always on the shop's connection, and the docs say so.

### One plugin's failure stays its own

A plugin that threw while registering used to keep what it registered before, so half of it could run. Now it is
taken in whole or not at all: a failure leaves all of it out, is logged, and shows in the admin (Shop → Status → Problems). A failure in a
handler is logged under the plugin and stops neither the change that was announced nor the other plugins.

### The companion goes last

OrillaCart Extensions registers about 160 services in the core's container, uses about 30 of the core's and joins the
core in about 30 places (counted on the built container, 2026-12-22). Most of those places are what this design adds
to the API: routes, jobs, screens, tables, personal data, events. Once they exist, Extensions moves onto the API with
a container of its own, as any plugin would, and the companion mechanism is removed: the manifest, the module, the
second compiled container and the building of containers on a site for it. This also proves the API complete.

**What it uses, counted 2026-12-22:** 206 of the core's classes: 93 of the public API and 113 of the core's inside.
Of those 113, 42 have their answer in the API already, 45 need an addition, 18 become a few lines of its own and 8
are not needed. The owner decided the same day that this is done in full, with no lasting exception: first the API,
then the container of its own.

1. **A list that only shrinks** (1307). A check names the inside classes Extensions still uses and refuses a new
   one; each row below takes names off it. At the end the list and the check's exception are gone.
2. **What the API lacks**, each made for every plugin and then used by Extensions:

   | PLAN | Addition |
   | --- | --- |
   | 1308 | The store for what plugins keep: fields on the shop's records, and objects of their own ("What a plugin keeps", below) |
   | 1309 | Facts of the shop (currency, decimals, language, an amount as text) and of the page shown |
   | 1310 | Jobs finished (fail now, what the jobs screen may show), rate limits, safe calls out, sealed settings |
   | 1311 | The shop's cleaning of HTML and SVG, with word of what it took out |
   | 1312 | Routes finished: known at run time, with a status, headers, files or a redirect, closed to API keys; and how the assistant may use one |
   | 1313 | Words of a plugin's own that the owner translates, WPML and Polylang included |
   | 1315 | A plugin's own event as a webhook, said where the event is declared and picked by the owner on the webhooks screen |

3. **Its other data** (1314): of its seven tables, records and fields are the shop's store by then (1308). The other
   five are made by steps of its own and written in plain SQL through `Data\Database`, in the shop's transaction, in
   place of the core's Doctrine. No shop is live, so no data moves.
   As built: `ExtensionTables` gives the steps and is the first of Extensions' registrants, since those after it read
   which extensions run. While the tables are not ready no extension runs, their screens say so, and the shop goes on.
   Its records and fields go through the public store ("What a plugin keeps", above).
   An extension is one object with its files, held once in a request; a save of a copy changed meanwhile is refused.
4. **The container of its own** (1305), and the companion mechanism is removed: the manifest, the module, the
   second compiled container, and the building of containers on a site.

Settled with it:

- **No exception stays**, the words the owner translates included, though nobody else asked for those yet.
- **A plugin's table may refer to `orders` and `products` by their id**, with a foreign key: what belongs to an order
  goes with it in the same moment. Those two names and their `id` are promised; nothing else of the shop's tables is.
- **Money stays texts in the API** ("12.50"), with a currency beside it where the store keeps it. The script language needs exact amounts inside, so Extensions brings a
  money type of its own; one set of cases tests it and the core's.
- **The frame's host script stays the core's**: its block editor uses it for any plugin's block.
- **The routes of scripts move under `/addons/…`** as every plugin's, now, while no shop is live.

### The starter plugin

As built (1304): `examples/orillacart-bookings`, a plugin of another company as one would be written, tested with the shop.
Its appointments are in the shop's store and "one booking for each time" in a table of its own; `Appointments` keeps the
two, the reminder and its event in one transaction. Its container is Symfony's, compiled for a release by a script of its
own. The helper is `Parts::all()`: a list of types and the registry's methods that give them, so it serves any container
and a compiled one. The registry is the one thing put in from outside, and a part is made when something first needs it.
A test holds the plugin to `OrillaCart\Extension` alone.

## Order

1. Close the companion route (1293).
2. Attributes and whole-or-nothing registration (1294, 1295), which the rest is built on.
3. Background work, events and routes (1296–1300).
4. Screens, tables and personal data (1301–1303).
5. The starter plugin (1304), begun with step 2 and grown with each part, so each is tried from outside.
6. The list that only shrinks (1307), then the store (1308), which the starter plugin shows.
7. What else the API lacks (1309–1313, 1315).
8. Extensions' other data (1314), then its own container, and the companion mechanism goes (1305).

## Rejected

- **A container for every set of plugins**, shipped or built on the site: the sets double with each plugin, and one
  plugin's mistake stops them all.
- **A container for each plugin, joined to the core's** (PLAN 1274): plugins would still take the core's own
  services, and every place that collects routes, jobs or screens would have to join containers.
- **One container that searches several**, each plugin's behind the core's (a composite PSR-11 container): the sets
  no longer multiply, but every plugin could take the core's services and other plugins', which is what this design
  ends. Symfony wires constructors and gathers tagged services while it builds one container, so neither would work
  across them, and where two containers have the same name the first silently wins.
- **An open core**, where a plugin may replace any service: every update becomes a risk to the shops that run it,
  and what protects money and stock could no longer be promised.
