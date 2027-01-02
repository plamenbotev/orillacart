# 78 · Staff rights, for people and for their keys

Status: built (2026-12-17). PLAN items 1042 (this page) and 1043–1050 done. Where the owner said "the most
secure approach", the stricter reading was built: see "As built" at the end.

Everything in the shop's admin asks for one right, `manage_orillacart`: 281 routes, every screen. Whoever may
ship an order may also refund it, change prices, read every customer and install code. An API key, and so an
assistant, is its maker in full, narrowed only to "read only" or not. This page divides the shop's work into a
few rights, gives roles made of them, and lets a key be given a role of its own.

## Decisions

**A few rights, each a WordPress capability.** Each has a way to look and a way to change:

| Right | Looking (`orillacart_view_…`) | Changing (`orillacart_…`) |
| --- | --- | --- |
| `orders` | Orders, shipments, returns, invoices | Take, edit, ship, cancel; record returns; send invoices |
| `refunds` | (with orders) | Give money back: refunds, store credit, marking paid by hand; and saying in any other way that an order with a gift card in it is paid |
| `customers` | Customers, their addresses and notes | Edit, group, export, erase |
| `catalog` | Products, stock, price rules, attribute sets | Edit them, import, export |
| `marketing` | Coupons, automatic discounts, gift cards, newsletter | Make and change them, issue gift cards |
| `reports` | Home's figures, reports, their exports | (nothing to change) |
| `settings` | Every settings tab, Status, background jobs | Change them, payment methods and their keys included |
| `extensions` | Extensions and their code, API keys, webhooks, the assistant's setup | Install and enable code, make keys; read what an extension's runs touched (recordings, run log, its records), which holds customers' data and what it was given |

Changing includes looking. `extensions` runs code in the shop, so it amounts to every other right: the screens
say so where it is given.

**`manage_orillacart` stays, and means all of it.** A caller who holds it passes every check, as today. So an
add-on's route, a route nobody has moved yet, or anything new that names no narrower right is open to full
managers only: forgetting to name a right closes, never opens. One more capability, `orillacart_staff`, means
"works in this shop": it shows the Shop menu and Home (without figures, unless `reports`).

**Every route names its right and whether it looks or changes.** `#[Route(…, capability: …)]` takes one of the
rights above. It is said for each route, not guessed from GET or POST: pricing a draft order is a POST that
changes nothing, and a customers' export is a GET that hands out personal data. A unit test lists the routes
and fails for one that names no right, as the checks already hold routes to naming a capability.

**The roles the shop ships.** WordPress roles, given on WordPress's Users screen as now:

| Role | Holds |
| --- | --- |
| Shop manager | Everything (`manage_orillacart`), as today |
| Order desk | `orders`; looks at customers and the catalog |
| Order desk with refunds | The same, and `refunds` |
| Catalog editor | `catalog`; edits the site's product pages |
| Marketer | `marketing`; looks at the catalog and reports |
| Bookkeeper | `reports`; looks at orders, with invoices and exports |

**The owner makes others.** Shop › Settings › Advanced › Staff roles lists the roles with a tick for each right,
looking or changing, and "Add a role". Which staff the shop has is the shop's policy, so it is a setting, not
a list in the code. Shipped roles can be changed and put back as shipped. Only a full manager opens this
screen, and nobody gives a role a right they do not hold themselves.

**The roles are kept with the shop's data.** Deleting the plugin removes the roles from WordPress. When the shop
keeps its data (Settings › Advanced), the narrower roles as the owner left them and the roles they made are kept
in the option `orillacart_kept_staff_roles` and made again on the next activation, so staff find their roles as
they were. Only the shop's own slugs are made again, each with nothing but reading, what it is shipped with of
WordPress and the shop's rights. When the shop removes its data, nothing is kept.

**The screens follow the rights.** A menu item shows when its screen's "looking" right is held. On a screen,
what the user may not do is not offered: no Refund button without `refunds`. The server decides; the screen
only avoids offering what would be refused. A refusal says which right is missing, in plain words.

**A key has a role.** Making a key (Integrations › API keys, and the consent page an assistant connects
through) asks "What may it do?": one of the roles, with "Everything I may" as one choice, and, as now, read
only or not. At every call the key may do what its role allows and its maker may do and, if read only, only
look: the three together, checked then, not when the key was made. So:

- a key never does more than its maker, and loses what its maker loses;
- a Catalog editor can make a key, and it is at most a catalog editor;
- a role edited or removed changes its keys at the next call; a key whose role is gone may do nothing.

**An assistant sees only its tools.** The MCP server lists the tools whose routes the key may call, so an
order-desk assistant is not shown "change tax rates" to try. The allowances (what it does without asking,
design 49) stay as they are and apply within that. `Tool::CODE` tools need `extensions`.
The tools for products' texts, pictures and categories ask for the catalog's right, as WordPress's own product editor
does (PLAN 1388); a picture is added only by a role that may add to the media library.

**The rest of what acts as staff.** WP-CLI acts as the manager it names, as now. Webhooks and the assistant's
approval page need what they need today. Shoppers' agents and buyers' links (designs 75, 76) are customers,
not staff: nothing here touches them.

**Add-ons.** The extension API adds, changing nothing that exists: a route, an admin page and an assistant tool
of an add-on may name one of the rights (default: full managers, as today). An add-on's own rights are not in
this design.

**Shown where it matters.** The change log already names who changed what; it adds the key's role. Status gets a
check: "N people can install code in this shop", worth a look when more than the owner.

## Build order

| # | Piece |
| --- | --- |
| 1043 | The rights, `orillacart_staff`, and the check that a full manager passes everything; the test that every route names a right |
| 1044 | Each of the 281 routes named, module by module, with a test per right that a role without it is refused |
| 1045 | The shipped roles, made on activation and removed on uninstall |
| 1046 | The screens: menu items, and actions not offered without their right |
| 1047 | Settings › Advanced › Staff roles |
| 1048 | A key's role: stored, chosen when made and on the consent page, checked with its maker's rights at each call |
| 1049 | The assistant's tool list by the key's rights; the role in the change log; the Status check |
| 1050 | The extension API: a right on add-ons' routes, pages and tools (a new API version) |

1043–1045 make the division real; 1048–1049 bring it to keys and assistants and can follow at once. The book's
solution 11 (staff) and chapter 19 (the assistant) change with them.

## As built

Where this page left a choice, the stricter one was taken (the owner's word, 2026-12-17).

- **A key is its role and nothing of WordPress beyond it.** The role's capabilities are an allow-list for every
  question WordPress asks about the key's user, not only the shop's rights. An administrator's key is at most a
  Shop manager: no plugins, users or WordPress settings. One tool set asks about the person instead: the shop's six
  page templates may be changed when the key's maker may edit the theme
  ([design 85](85-templates-through-the-assistant.md)); the key still holds no such right.
- **Only the shop's own roles can be a key's.** "Administrator" or "Editor" is refused. There is no
  "Everything I may": the widest is Shop manager.
- **No role is chosen for anyone.** The API refuses a key without one; the screens start at "Choose".
- **Making a key, or connecting an assistant, needs the extensions right**, so it stays with those who could
  already run code. The key still never exceeds its maker, which matters when its maker is later given less.
- **Keys from before** are held to Shop manager by the migration, which is what they were, less WordPress's own.
- **A few routes stay a full manager's**, each listed with its reason in `RouteRightsTest`: the change log,
  removing the test data, the sample data, the settings archive.
- **One setting stays a full manager's**: whether deleting the plugin also deletes the shop's data. The settings
  route keeps the settings right, and `SettingsService::update()`, which every way of saving settings goes
  through, refuses a request that would change that one choice for anyone else; left out, it stays as saved.
- **Home needs the reports right**: it is figures and recent orders. Others land on their first screen.
- **Newsletter settings are settings**, not marketing, and group names, tax group names and shipping classes can
  be read by any staff, since the screens of several rights list them.
- **An extension's fields on a record** are changed by whoever may change that kind of record.
- **A refusal tells staff it is their role**; a customer is told only that it is not allowed.

- **A screen says when its user may only look** (1046): the page is told, from the right its changes need, and
  shows "Your role lets you look at this screen, not change it." The orders list and an order then offer no
  changing action; elsewhere a refused action answers with the plain message. The server decides either way.
- **Staff roles are a full manager's, logged in** (1047): Settings › Advanced › Staff roles changes the narrower
  roles and makes the owner's own (slug `orillacart_role_<8 hex>`, known by that shape). A role is made of the
  shop's rights by an allow-list: nothing of WordPress, not everything, not being staff alone. No key can call
  these routes' tools (they are left out of the assistant). A role someone has is not removed; a shipped role
  is never removed, and can be put back as shipped. Shop manager is not listed and cannot be narrowed.
- **A key gets of a narrower role only the shop's rights and reading** (and uploading, for the catalog
  editor): whatever a role editor adds to such a role later does not reach a key held to it. A key held to Shop
  manager gets the shop's rights and the list of WordPress's the role is shipped with (below), whatever was added
  to the role by hand.
- **What Shop manager holds of WordPress is a list of the plugin's own**: pages, posts, media, comments and
  categories, given once when the role is first made. It is not copied from the site's Editor role at an upgrade,
  so a site that widens Editor does not widen Shop manager, and what the owner takes from Shop manager stays
  taken. It never holds raw HTML (`unfiltered_html`).
- **A key says who holds it.** Making one asks "It is for": an app or a script (`holder: integration`) or an AI
  assistant (`holder: assistant`), with no default. An assistant's key, and an app connected through the consent
  page, opens the MCP endpoint only; an integration's opens the shop's routes and not that endpoint. The
  assistant's choices (its tools, what it asks first) exist for an assistant's key alone
  (`orillacart_not_an_assistants_key` otherwise). What the owner chose to be asked about holds at the endpoint;
  the routes would do the same work unasked, so the assistant's key does not open them.
- **An application password is an app's request, as a key is.** The routes that are for someone logged in to the
  site (making, listing and revoking keys, webhooks, and every route kept from keys) refuse it with 403
  `orillacart_api_key_forbidden`.
- **Add-ons name a right by its word** (1050, script language 4): `right: view_orders` on a `route`, an
  `admin_page` and an `assistant_tool`. None named, or a word the shop does not have, is a full manager's. A
  right on a `who: public` or `who: account` route is a finding. `request.user.rights` lists the caller's.
