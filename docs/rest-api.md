# The shop's REST API

Written by `bin/rest-docs` from the routes themselves; do not edit by hand.

Every route is under `/wp-json/orillacart/v1` (or `?rest_route=/orillacart/v1/…` without pretty permalinks).
Bodies are JSON; field names are in snake_case. Answers are JSON, as the shop's screens read them.

## Who may call a route

- **Anyone**: the storefront's routes (the cart, checkout, receipts, reviews). Changes need a nonce:
  `GET /session` gives a visitor one, never cached; send it as `X-OrillaCart-Nonce` (not `X-WP-Nonce`,
  which WordPress checks for its own).
- **Logged-in customers** and **shop managers**: with WordPress's login cookie and a nonce
  (`X-WP-Nonce`, `wp_create_nonce('wp_rest')`), as the shop's screens do.
- **Integrations**: with an API key from Shop → Integrations, `Authorization: Bearer oc_…` (or
  `X-OrillaCart-Key` where the host drops `Authorization`), acting as the shop manager who made it. A
  read-only key changes nothing. Keys need no nonce. WordPress's application passwords (Basic auth) work
  too.

## Languages

On a site in several languages (Polylang, WPML) a call is answered in the language of
`X-OrillaCart-Locale` (a WordPress locale such as `de_DE`) when the site offers it, else in the default one:
the names of products, attributes, shipping and payment methods, the products a search finds (by their
words in it), and an order's language for its emails. The storefront sends its page's, and the assistant's
endpoint takes it too. Admin routes take and give every language in `translations`.

## Errors

`{"code": "orillacart_…", "message": "…", "data": {"status": 422}}`, with `data.violations`
(`[{"field", "message"}]`) for fields that are not valid. 401: log in, or a key the shop has not;
403: not allowed, or the nonce is missing or expired (also an error whose details would show staff a record
of a right they do not hold); 404: no such thing; 409: changed since it was loaded,
nothing saved (`orillacart_stock_changed` lists the levels as they are now in `data.changed`,
`orillacart_product_changed` has the product in `data.product`): show it and save again; 422: refused, as
the message says; 429: too many tries, see `Retry-After`.

Saves that would overwrite what others changed send what they loaded. Stock levels (`PATCH /stock-levels`,
`PUT /stock/{kind}/{id}`): each cell is either `{"stockroom_id", "quantity", "was"}`, the level to set and the
level loaded (`null` when the stockroom had none; a `quantity` of `null` removes the level), set only while
the level is still `was`, or `{"stockroom_id", "change"}`, added to the level as it is (below zero to take,
never below zero). A product's details (`PUT /products/{id}`): `updated_at` as `GET /products/{id}` gave it
(`null` for one never saved); the assistant may leave it out, and its save then overwrites (the last save
wins).

## /account

### `GET /account`

The logged-in customer's account: who they are and the addresses checkout fills in.

- Who: logged-in customers

### `POST /account/addresses`

The customer saves a new address in their address book, or changes one.

- Who: logged-in customers; needs a nonce (not with an API key)
- Body (JSON):
  - `address` (AddressData): required
  - `billing` (bool): default false
  - `shipping` (bool): default false

### `PUT /account/addresses/{address}`

The customer saves a new address in their address book, or changes one.

- Who: logged-in customers; needs a nonce (not with an API key)
- Body (JSON):
  - `address` (AddressData): required
  - `billing` (bool): default false
  - `shipping` (bool): default false

### `DELETE /account/addresses/{address}`

- Who: logged-in customers; needs a nonce (not with an API key)

### `DELETE /account/assistants/{id}`

A customer unlinks an assistant from their own account (design 76): its tokens stop working at once.

- Who: logged-in customers; needs a nonce (not with an API key)

### `GET /account/downloads`

Every file the logged-in customer bought and may download.

- Who: logged-in customers

### `PUT /account/emails`

The customer chooses the newsletter, and the reminders of carts they leave.

- Who: logged-in customers; needs a nonce (not with an API key)
- Body (JSON):
  - `cart_reminders` (bool): default true
  - `newsletter` (bool|null)

### `GET /account/orders`

The logged-in customer's orders, newest first. Whatever customer the query names, it is this one.

- Who: logged-in customers
- Query:
  - `status` (string|null): matches `/^(pending_payment|on_hold|processing|shipped|completed|cancelled|failed|refunded)(,(pending_payment|on_hold|processing|shipped|completed|cancelled|failed|refunded)){0,7}$/`
  - `search` (string|null): at most 100 characters
  - `customer_id` (int|null): more than 0
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 20
  - `attention` (bool): default false
  - `placed_from` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `placed_before` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `payment` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `min_total` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `max_total` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `placed_by` (string|null): one of account, guest
  - `order_by` (string): one of number, total; default 'number'
  - `order` (string): one of asc, desc; default 'desc'
  - `paid` (string|null): one of unpaid, paid, partly_refunded, refunded
  - `shipped` (string|null): one of yes, no
  - `shipping` (string|null): at most 200 characters
  - `country` (string|null): matches `/^[A-Z]{2}$/`
  - `delivery_from` (string|null): a date, Y-m-d
  - `delivery_until` (string|null): a date, Y-m-d
  - `has` (string|null): matches `/^[a-z][a-z0-9_]{0,39}(,[a-z][a-z0-9_]{0,39}){0,19}$/`
  - `currency` (string|null): matches `/^[A-Z]{3}$/D`
  - `test` (string|null): one of yes, no
  - `source` (string|null): matches `/^[a-z][a-z0-9_]{0,19}(:[a-z0-9]([a-z0-9.-]{0,77}[a-z0-9])?)?$/D`
  - `after` (int|null): more than 0
  - `before` (int|null): more than 0

### `GET /account/orders/{id}`

- Who: logged-in customers

### `GET /account/tax-exemptions`

The signed-in customer's tax exemption certificates, and whether the shop takes them online.

- Who: logged-in customers

### `POST /account/tax-exemptions`

The signed-in customer sends a tax exemption certificate for the shop to check: multipart, with reason, certificate, regions[] ("US-TX"), expires_on, and its copy in "file". The copy is never served to visitors.

- Who: logged-in customers; needs a nonce (not with an API key); at most 10 an hour from each address

### `GET /account/wishlist`

The products the customer saved for later, newest first.

- Who: logged-in customers

### `POST /account/wishlist`

The wishlist kept in the browser before the customer logged in joins their account's.

- Who: logged-in customers; needs a nonce (not with an API key)
- Body (JSON):
  - `product_ids` (list<int>): at most 100 items; each more than 0

### `PUT /account/wishlist/{product}`

The customer saves a product for later, or takes it off their wishlist.

- Who: logged-in customers; needs a nonce (not with an API key)

### `DELETE /account/wishlist/{product}`

The customer saves a product for later, or takes it off their wishlist.

- Who: logged-in customers; needs a nonce (not with an API key)

## /accounts

### `POST /accounts`

A visitor asks for an account. The answer is the same whether the email has one or not; the email tells them.

- Who: anyone; needs a nonce (not with an API key); at most 5 an hour from each address
- Body (JSON):
  - `email` (string): required; not empty; an email; at most 200 characters
  - `first_name` (string): required; not empty; at most 200 characters
  - `last_name` (string): required; not empty; at most 200 characters

### `POST /accounts/confirm`

The visitor followed the emailed link and chose a password: the account is made and the browser logged in.

- Who: anyone; needs a nonce (not with an API key); at most 10 an hour from each address
- Body (JSON):
  - `token` (string): required; matches `/^[a-f0-9]{64}$/`
  - `password` (string): required; not empty; at most 200 characters

## /addons/extensions

### `GET /addons/extensions`

The extensions written in the script language, with where each stands; the files come with one extension.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `POST /addons/extensions`

Installs a new extension as a draft: its id, name and files, or no files to write them one by one. It runs nothing until enabled.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `id` (string): required; Up to 40 lowercase letters, digits and underscores, starting with a letter.
  - `name` (string): required; Not empty. At most 100 characters.
  - `files` (object|array): By path.

### `GET /addons/extensions/failure-mail`

Whether the shop writes to the owner when an extension fails.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `PUT /addons/extensions/failure-mail`

Chooses whether the shop writes to the owner when an extension fails.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /addons/extensions/import`

Puts an exported extension in place as a draft, when no extension has its id: the file as export gives it. An installed one with that id is replaced only by extensions_replace (POST /addons/extensions/{id}/import).

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `id` (string): required; Not empty.
  - `name` (string): required; Not empty.
  - `version` (string)
  - `files` (object|array): By path.
  - `format` (string): default 'orillacart-extension/1'
  - `translations` (object|array): By word key, then locale: the word's forms as a list.

### `POST /addons/extensions/script-check`

Runs the static check over script files sent in the request, saved nowhere: an editor's check as its user types. Answers each finding with its file, line and column.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `files` (object|array): By path: what each holds.
  - `id` (string): The extension they are of; its own functions and settings are known then.

### `GET /addons/extensions/script-guide`

The written guide to extension scripts, as Markdown, for whoever writes an extension; extensions_show_script_reference is the generated list beside it.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `GET /addons/extensions/script-reference`

The script language's reference for whoever writes an extension: every host function with what it takes and needs, the filters and the tests.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `GET /addons/extensions/shopper-values`

What extensions may keep in shoppers' browsers.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `PUT /addons/extensions/shopper-values`

Chooses what extensions may keep in shoppers' browsers.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /addons/extensions/upload`

Installs an extension from a zip of its files, sent as the form's field "file": the .ocs scripts, templates/….html and .md files, at the zip's root or in one folder, with an optional extension.json (the id, name, version and translations an export writes). It is a draft. An installed one with the zip's id is replaced only through POST /addons/extensions/{id}/upload. Answers the extension and the zip's files that are not an extension's, which were left out.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `file_name` (string): required; The file's name, with its extension: "products.csv".
  - `file_base64` (string): The file's contents, base64-encoded, up to 20 MB of base64 (about 15 MB of file). Give this or file_url; a larger file only as file_url.
  - `file_url` (string): An http(s) address the shop fetches the file from. Give this or file_base64.

### `POST /addons/extensions/{extension}/import`

Replaces the files of the installed extension named by `extension` by an exported extension's. It keeps running its old files until enabled again. Its secrets, and what it cached, are forgotten unless keep_secrets=1 in the address says the files are its own new version.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `id` (string): required; Not empty.
  - `name` (string): required; Not empty.
  - `version` (string)
  - `files` (object|array): By path.
  - `format` (string): default 'orillacart-extension/1'
  - `translations` (object|array): By word key, then locale: the word's forms as a list.

### `GET /addons/extensions/{id}`

One extension with its files, its settings as shown, what it needs, and the static check's findings.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `DELETE /addons/extensions/{id}`

Removes an extension with its files and settings. Export it first to keep a copy.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `GET /addons/extensions/{id}/archive`

An extension as a zip to keep, edit or install on another shop: its files, and an extension.json with its id, name, version and translations. The zip is base64, with its file name. Settings and permissions stay with the shop.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `POST /addons/extensions/{id}/capture`

Records the extension's next runs as the shop makes them, for its debugger: `runs` of them (at most 20) within `minutes` (at most 60), only the handlers whose name starts with `what` when given (`cart_rule age`, `on order_paid`). The recordings hold what those runs saw, customers' data among it, and are kept a day.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `what` (string|null): Only the handlers whose name starts so: "cart_rule age", "on order_paid"; every one when left out. At most 120 characters.
  - `runs` (integer): How many runs to record. 1 to 20.; default 5
  - `minutes` (integer): For how long, in minutes, at most. 1 to 60.; default 15

### `DELETE /addons/extensions/{id}/capture`

Ends a live capture of the extension's runs before its runs or minutes are used up.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /addons/extensions/{id}/check`

Runs the static check over an extension's files: syntax, unknown names and functions, arities, permissions it uses but did not declare. Changes nothing.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `GET /addons/extensions/{id}/data`

The records an extension keeps (its objects), as JSON to keep before uninstalling it.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`)

### `POST /addons/extensions/{id}/debug`

Debugs an extension: runs one of its tests (`test`, by name, over the saved files or with `files` sent laid over them: a path sent stands in for the saved one or is added, null removes one) with a recording, or opens a recording (`recording`, by id, from a debugged run or a live capture), and answers where it ended and how it got there: the outcome and message, the place and the stack, the variables at the last line, the last steps by file and line, and the calls to the shop with their answers. Changes nothing: a test's writes are rolled back.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `test` (string|null): The test to run with a recording, by its name. 1 to 200 characters.
  - `recording` (integer|null): A recording to open instead, by its id. More than 0.
  - `files` (object|array|null): By path, laid over the saved files: a path sent stands in for the saved one or is added, null removes one, the others stay.

### `POST /addons/extensions/{id}/disable`

Switches an extension off: its files, settings and data stay; nothing of it runs until enabled again.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /addons/extensions/{id}/enable`

Switches an extension on with the permissions granted, which must be the ones it declares it needs, no fewer and no more, and the `files_digest` extensions_get answers, which names the files the yes is for; it must compile. From then on its providers, routes and handlers run in the shop with those permissions, from the files as they are now until it is enabled again. One with templates or browser files (assets/) is enabled only by a user who may publish raw HTML (`unfiltered_html`: an administrator, a super admin on a network).

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `files_digest` (string): required; The extension's files as they were shown: `files_digest` of GET /addons/extensions/{id}. Where a file changed since, the call is refused with 409 orillacart_extension_files_changed.
  - `grant` (array): The permissions, as the extension needs them: "orders", "http", "embed:video.example.com".

### `GET /addons/extensions/{id}/export`

An extension as a file to keep or move: its id, name, version and files. Settings and permissions stay with the shop.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `PUT /addons/extensions/{id}/files/{path}`

Writes one file of an extension (a script ending in .ocs, or a template under templates/), making it when it is not there. Sent with `new: true` it only makes one: a path the extension has already is refused with 409 orillacart_extension_file_exists, and that file is kept. An enabled extension keeps running its old files until it is enabled again; the answer's findings are the static check of the new ones. What is written reaches no one until a manager enables it, which asks, so the assistant does not ask for each file (an import replaces them all unasked too); every write is kept as a version.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `content` (string)
  - `new` (boolean): True to make a new file: a path the extension has already is refused, its file kept.; default false

### `DELETE /addons/extensions/{id}/files/{path}`

Removes one file of an extension; the files before are kept as a version, and an enabled extension runs its old files until enabled again.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /addons/extensions/{id}/frame-errors`

From a visitor's browser: what it says is kept to be read, and whether it was kept is told nobody.

- Who: anyone; needs a nonce (not with an API key); at most 1200 every ten minutes from each address

### `POST /addons/extensions/{id}/preview`

Draws one of an extension's views (a block, a page, an admin page, a GET route, a slot, an email part) as the shop would, from its saved files, enabled or not, and answers the HTML with the handler's data: for checking what it shows without a browser. It runs as a test does, on made-up data alone: nothing of the shop's, but product mockups in the catalogue and what an `example` of the extension's gives. Answers also the requests it made, the example's answers nobody asked for (`unused`), what it would have changed (`effects`), the version drawn, and whether customers have these files now (`live`). Changes nothing.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `kind` (string): required; One of site_block, product_block, page, admin_page, route, slot, email_part.
  - `name` (string): required; As the script declares it: a block's or an email part's id, a page's or a route's path ("/tickets"), a slot's name ("account_after"); a route is a GET route, "/path" or "GET /path". Not empty. At most 200 characters.
  - `example` (string|null): One of the extension's examples, by name ("two-parcels" for examples/two-parcels.json): its settings, time, and answers of the shop and of other services. Without it the settings are empty and no request has an answer.
  - `settings` (object|array|null): A block's settings; what the example gives the view when left out.
  - `query` (object|array|null): The query string a page or a route would get.
  - `arguments` (array|null): What the shop would hand a slot, or an email part: [{ "kind": "order_confirmation", "order": 1007 }].
  - `product` (integer|null): For a product_block, the id of the product mockup it shows, as shop.catalog.list gives it in a test; the first when left out. More than 0.

### `POST /addons/extensions/{id}/preview-page`

A preview with the document of the sandboxed frame the admin shows it in.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `GET /addons/extensions/{id}/recordings`

The recordings an extension's runs left for its debugger, newest first (kept a day), and the live capture armed for it, if any.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`)

### `GET /addons/extensions/{id}/recordings/{recording}`

One recording of an extension's run, whole: the files it ran, every step with its line and variables, the calls to the shop with their answers, and where it failed. It is for a debugger to step through, so neither the assistant, which reads one summed up with extensions_debug, nor an API key may read it.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`)

### `DELETE /addons/extensions/{id}/recordings/{recording}`

Removes one recording of an extension's run before its day is out.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /addons/extensions/{id}/run`

The console: runs one top-level function of an extension with the given arguments; an enabled one runs the files it was enabled with and its granted permissions, a draft or a disabled one its saved files with nothing granted. Answers what it returned or how it failed, and what the run used. A function run with arguments of the caller's choosing may mail customers, place orders or send their data to the extension's hosts, so the assistant asks whenever the owner wants to be asked about any risk.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `function` (string): required; matches `^[A-Za-z_][A-Za-z0-9_]*$`
  - `arguments` (array)
  - `debug` (boolean): Records the run for its debugger: the answer has its recording.; default false

### `GET /addons/extensions/{id}/runs`

The latest runs of an extension's handlers and console functions, newest first: what ran, how it ended, its message and the budget it used.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`)
- Query:
  - `limit` (integer): default 50

### `PUT /addons/extensions/{id}/settings`

Saves the values of the settings an extension declares: those sent change, those left out stay; a secret sent empty keeps its value, false clears it.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `settings` (object|array): By key. One left out keeps its value; a secret sent empty keeps its value, false clears it.

### `POST /addons/extensions/{id}/test`

Runs an extension's own tests, over its saved files or with `files` sent in the request laid over them (a path sent stands in for the saved one or is added, null removes one, the others stay); answers each test's outcome, message and place, the requests it made and the jobs it pushed. Changes nothing: what a test writes is rolled back, and with a read-only key every function that writes refuses. With `debug`, a test's name, that test is recorded for the debugger and its result has the recording.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `files` (object|array|null): By path, laid over the saved files: a path sent stands in for the saved one or is added, null removes one, the others stay.
  - `debug` (string|null): A test to record for the debugger, by its name. 1 to 200 characters.

### `GET /addons/extensions/{id}/translations`

The words an extension shows people and their translations: each word with its key, its plural and context, where it stands in the extension, and its forms in each of the site's other languages; the languages with how many plural forms each has. Words come from the declarations (labels, names, help) and the scripts' and templates' __(), _x(), _n() and _nx() calls. On a site in one language there are no languages to translate into.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `PUT /addons/extensions/{id}/translations`

Saves translations of an extension's words, by the word's key (from its translations) and the locale: a plural's forms as a list, as many as the language has, a word without one as a string. The words and languages not sent keep theirs; an empty form removes it. Answers the words and translations as they are now.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `translations` (object|array): By word key, then locale (de_DE): the word's forms as a list, as many as the language has for a plural, or a string for a word without one. A language left out keeps its translation, an empty form removes it.

### `POST /addons/extensions/{id}/upload`

Replaces the files of the installed extension with this id by those of a zip, sent as the form's field "file", as upload takes it. It keeps running its old files until enabled again. Its secrets, and what it cached, are forgotten unless keep_secrets=1 in the address says the files are its own new version. Answers the extension and the zip's files that are not an extension's, which were left out.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `file_name` (string): required; The file's name, with its extension: "products.csv".
  - `file_base64` (string): The file's contents, base64-encoded, up to 20 MB of base64 (about 15 MB of file). Give this or file_url; a larger file only as file_url.
  - `file_url` (string): An http(s) address the shop fetches the file from. Give this or file_base64.

### `GET /addons/extensions/{id}/versions`

The versions kept of an extension's files, newest first: one for every save, delete, import and restore, with a note of what changed and whether it is what the files are now.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `POST /addons/extensions/{id}/versions/{number}/restore`

Puts an extension's files back as a kept version had them; that becomes the newest version. An enabled extension keeps running what it was enabled with until enabled again.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `GET /addons/extensions/{id}/views`

What of an extension can be previewed, for the admin's Preview.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

## /agent-commerce

### `GET /agent-commerce`

Shop › Integrations: whether shoppers' agents buy here (design 75), and where they find the shop.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /agent-commerce`

Shop › Integrations: whether shoppers' agents buy here (design 75), and where they find the shop.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /api-keys

### `GET /api-keys`

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `POST /api-keys`

A new key, acting as the shop manager who makes it; the answer holds the key, shown this once.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): not empty; at most 100 characters
  - `scope` (string): one of read, read_write; default 'read'
  - `role` (string): not empty; at most 60 characters
  - `holder` (string): not empty; one of integration, assistant

### `GET /api-keys/roles`

The staff roles the manager may hold a key to: the shop's, whose every right they hold themselves.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `DELETE /api-keys/{id}`

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `GET /api-keys/{id}/assistant`

What the owner chose for the AI assistant that uses a key: its areas and tools, how they are listed, what it asks first.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `PUT /api-keys/{id}/assistant`

Chooses what the AI assistant that uses a key is offered, and which risks wait for the owner's yes.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `off_areas` (list<string>): at most 100 items; each at most 100 characters
  - `off` (list<string>): at most 1000 items
  - `list` (string): one of everyday, all, find; default 'everyday'
  - `ask` (list<string>): each one of money, deleting, customers, opening, publishing, changes
  - `answer` (string): one of page, app; default 'page'
  - `allow_minutes` (int): one of 0, 15, 60, 240; default 60

### `GET /api-keys/{id}/assistant/allowances`

The tools the owner let the AI assistant that uses a key run without asking, each until when, the soonest to run out first.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `DELETE /api-keys/{id}/assistant/allowances`

The AI assistant that uses a key asks again before the tool named, or before every tool when none is: what it still runs unasked.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `DELETE /api-keys/{id}/assistant/allowances/{tool}`

The AI assistant that uses a key asks again before the tool named, or before every tool when none is: what it still runs unasked.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

## /assistant

### `GET /assistant`

The AI assistant's endpoint and every tool there is, by area (the shop's areas, then each add-on's), for the owner to choose from per key.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

## /attribute-sets

### `GET /attribute-sets`

The shop's attribute sets by name, with their attributes and options; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `POST /attribute-sets`

The shop adds an attribute set: a named list of attributes, with their options, that products can offer.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `active` (bool): default true
  - `attributes` (list<SaveAttribute>)

### `GET /attribute-sets/{id}`

One attribute set, with its attributes and options; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `PUT /attribute-sets/{id}`

Replaces an attribute set's name, state and whole list of attributes; it is refused when it would remove an option a variation uses.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `active` (bool): default true
  - `attributes` (list<SaveAttribute>)

### `DELETE /attribute-sets/{id}`

Deletes an attribute set; it is refused while a product's variations use its options.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /back-in-stock

### `POST /back-in-stock`

A visitor asks to hear when a sold-out item is back; answered alike whether or not they asked before.

- Who: anyone; needs a nonce (not with an API key); at most 10 an hour from each address
- Body (JSON):
  - `product_id` (int): required; more than 0
  - `email` (string): required; not empty; an email; at most 254 characters
  - `variation_id` (int|null): more than 0

## /carrier-order

### `PUT /carrier-order`

Puts the carriers in the order checkout shows them.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `carrier_ids` (list<int>): required; 1 to 500 items; unique; each more than 0

## /carriers

### `GET /carriers`

Lists the carriers in checkout order, with their rates; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `POST /carriers`

Adds a carrier checkout offers: with its own rates, priced by an add-on's shipping method, or as pickup at the shop's places.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `active` (bool): default true
  - `position` (int|null): 0 or more; stays when left out
  - `rates` (list<SaveShippingRate>)
  - `method` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `method_settings` (array): stays when left out
  - `method_taxable` (bool): default true
  - `method_tax_group_id` (int|null): more than 0
  - `pickup_locations` (list<SavePickupLocation>): at most 100 items
  - `delivery_schedule` (SaveDeliverySchedule|null)
  - `delivery_min_days` (int|null): 0 to 60
  - `delivery_max_days` (int|null): 0 to 60
  - `classes_kept_to_their_rates` (bool): default false
  - `translations` (array|null): stays when left out

### `GET /carriers/{id}`

Shows one carrier with its rates, method settings, pickup places and delivery days.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /carriers/{id}`

Changes a carrier: its name, whether checkout offers it, its position, and its whole list of rates. A secret method setting left empty keeps the saved one.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `active` (bool): default true
  - `position` (int|null): 0 or more; stays when left out
  - `rates` (list<SaveShippingRate>)
  - `method` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `method_settings` (array): stays when left out
  - `method_taxable` (bool): default true
  - `method_tax_group_id` (int|null): more than 0
  - `pickup_locations` (list<SavePickupLocation>): at most 100 items
  - `delivery_schedule` (SaveDeliverySchedule|null)
  - `delivery_min_days` (int|null): 0 to 60
  - `delivery_max_days` (int|null): 0 to 60
  - `classes_kept_to_their_rates` (bool): default false
  - `translations` (array|null): stays when left out

### `DELETE /carriers/{id}`

Removes a carrier and its rates; placed orders keep its name.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /cart

### `GET /cart`

- Who: anyone

### `POST /cart/checkout-contact`

The checkout page tells of the customer at checkout with their cart: the email so far, and whether they ask to be reminded of the cart if they leave it. So many carts an address may be reminded of a day: an address typed in by someone else is not sent reminder after reminder; past that, the cart keeps the email and no reminder.

- Who: anyone; needs a nonce (not with an API key); at most 20 every ten minutes from each address
- Body (JSON):
  - `email` (string|null): an email; at most 254 characters
  - `remind` (bool): default false

### `POST /cart/coupons`

- Who: anyone; needs a nonce (not with an API key); at most 20 every ten minutes from each address
- Body (JSON):
  - `code` (string): required; not empty; at most 40 characters

### `DELETE /cart/coupons/{code}`

- Who: anyone; needs a nonce (not with an API key); at most 20 every ten minutes from each address

### `GET /cart/free-shipping`

How far the shopper's cart is from free shipping, as the Free shipping progress block shows it ({html}, empty for nothing to say): the storefront script fills the block in with it on cached pages, and as the cart changes.

- Who: anyone

### `POST /cart/gift-cards`

- Who: anyone; needs a nonce (not with an API key); at most 10 every ten minutes from each address
- Body (JSON):
  - `code` (string): required; not empty; at most 40 characters

### `DELETE /cart/gift-cards/{code}`

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address

### `POST /cart/given/{code}`

The shopper wants the free items a discount gives after all, having removed them: the cart is given them again, while the discount holds.

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address

### `POST /cart/items`

- Who: anyone; needs a nonce (not with an API key); at most 120 every ten minutes from each address
- Body (JSON):
  - `product_id` (int): required; more than 0
  - `option_ids` (list<int>): each more than 0
  - `quantity` (int): 1 to 9999; default 1
  - `bundle_choices` (list<int>): at most 100 items; each more than 0
  - `personalisation` (array): at most 100 items

### `PUT /cart/items/{id}`

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address
- Body (JSON):
  - `quantity` (int): required; 0 to 9999

### `DELETE /cart/items/{id}`

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address

### `GET /cart/promotions`

The promotions the shopper's cart gets and what it still needs for others, a lower price by quantity among them, as the Promotion progress block shows them ({html}, empty for nothing to say): the storefront script fills the block in with it on cached pages, and as the cart changes.

- Who: anyone

### `PUT /cart/store-credit`

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address
- Body (JSON):
  - `use` (bool): default true

## /change-log

### `GET /change-log`

The change log, newest first: ?area=payment-methods&user_id=1&page=2.

- Who: full shop managers only
- Query:
  - `area` (string|null): at most 64 characters
  - `user_id` (int|null): more than 0
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 50

## /checkout

### `POST /checkout`

Places the order. A guest ordering by transfer from an address where as many orders wait unpaid as one shopper may is refused with `orillacart_confirm_email` and emailed a link (at most 5 a day from each address, 3 a day to one email). Followed on any device and confirmed there (`POST /checkout/email-confirmation`), it lets the browser that asked place the order again, counted by that mailbox.

- Who: anyone; needs a nonce (not with an API key); at most 30 every ten minutes from each address
- Body (JSON):
  - `email` (string): required; not empty; an email; at most 200 characters
  - `billing` (AddressData): required
  - `shipping_address` (AddressData|null)
  - `shipping_option` (string|null): matches `/^(rate:[1-9]\d{0,9}|carrier:[1-9]\d{0,9}:[a-z0-9_]{1,40}|pickup:[1-9]\d{0,9}:[a-z0-9][a-z0-9-]{0,39})$/D`
  - `payment` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `note` (string): at most 2000 characters
  - `create_account` (bool): default false
  - `remember_addresses` (bool): default true
  - `pickup_point` (string|null): at most 64 characters
  - `fields` (array): at most 100 items
  - `vat_number` (string|null): at most 20 characters
  - `buyer_reference` (string|null): at most 100 characters; matches `/^[^\x00-\x1F<>]*$/`
  - `expected_total` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `delivery_date` (string|null): a date, Y-m-d
  - `delivery_slot` (string|null): at most 40 characters
  - `newsletter` (bool): default false
  - `accepts_terms` (bool): default false
  - `downloads_now` (array): each more than 0

### `POST /checkout/addresses`

What the add-ons' address checks say of the addresses on the checkout form, before the order is placed. Changes nothing; guarded, as each call may cost the shop a lookup at the register.

- Who: anyone; needs a nonce (not with an API key); at most 30 an hour from each address
- Body (JSON):
  - `billing` (AddressData): required
  - `shipping_address` (AddressData|null)

### `POST /checkout/email-confirmation`

Confirms a guest's email for ordering, with the token of the link sent to it (`orillacart_confirm_email` of `POST /checkout`): from whatever device the mail is read on. The browser that asked then places its order.

- Who: anyone; needs a nonce (not with an API key); at most 20 an hour from each address
- Body (JSON):
  - `token` (string): required; not empty; matches `/^\d{1,12}\.[a-f0-9]{32}\.[a-f0-9]{32}$/`

### `POST /checkout/summary`

The totals for the addresses and shipping the customer has chosen so far. Changes nothing.

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address
- Body (JSON):
  - `shipping_country` (string|null): matches `/^[A-Z]{2}$/`
  - `shipping_state` (string|null): matches `/^[A-Z0-9]{1,3}$/`
  - `billing_country` (string|null): matches `/^[A-Z]{2}$/`
  - `billing_state` (string|null): matches `/^[A-Z0-9]{1,3}$/`
  - `shipping_option` (string|null): matches `/^(rate:[1-9]\d{0,9}|carrier:[1-9]\d{0,9}:[a-z0-9_]{1,40}|pickup:[1-9]\d{0,9}:[a-z0-9][a-z0-9-]{0,39})$/D`
  - `shipping_postcode` (string|null): at most 20 characters
  - `pickup_point` (string|null): at most 64 characters
  - `vat_number` (string|null): at most 20 characters
  - `payment` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `delivery_date` (string|null): a date, Y-m-d
  - `delivery_slot` (string|null): at most 40 characters
  - `billing_postcode` (string|null): at most 20 characters
  - `shipping_city` (string|null): at most 100 characters
  - `billing_city` (string|null): at most 100 characters
  - `fields` (array): at most 100 items; each at most 2000 characters

## /content-languages

### `GET /content-languages`

The site's content languages, the default first; none when Polylang or WPML does not translate the site.

- Who: any of the shop's staff

## /countries

### `GET /countries`

Public: checkout and account forms list the countries before anyone logs in.

- Who: anyone

### `GET /countries/{code}/states`

- Who: anyone

## /coupons

### `GET /coupons`

A page of the shop's coupons, or of its automatic discounts, found by a search; nothing changes.

- Who: staff who may see coupons, discounts and gift cards (`orillacart_view_marketing`)
- Query:
  - `search` (string|null): at most 100 characters
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 20
  - `automatic` (bool): default false

### `POST /coupons`

The shop adds a coupon code, or an automatic discount that needs no code, with its amount and rules.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)
- Body (JSON):
  - `code` (string): required; at most 40 characters
  - `kind` (string): required; one of percent, order_amount, item_amount, free_shipping, buy_get, free_gift
  - `amount` (string): matches `/^\d{1,11}(\.\d{1,4})?$/D`; default '0'
  - `description` (string): at most 255 characters
  - `cap` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `active` (bool): default true
  - `starts_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `ends_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `min_subtotal` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `max_subtotal` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `min_quantity` (int): 0 or more; default 0
  - `countries` (list<string>): at most 300 items
  - `product_ids` (list<int>): at most 1000 items; each more than 0
  - `category_ids` (list<int>): at most 1000 items; each more than 0
  - `brand_ids` (list<int>): at most 1000 items; each more than 0
  - `excluded_product_ids` (list<int>): at most 1000 items; each more than 0
  - `excluded_category_ids` (list<int>): at most 1000 items; each more than 0
  - `exclude_sale_items` (bool): default false
  - `combines` (bool): default false
  - `usage_limit` (int|null): more than 0
  - `per_customer_limit` (int|null): more than 0
  - `first_order_only` (bool): default false
  - `automatic` (bool): default false
  - `buy_quantity` (int): 0 to 1000; default 0
  - `get_quantity` (int): 0 to 1000; default 0
  - `get_product_ids` (list<int>): at most 1000 items; each more than 0
  - `get_category_ids` (list<int>): at most 1000 items; each more than 0
  - `gift_product_id` (int|null): more than 0
  - `overrides_price_rules` (bool): default false
  - `free_shipping_every_rate` (bool): default false
  - `adds_items` (bool): default true
  - `advertised` (bool|null)
  - `group_ids` (array): at most 1000 items; each more than 0
  - `translations` (array|null): stays when left out

### `GET /coupons/{id}`

One coupon with its amount and rules; nothing changes.

- Who: staff who may see coupons, discounts and gift cards (`orillacart_view_marketing`)

### `PUT /coupons/{id}`

Changes a coupon's code, amount and rules; placed orders keep the code and amount they used.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)
- Body (JSON):
  - `code` (string): required; at most 40 characters
  - `kind` (string): required; one of percent, order_amount, item_amount, free_shipping, buy_get, free_gift
  - `amount` (string): matches `/^\d{1,11}(\.\d{1,4})?$/D`; default '0'
  - `description` (string): at most 255 characters
  - `cap` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `active` (bool): default true
  - `starts_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `ends_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `min_subtotal` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `max_subtotal` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `min_quantity` (int): 0 or more; default 0
  - `countries` (list<string>): at most 300 items
  - `product_ids` (list<int>): at most 1000 items; each more than 0
  - `category_ids` (list<int>): at most 1000 items; each more than 0
  - `brand_ids` (list<int>): at most 1000 items; each more than 0
  - `excluded_product_ids` (list<int>): at most 1000 items; each more than 0
  - `excluded_category_ids` (list<int>): at most 1000 items; each more than 0
  - `exclude_sale_items` (bool): default false
  - `combines` (bool): default false
  - `usage_limit` (int|null): more than 0
  - `per_customer_limit` (int|null): more than 0
  - `first_order_only` (bool): default false
  - `automatic` (bool): default false
  - `buy_quantity` (int): 0 to 1000; default 0
  - `get_quantity` (int): 0 to 1000; default 0
  - `get_product_ids` (list<int>): at most 1000 items; each more than 0
  - `get_category_ids` (list<int>): at most 1000 items; each more than 0
  - `gift_product_id` (int|null): more than 0
  - `overrides_price_rules` (bool): default false
  - `free_shipping_every_rate` (bool): default false
  - `adds_items` (bool): default true
  - `advertised` (bool|null)
  - `group_ids` (array): at most 1000 items; each more than 0
  - `translations` (array|null): stays when left out

### `DELETE /coupons/{id}`

Deletes a coupon; placed orders keep the code and amount they used.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)

## /currencies

### `GET /currencies`

Shows the currencies shoppers may pay in besides the shop's own, with the shop's rates and rounding.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /currencies`

Replaces the currencies shoppers may pay in besides the shop's own, with their rates and rounding. Shoppers pay the converted prices from then on.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `offered` (list<OfferedCurrencyView>): at most 20 items

## /customer-groups

### `GET /customer-groups`

The shop's customer groups by name; nothing changes.

- Who: any of the shop's staff

### `POST /customer-groups`

The shop adds a customer group, which price rules can give its own prices.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters

### `PUT /customer-groups/{id}`

Renames a customer group.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters

### `DELETE /customer-groups/{id}`

Deletes a customer group: its customers leave it, and price rules for it no longer apply to anyone.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

## /customer-invitations

### `GET /customer-invitations`

The customers the shop invited to make an account who have not yet, the newest first; kept a month after their link stopped working.

- Who: staff who may see customers (`orillacart_view_customers`)

### `DELETE /customer-invitations/{id}`

Withdraws an invitation: its link stops working.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

### `POST /customer-invitations/{id}/resend`

Sends an invitation's link again, as a new one: once a day at most, or once the last stopped working (422 orillacart_invitation_recent).

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

## /customer-settings

### `GET /customer-settings`

Whether customers can, must or cannot have accounts, and whether guests can order; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /customer-settings`

Sets whether customers can, must or cannot have accounts, and whether guests can order.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `accounts` (string): required; one of optional, required, disabled
  - `guest_orders` (bool|null): stays when left out
  - `roles` (array|null): each at most 100 characters; at most 50 items; stays when left out

## /customers

### `GET /customers`

A page of the shop's customers, found by a search; nothing changes.

- Who: staff who may see customers (`orillacart_view_customers`)
- Query:
  - `search` (string|null): at most 100 characters
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 20

### `POST /customers`

The shop makes a customer's account itself: an email that has none, a name, a password or none (the customer sets theirs through the lost-password link), and the groups it joins. Nobody is emailed: send_customer_welcome tells the customer. On a network of sites the shop's staff invite the customer instead, whoever has the email: the link to make the account goes to it, and the answer is 202 with the invitation, the same for every email; the network's administrators, who see all its users, make the account, or add a user of another site to this one. A network has no test customers (test: true is refused there): the shop is tried with test orders, which need no account.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `email` (string): required; not empty; an email; at most 200 characters
  - `first_name` (string): at most 200 characters
  - `last_name` (string): at most 200 characters
  - `password` (string|null): 8 to 200 characters
  - `group_ids` (list<int>): each more than 0
  - `test` (bool): default false

### `GET /customers/{id}`

One customer: their details, addresses, groups, orders and what they have spent; nothing changes.

- Who: staff who may see customers (`orillacart_view_customers`)

### `POST /customers/{id}/addresses`

The shop saves a new address in a customer's address book, or changes one.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `address` (AddressData): required
  - `billing` (bool): default false
  - `shipping` (bool): default false

### `PUT /customers/{id}/addresses/{address}`

The shop saves a new address in a customer's address book, or changes one.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `address` (AddressData): required
  - `billing` (bool): default false
  - `shipping` (bool): default false

### `DELETE /customers/{id}/addresses/{address}`

Removes an address from a customer's address book, and answers with the customer as they are now.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

### `PUT /customers/{id}/groups`

Sets all the groups a customer is in, and answers with them; the groups' price rules follow.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `group_ids` (list<int>): at most 100 items; each more than 0

### `GET /customers/{id}/notes`

The shop's notes about a customer, newest first, with who wrote each; nothing changes.

- Who: staff who may see customers (`orillacart_view_customers`)

### `POST /customers/{id}/notes`

The shop notes something about a customer, for itself; the customer does not see it.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `text` (string): required; not empty; at most 2000 characters

### `DELETE /customers/{id}/notes/{note}`

Deletes one of the shop's notes about a customer.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

### `GET /customers/{id}/store-credit`

A customer's store credit with every change of its balance; nothing changes.

- Who: staff who may see customers (`orillacart_view_customers`)

### `POST /customers/{id}/store-credit`

Adds to a customer's store credit, or takes off it with a minus amount, with a note for the record; answers with the credit and every change of its balance.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)
- Body (JSON):
  - `amount` (string): required; matches `/^-?\d{1,11}(\.\d{1,4})?$/`
  - `note` (string): required; not empty; at most 255 characters

### `GET /customers/{id}/tax-exemptions`

A customer's exemptions from tax, newest first.

- Who: staff who may see customers (`orillacart_view_customers`)

### `POST /customers/{id}/tax-exemptions`

Records a customer's exemption from tax, from their certificate.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `reason` (string): required; one of resale, nonprofit, government, other
  - `certificate` (string): required; not empty; at most 64 characters
  - `regions` (array): at most 100 items
  - `expires_on` (string|null): a date, Y-m-d
  - `note` (string): at most 200 characters

### `DELETE /customers/{id}/tax-exemptions/{exemption}`

Removes a customer's exemption; orders it covered keep it.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

### `POST /customers/{id}/tax-exemptions/{exemption}/approve`

The shop approves a certificate the customer sent, saying where it holds and until when: their orders into those places are no longer taxed. {regions: ["US-TX"], expires_on: "2027-12-31"|null}

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `regions` (list<string>): required; at least 1 items
  - `expires_on` (string|null): a date, Y-m-d

### `POST /customers/{id}/tax-exemptions/{exemption}/refuse`

The shop refuses a certificate the customer sent, and tells them why.

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)
- Body (JSON):
  - `reason` (string): required; not empty; at most 200 characters

### `POST /customers/{id}/welcome`

Emails a customer the shop's welcome: that they have an account, where to log in, and the lost-password link for a password they were never given (an account the shop made with create_customer).

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

## /download-delivery

### `GET /download-delivery`

How bought files are sent, by PHP or by the web server, and what the last test of it found; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /download-delivery`

Tests a way of sending downloads and keeps it when it works. Answers 200 either way, with the outcome and the web server setting the method needs.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `method` (string): required; one of php, x_sendfile, x_accel_redirect
  - `internal_prefix` (string): at most 100 characters; matches `#^/?[A-Za-z0-9_/-]*/?$#`; default '/orillacart-files/'

## /download-storage

### `GET /download-storage`

Where download files are kept and whether the web server would hand them out by itself; ?fresh=1 tests again.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `POST /download-storage/answer`

Says whose a downloads folder the shop no longer knows as its own is, after the site was moved, restored or copied: adopt (it moved; the files are served from it again) or new (a copy; it starts an empty folder of its own and leaves the other alone). Answers with the folder as GET /download-storage shows it.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `answer` (string): required; one of adopt, new

## /email-look

### `GET /email-look`

The logo, colours, font and foot every email has; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /email-look`

Changes the logo, colours, font and foot of every email the shop sends.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `logo` (int|null): more than 0
  - `logo_width` (int): 40 to 400; default 180
  - `accent` (string): css color; default '#2271b1'
  - `background` (string): css color; default '#f4f4f5'
  - `paper` (string): css color; default '#ffffff'
  - `ink` (string): css color; default '#1e1e1e'
  - `font` (string): one of system, arial, verdana, trebuchet, georgia, times; default 'system'
  - `corners` (int): 0 to 24; default 6
  - `foot` (string|null): at most 5000 characters
  - `foot_translations` (array): each at most 5000 characters

## /email-settings

### `GET /email-settings`

Who the shop's emails come from, where the shop's own go, which are turned off, and when the reminders go; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /email-settings`

Changes who the shop's emails come from, where the shop's own go, which are turned off, and when the payment and cart reminders go, with which coupon.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `from_name` (string|null): at most 100 characters
  - `from_address` (string|null): an email
  - `shop_address` (string|null): an email
  - `disabled` (list<string>): each one of order_received, order_processing, order_backordered, tracking_added, order_shipped, ready_for_pickup, order_completed, payment_reminder, order_cancelled, order_failed, order_refunded, customer_note, receipt_link, cart_reminder, back_in_stock, account_welcome, gift_card, new_order, order_attention, payment_failed, refund_made, low_stock, exemption_received, exemption_reviewed, exemption_expiring
  - `reminder_days` (int): 1 to 60; default 3
  - `cart_reminder_hours` (int): 1 to 168; default 4
  - `cart_reminder_coupon` (string|null): at most 100 characters
  - `item_fields` (list<string>)

## /emails

### `GET /emails`

The shop's emails: which the shop wrote itself, and when; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `GET /emails/{name}`

What one email says, as subject and pieces, with the values, places and parts it may show; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /emails/{name}`

Writes an email as the shop wants it, in place of what it says now; it is sent so from then on. "pieces" is a list from the first to the last, each an object with its "type": "heading" (text, level 1 or 2), "text" (text, size small, normal, large or huge), "list" (items, numbered), "picture" (image, the media library's id; alt, width, to or url), "button" (text, to a place's name or url; link true for a plain link), "columns" (columns, two or three lists of pieces; widths equal, wide_first or wide_last), "line", "space" (height), "part" (part, a name the email offers). Headings, texts, pictures and buttons take align left, center or right; headings and texts a color and a background, as #2271b1. A text holds bold, italic and links as HTML, and values by name, {first_name}; ask for the email first to see which.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `subject` (string): required; not empty; at most 300 characters
  - `pieces` (array): required
  - `translations` (list<EmailWords>|null): at most 2000 items

### `DELETE /emails/{name}`

Goes back to the plugin's email; the shop's own, with its translations, is gone. Answers with the plugin's.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `POST /emails/{name}/preview`

An email as it would go, saved or as it is being written; when a template it shows fails, why (422).

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `subject` (string|null): at most 300 characters
  - `pieces` (array|null)
  - `translations` (list<EmailWords>|null): at most 2000 items
  - `order` (int|null): more than 0
  - `locale` (string): matches `/^([a-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2})?\z/`
  - `look` (UpdateEmailLook|null)

### `POST /emails/{name}/test`

Sends the preview to whoever asks.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `subject` (string|null): at most 300 characters
  - `pieces` (array|null)
  - `translations` (list<EmailWords>|null): at most 2000 items
  - `order` (int|null): more than 0
  - `locale` (string): matches `/^([a-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2})?\z/`
  - `look` (UpdateEmailLook|null)

## /exports

### `GET /exports/orders/columns`

The columns an orders export can hold: the chosen ones in their order, then the others; nothing changes.

- Who: staff who may see orders (`orillacart_view_orders`)

### `PUT /exports/orders/columns`

Chooses which columns the orders export holds, in this order; answers with every column, the chosen ones first.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `columns` (list<string>): at least 1 items

### `GET /exports/products/columns`

The columns a products export can hold: the chosen ones in their order, then the others; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `PUT /exports/products/columns`

Chooses which columns the products export holds, in this order; answers with every column, the chosen ones first.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `columns` (list<string>): at least 1 items

## /form-uploads

### `POST /form-uploads`

A shopper sends a file for a product's file field: multipart, with product_id, field and the file in "file". The answer is the token it gives back; the file itself is never served to visitors.

- Who: anyone; needs a nonce (not with an API key); at most 20 an hour from each address

## /forms

### `GET /forms`

The shop's forms of extra fields for product pages and checkout, in their order; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `POST /forms`

Makes a new form of extra fields that customers fill in on product pages or at checkout; a field or its choices can add to the price.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `placement` (string): one of product, checkout; default 'product'
  - `active` (bool): default true
  - `position` (int): default 0
  - `scope` (string): one of all, categories, products; default 'all'
  - `category_ids` (list<int>): each more than 0
  - `product_ids` (list<int>): each more than 0
  - `fields` (list<SaveFormField>): at most 30 items

### `GET /forms/{id}`

One form with its settings and all its fields; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /forms/{id}`

Changes a form's settings and replaces all its fields; a form stays where it was made, on product pages or at checkout.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `placement` (string): one of product, checkout; default 'product'
  - `active` (bool): default true
  - `position` (int): default 0
  - `scope` (string): one of all, categories, products; default 'all'
  - `category_ids` (list<int>): each more than 0
  - `product_ids` (list<int>): each more than 0
  - `fields` (list<SaveFormField>): at most 30 items

### `DELETE /forms/{id}`

Deletes a form and its fields; customers no longer see it.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /gift-cards

### `GET /gift-cards`

A page of gift cards, newest first, searched by whom a card is for or the end of its code; nothing changes.

- Who: staff who may see coupons, discounts and gift cards (`orillacart_view_marketing`)
- Query:
  - `search` (string): at most 100 characters
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 20

### `POST /gift-cards`

A new gift card; the answer holds its code, shown this once.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)
- Body (JSON):
  - `amount` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `expires_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `recipient_name` (string): at most 100 characters
  - `recipient_email` (string): an email; at most 254 characters
  - `message` (string): at most 500 characters

### `GET /gift-cards/settings`

Which products the shop sells as gift cards, and for how many months a card stays valid; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /gift-cards/settings`

Chooses which products the shop sells as gift cards, and for how many months a card stays valid.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `product_ids` (list<int>): at most 100 items; each more than 0
  - `valid_months` (int|null): 1 to 120
  - `paid_with_money_only` (bool): default true

### `GET /gift-cards/{id}`

One gift card with every change of its balance; nothing changes.

- Who: staff who may see coupons, discounts and gift cards (`orillacart_view_marketing`)

### `PUT /gift-cards/{id}`

Sets whether a gift card can pay, and until when; its balance does not change.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)
- Body (JSON):
  - `active` (bool): default true
  - `expires_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00

### `POST /gift-cards/{id}/adjustments`

Adds to a gift card's balance, or takes off it with a minus amount, with a note for the record; answers with the card and every change of its balance.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)
- Body (JSON):
  - `amount` (string): required; matches `/^-?\d{1,11}(\.\d{1,4})?$/`
  - `note` (string): required; not empty; at most 255 characters

### `POST /gift-cards/{id}/code`

A new code for a gift card, sent to whom it is for; the old one pays no more.

- Who: staff who may change coupons, discounts and gift cards (`orillacart_marketing`); needs a nonce (not with an API key)

## /home

### `GET /home`

The Home screen in one answer: today's and the week's figures, what needs the shop manager, the latest orders, and what add-ons put there; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)

## /imports

### `POST /imports/products`

Reads a products file, a multipart upload with the file in the "file" field, ready to start.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

### `GET /imports/products/latest`

The newest import, or null: the screen shows what came of it.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `GET /imports/products/{id}`

How a product import stands: the file's columns it reads and ignores, how many rows are done, created, updated or failed, and the first errors; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `DELETE /imports/products/{id}`

Forgets a product import that is not running, and its uploaded file; products it already imported stay.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

### `POST /imports/products/{id}/start`

Starts importing an uploaded products file in the background; its rows create new products or change existing ones.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /invoice-settings

### `GET /invoice-settings`

Who issues the shop's invoices, how their numbers read, and whether customers' emails carry them; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /invoice-settings`

Changes who issues the shop's invoices, how their numbers read, whether they also go as e-invoices, and whether customers' emails carry them.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `legal_name` (string): at most 2000 characters
  - `address` (string): at most 2000 characters
  - `vat_number` (string): at most 2000 characters
  - `company_number` (string): at most 2000 characters
  - `bank_details` (string): at most 2000 characters
  - `footer` (string): at most 2000 characters
  - `invoice_prefix` (string): matches `/^[A-Za-z0-9\/._-]{0,20}$/`; default 'INV-'
  - `credit_note_prefix` (string): matches `/^[A-Za-z0-9\/._-]{0,20}$/`; default 'CN-'
  - `yearly` (bool): default true
  - `attach_to_emails` (bool): default true
  - `e_invoices` (string): one of none, ubl, cii; default 'none'
  - `phone` (string): matches `/^\+?[0-9 ().\/-]{3,30}$/D`
  - `email` (string): at most 254 characters; an email
  - `peppol_id` (string): matches `/^\d{4}:[A-Za-z0-9._-]{1,50}$/D`

## /jobs

### `GET /jobs`

What background jobs wait and run, by lane and type, the workers, what failed, and what the jobs did lately; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `GET /jobs/failed`

A page of background jobs that failed, of one type or all, with what each was about; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)
- Query:
  - `type` (string|null): at most 80 characters
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 20

### `POST /jobs/failed/delete`

Deletes failed background jobs, chosen by id or all of them, without running them again; answers with how many.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `ids` (list<string>): at most 500 items
  - `all` (bool): default false

### `POST /jobs/failed/retry`

Runs failed background jobs again, chosen by id or all of them; answers with how many. Each does what it failed to do, such as sending an email.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `ids` (list<string>): at most 500 items
  - `all` (bool): default false

### `POST /jobs/workers/restart`

Asks every running background worker to finish its batch and stop, so their supervisor starts them again; answers with what the jobs are doing.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /legal-settings

### `GET /legal-settings`

The shop's legal pages, and whether checkout asks to accept the terms and what its order button says.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /legal-settings`

Sets the shop's legal pages, whether checkout asks to accept the terms, and what its last button says.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `terms` (int|null): more than 0
  - `withdrawal` (int|null): more than 0
  - `delivery` (int|null): more than 0
  - `legal_notice` (int|null): more than 0
  - `accept_terms` (bool): default false
  - `order_button` (string): one of place_order, buy_now, order_and_pay; default 'place_order'
  - `withdrawal_form` (int|null): more than 0
  - `ask_downloads_now` (bool): default false

## /makers

### `GET /makers`

The makers of the shop's products and their responsible persons in the EU, by name, with the brands and categories each makes; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `POST /makers`

The shop adds a maker: its name, postal address and email or web page, which the product pages show to everyone, and the brands and categories it makes. One outside the EU names its responsible person there.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 200 characters
  - `address` (string): required; not empty; at most 500 characters
  - `country` (string): required; matches `/^[A-Z]{2}\z/`
  - `contact` (string): required; not empty; at most 200 characters
  - `responsible_id` (int|null): more than 0
  - `brand_ids` (list<int>): at most 1000 items; each more than 0
  - `category_ids` (list<int>): at most 1000 items; each more than 0
  - `makes_the_rest` (bool): default false

### `PUT /makers/{id}`

Changes a maker's name, address, contact, responsible person and what it makes: every product page that names it shows the change.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 200 characters
  - `address` (string): required; not empty; at most 500 characters
  - `country` (string): required; matches `/^[A-Z]{2}\z/`
  - `contact` (string): required; not empty; at most 200 characters
  - `responsible_id` (int|null): more than 0
  - `brand_ids` (list<int>): at most 1000 items; each more than 0
  - `category_ids` (list<int>): at most 1000 items; each more than 0
  - `makes_the_rest` (bool): default false

### `DELETE /makers/{id}`

Deletes a maker that no product and no other maker names.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /mcp

### `GET /mcp`

The MCP endpoint keeps no stream open: a client that asks for one is told to POST (405).

- Who: any of the shop's staff

### `POST /mcp`

The shop's MCP server for AI assistants: one JSON-RPC message per POST, answered with JSON. Its tools are the shop managers' own, acting as the manager whose API key (or login) called; each tool's change is logged by the route it runs, so this call itself is not.

- Who: any of the shop's staff; needs a nonce (not with an API key)

## /newsletter-settings

### `GET /newsletter-settings`

Whether the shop offers its newsletter, the words people agree to, the add-ons' mailing lists, and how many are signed up; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /newsletter-settings`

Changes whether the shop offers its newsletter, the words people agree to, and the mailing lists sign-ups go to; a list newly turned on gets everyone already signed up.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `offered` (bool): default false
  - `consent` (string): not empty; at most 500 characters
  - `lists` (list<string>)
  - `confirm_new` (bool): default true

## /oauth

### `GET /oauth/.well-known/oauth-authorization-server`

The OAuth server's metadata (RFC 8414), where a client looks for it by appending a well-known path to the issuer; the site's root well-known addresses answer the same (OAuthWellKnown).

- Who: anyone

### `GET /oauth/.well-known/openid-configuration`

The OAuth server's metadata (RFC 8414), where a client looks for it by appending a well-known path to the issuer; the site's root well-known addresses answer the same (OAuthWellKnown).

- Who: anyone

### `GET /oauth/protected-resource`

The MCP endpoint's protected resource metadata (RFC 9728): which OAuth server gives its tokens.

- Who: anyone

### `POST /oauth/register`

Dynamic client registration (RFC 7591) for AI assistants' apps that have no client ID metadata document. Anyone may register, so each address (an IPv6 /64) may register so many an hour, and past a thousand clients waiting for the owner the oldest go (OAuthServer::register()); a registered client still needs the owner's yes.

- Who: the payment provider, signed

### `POST /oauth/token`

The OAuth token endpoint: an authorization code and its PKCE verifier for tokens, or a refresh token for new ones. Public clients prove themselves with PKCE, so no nonce: the action checks (signed). Errors are RFC 6749's.

- Who: the payment provider, signed

## /opening

### `GET /opening`

Whether visitors see "Opening soon" (GET); PUT opens the shop, DELETE shows "Opening soon" again.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /opening`

Whether visitors see "Opening soon" (GET); PUT opens the shop, DELETE shows "Opening soon" again.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `DELETE /opening`

Whether visitors see "Opening soon" (GET); PUT opens the shop, DELETE shows "Opening soon" again.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /orders

### `GET /orders`

Lists a page of orders, newest first, found by number, customer, product and more, and narrowed by status, date, payment, total and shipping.

- Who: staff who may see orders (`orillacart_view_orders`)
- Query:
  - `status` (string|null): matches `/^(pending_payment|on_hold|processing|shipped|completed|cancelled|failed|refunded)(,(pending_payment|on_hold|processing|shipped|completed|cancelled|failed|refunded)){0,7}$/`
  - `search` (string|null): at most 100 characters
  - `customer_id` (int|null): more than 0
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 20
  - `attention` (bool): default false
  - `placed_from` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `placed_before` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `payment` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `min_total` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `max_total` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `placed_by` (string|null): one of account, guest
  - `order_by` (string): one of number, total; default 'number'
  - `order` (string): one of asc, desc; default 'desc'
  - `paid` (string|null): one of unpaid, paid, partly_refunded, refunded
  - `shipped` (string|null): one of yes, no
  - `shipping` (string|null): at most 200 characters
  - `country` (string|null): matches `/^[A-Z]{2}$/`
  - `delivery_from` (string|null): a date, Y-m-d
  - `delivery_until` (string|null): a date, Y-m-d
  - `has` (string|null): matches `/^[a-z][a-z0-9_]{0,39}(,[a-z][a-z0-9_]{0,39}){0,19}$/`
  - `currency` (string|null): matches `/^[A-Z]{3}$/D`
  - `test` (string|null): one of yes, no
  - `source` (string|null): matches `/^[a-z][a-z0-9_]{0,19}(:[a-z0-9]([a-z0-9.-]{0,77}[a-z0-9])?)?$/D`
  - `after` (int|null): more than 0
  - `before` (int|null): more than 0

### `POST /orders`

The shop takes an order itself, as on the phone or in person: it is priced and takes stock as checkout does. A paid order is marked paid and starts processing; an unpaid one waits on hold. The customer is emailed only when the shop asks.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `email` (string): required; not empty; an email; at most 200 characters
  - `billing` (AddressData): required
  - `items` (list<EditedItem>): required; at least 1 items
  - `shipping_address` (AddressData|null)
  - `customer_id` (int|null): more than 0
  - `shipping_option` (string|null): matches `/^(rate:[1-9]\d{0,9}|carrier:[1-9]\d{0,9}:[a-z0-9_]{1,40}|pickup:[1-9]\d{0,9}:[a-z0-9][a-z0-9-]{0,39})$/D`
  - `payment` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `paid` (bool): default false
  - `note` (string): at most 2000 characters
  - `email_customer` (bool): default false
  - `pickup_point` (string|null): at most 64 characters
  - `vat_number` (string|null): at most 20 characters; matches `/^[A-Za-z0-9 .\-]*$/`
  - `fields` (array): at most 100 items
  - `test` (bool): default false

### `GET /orders/facets`

The choices the orders list's filters offer: the ways orders shipped, their countries and currencies, and what an order may have.

- Who: staff who may see orders (`orillacart_view_orders`)

### `POST /orders/quote`

Prices an order the shop is taking, before it creates it. POST, since the items do not fit a query string.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `items` (list<EditedItem>)
  - `billing_country` (string|null): matches `/^[A-Z]{2}$/`
  - `billing_state` (string|null): matches `/^[A-Z0-9]{1,3}$/`
  - `shipping_country` (string|null): matches `/^[A-Z]{2}$/`
  - `shipping_state` (string|null): matches `/^[A-Z0-9]{1,3}$/`
  - `shipping_postcode` (string|null): at most 20 characters
  - `billing_postcode` (string|null): at most 20 characters
  - `shipping_option` (string|null): matches `/^(rate:[1-9]\d{0,9}|carrier:[1-9]\d{0,9}:[a-z0-9_]{1,40}|pickup:[1-9]\d{0,9}:[a-z0-9][a-z0-9-]{0,39})$/D`
  - `customer_id` (int|null): more than 0
  - `email` (string|null): at most 100 characters
  - `payment` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `vat_number` (string|null): at most 20 characters; matches `/^[A-Za-z0-9 .\-]*$/`
  - `fields` (array): at most 100 items
  - `shipping_city` (string|null): at most 100 characters

### `GET /orders/{id}`

Shows one order in full: its items, totals, customer, addresses, payment and shipping; nothing changes.

- Who: staff who may see orders (`orillacart_view_orders`)

### `DELETE /orders/{id}`

Deletes a cancelled or failed order for good. A paid order stays, for the books.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `GET /orders/{id}/actions`

Lists the actions add-ons offer for an order; nothing changes.

- Who: staff who may see orders (`orillacart_view_orders`)

### `POST /orders/{id}/actions/{action}`

Runs an action an add-on offers for an order, and notes its answer in the order's history. What it does is up to the add-on, so the assistant asks whenever the owner wants to be asked about any risk.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `POST /orders/{id}/adjustments`

Changes the price of an order on hold, or of one of its items; its taxes are worked out again.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `amount` (string): required; matches `/^-?\d{1,11}(\.\d{1,4})?$/`; not equal to
  - `label` (string): required; not empty; at most 200 characters
  - `line` (int|null): 0 or more
  - `reason` (string): at most 200 characters

### `DELETE /orders/{id}/adjustments/{change}`

Takes a change to the price off an order on hold; one for the whole order goes from every item.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `POST /orders/{id}/anonymise`

The customer asked to be forgotten: the order keeps its sums for the books, without their details. By hand, only once the order is completed, cancelled, refunded or failed, or older than the shop keeps its history. Erasing is the customers' right; the order as it is left is shown only to those who may also look at orders (204 for the others).

- Who: staff who may change customers (`orillacart_customers`); needs a nonce (not with an API key)

### `DELETE /orders/{id}/attention`

The shop looked at what the order needed attention for: the flag goes, the history says so.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `POST /orders/{id}/charges`

Adds a price of its own to an order on hold, with no product (gift wrapping, a rush fee); its taxes are worked out again.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `label` (string): required; not empty; at most 100 characters
  - `amount` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/`; not equal to
  - `quantity` (int): 1 to 9999; default 1
  - `taxable` (bool): default true
  - `tax_group_id` (int|null): more than 0

### `DELETE /orders/{id}/charges/{line}`

Takes a charge the shop added off an order on hold, by the line's place in the order; an add-on's stays.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `PUT /orders/{id}/contact`

Corrects the customer's email, billing and shipping addresses and checkout answers on an order, and answers with the order. A shipment booked to the old address refuses the change.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `email` (string): required; not empty; an email; at most 200 characters
  - `billing` (AddressData): required
  - `shipping_address` (AddressData|null)
  - `fields` (array): each at most 2000 characters; stays when left out

### `PUT /orders/{id}/customer`

Moves an order to a customer's account, or makes it a guest's order.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `customer_id` (int|null): more than 0

### `PUT /orders/{id}/downloads/{grant}`

Changes how many downloads of a bought file are left and the last day it can be downloaded; the order's history notes it.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `remaining` (int|null): 0 or more
  - `expires_at` (string|null): a date, Y-m-d

### `POST /orders/{id}/emails`

Sends one of an order's emails again, such as when the customer lost it; answers whether it went, and when it did not, why (`reason`): the order no longer has a reason for it (a reminder of payment for a paid order, an order made anonymous), its template failed, or the mail system did not take it.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `kind` (string): required; one of order_received, payment_reminder, order_processing, order_backordered, tracking_added, order_shipped, ready_for_pickup, order_completed, order_cancelled, order_failed, new_order, payment_failed

### `GET /orders/{id}/invoices`

An order's invoices and credit notes, with the address of each one's printable page; nothing changes.

- Who: staff who may see orders (`orillacart_view_orders`)

### `PUT /orders/{id}/items`

Changes the items of an order on hold, and how it ships: the old items' stock is put back, the new ones are priced and take stock. Its coupons are priced again, and one that no longer applies is dropped.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `items` (list<EditedItem>): required; at least 1 items
  - `shipping_option` (string|null): matches `/^(rate:[1-9]\d{0,9}|carrier:[1-9]\d{0,9}:[a-z0-9_]{1,40}|pickup:[1-9]\d{0,9}:[a-z0-9][a-z0-9-]{0,39})$/D`
  - `pickup_point` (string|null): at most 64 characters; stays when left out

### `POST /orders/{id}/notes`

Adds a note to an order's history and answers with the order. A note for the customer is also emailed to them.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `text` (string): required; not empty; at most 2000 characters
  - `for_customer` (bool): default false

### `POST /orders/{id}/paid`

The shop says the money of an order came, apart from moving it along.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)
- Body (JSON):
  - `note` (string): at most 2000 characters

### `POST /orders/{id}/picked-up`

The customer collected the order from the shop's place: it is completed.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `GET /orders/{id}/pickup-points`

The offices or lockers a service (?shipping_option=carrier:5:office) delivers the order to, for changing how it ships.

- Who: staff who may see orders (`orillacart_view_orders`)

### `POST /orders/{id}/ready-for-pickup`

Tells the customer the order is ready at the shop's place they collect it from.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `GET /orders/{id}/refunds`

Shows an order's refunds and what is left to refund, and through which provider; nothing changes.

- Who: staff who may see orders (`orillacart_view_orders`)

### `POST /orders/{id}/refunds`

Gives money back for an order: through the provider that took the payment, as store credit, or as a record of money the shop paid back itself. Items named go back with the charges for them (a deposit for the bottles); with the amount left out, what they and the shipping are worth goes back, as a return of them would give. Stock can be put back, and the customer is emailed.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)
- Body (JSON):
  - `amount` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
  - `lines` (list<RefundLine>): at most 500 items
  - `shipping` (bool): default false
  - `restock` (bool): default false
  - `reason` (string): at most 2000 characters
  - `outside` (bool): default false
  - `store_credit` (bool): default false

### `POST /orders/{id}/refunds/worth`

What refunding some of an order's items, and its shipping, would give back: their share of what was paid, after the coupons and free items, with the charges that go with them (a deposit for the bottles), as a return of them would give. Changes nothing.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)
- Body (JSON):
  - `lines` (list<RefundLine>): at most 500 items
  - `shipping` (bool): default false

### `POST /orders/{id}/restock`

Items of a refunded order came back: they go back in stock.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `lines` (list<RefundLine>): required; at least 1 items

### `GET /orders/{id}/returns`

An order's returns, and what may still go back.

- Who: staff who may see orders (`orillacart_view_orders`)

### `GET /orders/{id}/shipments`

An order's shipments, and whether its carrier's courier books one.

- Who: staff who may see orders (`orillacart_view_orders`)

### `POST /orders/{id}/shipments`

Books a shipment of an order's items with its carrier's courier, and notes it in the order's history. The customer is emailed the tracking.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `parcels` (int): 1 to 50; default 1
  - `items` (list<ShipItem>|null): 1 to 500 items

### `POST /orders/{id}/shipments/sent`

Records a shipment the shop sent itself, with each parcel's tracking number.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `carrier` (string): required; not empty; at most 100 characters
  - `parcels` (list<SaveParcel>): required; 1 to 50 items
  - `items` (list<ShipItem>|null): 1 to 500 items

### `GET /orders/{id}/shipping-options`

The ways an order can ship to its address, for changing how it ships.

- Who: staff who may see orders (`orillacart_view_orders`)

### `PUT /orders/{id}/status`

Moves an order to another status and answers with the order. Cancelling puts the stock back, completing an unpaid order records it as paid in full, and the customer is emailed as the shop's emails are set.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `status` (string): required; one of pending_payment, on_hold, processing, shipped, completed, cancelled, failed, refunded
  - `note` (string): at most 2000 characters

## /payment-method-order

### `PUT /payment-method-order`

Puts the ways to pay in the order checkout shows them.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `gateways` (list<string>): required; 1 to 100 items; unique

## /payment-methods

### `GET /payment-methods`

Lists the shop's payment methods, on or off, in checkout order, with their settings; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /payment-methods/{gateway}`

Sets up a payment method: its name, whether checkout offers it and where, its fee, texts and provider settings. A secret left empty keeps the saved one.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `active` (bool): default false
  - `position` (int|null): 0 or more; stays when left out
  - `countries` (list<string>)
  - `instructions` (string): at most 5000 characters
  - `receipt_note` (string): at most 5000 characters
  - `settings` (array): stays when left out
  - `fee` (string): matches `/^\d{1,11}(\.\d{1,4})?$/`; default '0'
  - `fee_percent` (string): matches `/^\d{1,3}(\.\d{1,4})?$/`; at most 100; default '0'
  - `fee_label` (string): at most 100 characters
  - `translations` (array|null): stays when left out

### `POST /payment-methods/{gateway}/test`

Tries a gateway's settings at the provider, as the form has them; nothing is saved.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key); at most 20 every ten minutes from each address
- Body (JSON):
  - `settings` (array)

## /payments

### `GET /payments/{gateway}/cancel`

Providers send customers here who gave up paying; the customer then sees the order's receipt.

- Who: anyone

### `POST /payments/{gateway}/cancel`

Some providers send customers back with a form posted from their own page. The browser is sent on to the same address by a link, where the return is read as any other: its signature is checked there, and the provider's fields, which a customer can write, are not read at all. Nothing is changed here, so a post from another site, which this always is, does no more than that link would.

- Who: the payment provider, signed

### `GET /payments/{gateway}/return`

Providers send customers back here after they paid; the customer then sees the order's receipt.

- Who: anyone

### `POST /payments/{gateway}/return`

Some providers send customers back with a form posted from their own page. The browser is sent on to the same address by a link, where the return is read as any other: its signature is checked there, and the provider's fields, which a customer can write, are not read at all. Nothing is changed here, so a post from another site, which this always is, does no more than that link would.

- Who: the payment provider, signed

### `POST /payments/{gateway}/webhook`

Providers' notifications (webhooks). They carry no nonce: the gateway checks that the provider sent them before anything is read. Counted per caller, so a flood from one address is turned away before any gateway works.

- Who: the payment provider, signed

### `POST /payments/{id}/give-back`

Gives back all that is left of a second payment that completed for an order another payment paid, through the provider that took it. The order stays as it is.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)

## /price-rules

### `GET /price-rules`

The shop's price rules by name, with their prices, dates and who and what they are for; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `POST /price-rules`

The shop adds a price rule: its own prices for customer groups, by quantity or between dates, for the products, categories or brands it names. Placed orders keep their prices.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `tiers` (list<PriceTierData>): required; 1 to 20 items
  - `group_ids` (list<int>): at most 100 items; each more than 0
  - `product_ids` (list<int>): at most 1000 items; each more than 0
  - `category_ids` (list<int>): at most 1000 items; each more than 0
  - `brand_ids` (list<int>): at most 1000 items; each more than 0
  - `starts_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `ends_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `with_sales` (bool): default false
  - `active` (bool): default true
  - `with_coupons` (bool): default true
  - `combines` (bool): default false

### `PUT /price-rules/{id}`

Changes a price rule's prices, dates and who and what it is for. Placed orders keep their prices.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `tiers` (list<PriceTierData>): required; 1 to 20 items
  - `group_ids` (list<int>): at most 100 items; each more than 0
  - `product_ids` (list<int>): at most 1000 items; each more than 0
  - `category_ids` (list<int>): at most 1000 items; each more than 0
  - `brand_ids` (list<int>): at most 1000 items; each more than 0
  - `starts_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `ends_at` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `with_sales` (bool): default false
  - `active` (bool): default true
  - `with_coupons` (bool): default true
  - `combines` (bool): default false

### `DELETE /price-rules/{id}`

Deletes a price rule, so its prices no longer apply; placed orders keep theirs.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /problems

### `GET /problems`

The problems the shop logged, the latest first (?page=2), and clearing them (DELETE).

- Who: staff who may see the settings (`orillacart_view_settings`)

### `DELETE /problems`

The problems the shop logged, the latest first (?page=2), and clearing them (DELETE).

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /product-cards

### `GET /product-cards`

The cards of published products, by id (?ids=12,30), as the shop's lists show them: for a visitor's wishlist and the products they viewed, which their browser keeps, so the page around them can be cached. Priced in the currency the shopper chose: in another than the shop's, no cache keeps them for others.

- Who: anyone

## /product-choices

### `GET /product-choices`

Products for a picker: ?search=words finds them by name in any language, ?include=12,40 names those given; each by the product's own id, named in the admin's language. Anyone who edits pages picks products in blocks; drafts, private and scheduled products are listed only to those who may edit others' products and read private ones.

- Who: users who can edit_posts
- Query:
  - `search` (string): at most 200 characters
  - `include` (string): matches `/^(\d+(,\d+)*)?$/`

## /products

### `GET /products/{id}`

One product's shop details, with its attributes and variations; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `PUT /products/{id}`

Saves a product's shop details all at once: price, sale, tax, stock, shipping, its own attributes and the attribute sets it offers. Variations are saved on their own. Send the updated_at the product was loaded with (null for one never saved): a product saved since is refused with 409 orillacart_product_changed, the product as it is now in data.product, and a save without it is refused the same way once the product was saved. The assistant may leave updated_at out: its save then goes over whatever is there (the last save wins).

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `price` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `type` (string): one of physical, virtual; default 'physical'
  - `sale` (SaveSale|null)
  - `sku` (string|null): 1 to 64 characters
  - `taxable` (bool): default true
  - `tax_group_id` (int|null): more than 0
  - `stock_mode` (string): one of tracked, always_available, unavailable; default 'tracked'
  - `purchasable` (bool): default true
  - `featured` (bool): default false
  - `weight` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `length` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `width` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `height` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `set_ids` (list<int>): each more than 0
  - `attributes` (list<SaveAttribute>)
  - `download_limit` (int|null): more than 0
  - `download_expiry_days` (int|null): more than 0
  - `price_visibility` (string): one of shop, shown, hidden; default 'shop'
  - `shipping_class_id` (int|null): more than 0
  - `backorders` (string): one of no, yes, notify; default 'no'
  - `backorder_limit` (int|null): more than 0
  - `bundle` (SaveBundle|null)
  - `low_stock_threshold` (int|null): 0 or more
  - `tax_code` (string|null): matches `/^[A-Za-z0-9][A-Za-z0-9._:-]{0,39}$/D`
  - `maker_id` (int|null): more than 0
  - `responsible_id` (int|null): more than 0
  - `safety_exemption` (string|null): one of medicine, food, feed, living, animal_by_product, plant_protection, aircraft, antique
  - `customs_code` (string|null): matches `/^\d{6,10}\z/`
  - `origin_country` (string|null): matches `/^[A-Z]{2}\z/`
  - `customs_description` (string|null): 1 to 100 characters
  - `no_barcode` (bool): default false
  - `updated_at` (string|null): stays when left out

### `POST /products/{id}/bundle-quote`

A bundle's price and stock with the customer's choices, for the product page while they choose: the price is shown as the page shows prices. Changes nothing, so it is a POST only to carry the choices.

- Who: anyone; needs a nonce (not with an API key); at most 240 every ten minutes from each address
- Body (JSON):
  - `bundle_choices` (list<int>): at most 100 items; each more than 0

### `POST /products/{id}/downloads`

Adds a file to a product's downloads: a multipart upload with the file in the "file" field.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

### `PUT /products/{id}/downloads/{file}`

Renames one of a product's download files, as buyers see it.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 200 characters

### `DELETE /products/{id}/downloads/{file}`

The product stops offering a download file; buyers who have it keep their downloads.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

### `GET /products/{id}/reviews`

A page of a product's published reviews, as its page shows them to anyone: an empty one for a product that is not published or has a password, as for one that does not exist.

- Who: anyone

### `POST /products/{id}/reviews`

A visitor reviews a product, as the shop's policy and the site's discussion settings let them.

- Who: anyone; needs a nonce (not with an API key); at most 10 an hour from each address
- Body (JSON):
  - `rating` (int): 1 to 5; default 0
  - `text` (string): not empty; at most 5000 characters
  - `name` (string|null): at most 100 characters
  - `email` (string|null): an email; at most 100 characters
  - `token` (string|null): matches `/^[0-9]{1,10}-[0-9]{1,20}-[0-9]{1,6}-[a-f0-9]{32}$/`

### `GET /products/{id}/safety`

Who made a product and who answers for it in the EU, whether the product, its brand, its category or the shop's default says so, and what it lacks of what the EU's product safety rules ask an offer to show; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `POST /products/{id}/variations`

Adds a variation to a product, one option of each attribute it differs in, with its own price, stock and measures.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `option_ids` (list<int>): required; at least 1 items; each more than 0
  - `price` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `sale` (SaveSale|null)
  - `sku` (string|null): 1 to 64 characters
  - `stock_mode` (string): one of tracked, always_available, unavailable; default 'tracked'
  - `weight` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `length` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `width` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `height` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `backorders` (string|null): one of no, yes, notify
  - `backorder_limit` (int|null): more than 0
  - `low_stock_threshold` (int|null): 0 or more
  - `barcode` (string|null): matches `/^([0-9]{8}|[0-9]{12,14})?$/D`
  - `part_number` (string|null): 1 to 70 characters

### `PUT /products/{id}/variations/{variation}`

Changes a product's variation: its options, price, sale, stock and measures.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `option_ids` (list<int>): required; at least 1 items; each more than 0
  - `price` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/D`
  - `sale` (SaveSale|null)
  - `sku` (string|null): 1 to 64 characters
  - `stock_mode` (string): one of tracked, always_available, unavailable; default 'tracked'
  - `weight` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `length` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `width` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `height` (string|null): matches `/^\d{1,8}(\.\d{1,4})?$/D`
  - `backorders` (string|null): one of no, yes, notify
  - `backorder_limit` (int|null): more than 0
  - `low_stock_threshold` (int|null): 0 or more
  - `barcode` (string|null): matches `/^([0-9]{8}|[0-9]{12,14})?$/D`
  - `part_number` (string|null): 1 to 70 characters

### `DELETE /products/{id}/variations/{variation}`

Removes a variation from a product, so it is no longer sold.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /receipts

### `POST /receipts/link`

A visitor with an expired receipt link asks for a new one: it goes to the order's email, never to them.

- Who: anyone; needs a nonce (not with an API key); at most 5 an hour from each address
- Body (JSON):
  - `receipt` (string): required; matches `/^([0-9]{1,10}-[0-9]{1,6}-[a-f0-9]{32}|kept-[0-9]{1,10})$/`

### `POST /receipts/lookup`

A guest looks up an order by its number and email: the receipt link goes to the order's email, never to them.

- Who: anyone; needs a nonce (not with an API key); at most 5 an hour from each address
- Body (JSON):
  - `number` (int): required; more than 0
  - `email` (string): required; not empty; an email

### `GET /receipts/{receipt}`

An order's receipt, for whoever holds a link to it the shop made: the customer gets one when ordering and with each email, so no account is needed. Never cached, nor its address sent on.

- Who: anyone; at most 60 every ten minutes from each address

### `POST /receipts/{receipt}/payment`

Pays an unpaid order from its receipt, for whoever holds a link to it: where to send the customer next.

- Who: anyone; needs a nonce (not with an API key); at most 60 every ten minutes from each address
- Body (JSON):
  - `payment` (string): required; not empty; at most 40 characters

### `POST /receipts/{receipt}/reorder`

Whoever holds the link to a receipt puts the order's items in their cart again.

- Who: anyone; needs a nonce (not with an API key); at most 60 every ten minutes from each address

### `POST /receipts/{receipt}/returns`

The customer holding the order's receipt asks to send some of its items back.

- Who: anyone; needs a nonce (not with an API key); at most 10 an hour from each address
- Body (JSON):
  - `items` (list<ReturnItem>): required; 1 to 500 items
  - `reason` (string): required; one of damaged, wrong_item, not_as_described, no_longer_needed, other
  - `comment` (string): at most 1000 characters

## /record-fields

### `GET /record-fields/{kind}`

The fields the add-ons declare on products, orders or customers: one section per add-on, with each field's kind, label, help, choices and whether it is read-only. The admin builds the "Extensions" section of the record's screen from it; a record's values are under extensions.<id> in every staff answer that is the record: its view, and the answers to its changes alike. Nothing changes.

- Who: any of the shop's staff

## /refunds

### `POST /refunds/{id}/give-up`

Gives up a refund the payment provider never confirmed, once the shop checked at the provider that no money went. The order does not change.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)

### `POST /refunds/{id}/retry`

Asks the payment provider again to send a refund it did not answer, under the same id, so it is never sent twice.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)

## /reports

### `GET /reports/carts`

Reports the carts left at checkout over a period: how many and worth what, how many were reminded and ordered after all, and the latest; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

### `GET /reports/categories`

Reports the categories that sold best over a period, against the period it is compared with; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

### `GET /reports/coupons`

Reports the coupons used most over a period, with the orders and discount of each, against the period it is compared with; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

### `GET /reports/customers`

Reports new and returning customers over a period, and those who spent the most; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

### `GET /reports/eu-distance-sales`

A shop in the EU against the EU's threshold of distance sales.

- Who: staff who may see the reports (`orillacart_view_reports`)

### `GET /reports/nexus`

The shop's sales in each US state against its economic nexus thresholds.

- Who: staff who may see the reports (`orillacart_view_reports`)

### `GET /reports/products`

Reports the products that sold best over a period, by what they brought or how many sold, against the period it is compared with; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

### `POST /reports/rebuild`

Counts every order again, in the background.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `GET /reports/sales`

Reports the shop's sales over a period, by day, week or month, with totals by payment, country and shipping, against the period it is compared with; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

### `GET /reports/taxes`

Reports the tax of a period by place and rate, for filing returns: taxable and exempt sales, tax and refunds; nothing changes.

- Who: staff who may see the reports (`orillacart_view_reports`)
- Query:
  - `from` (string|null): a date, Y-m-d
  - `to` (string|null): a date, Y-m-d
  - `interval` (string|null): one of day, week, month
  - `compare` (string): one of previous, year, none; default 'previous'
  - `limit` (int): 1 to 100; default 10
  - `sort` (string): one of net, quantity; default 'net'

## /returns

### `POST /returns/{id}/approve`

Approves a return, telling the customer how to send the items.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `answer` (string): at most 2000 characters

### `POST /returns/{id}/receive`

The returned items came back to the shop.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `POST /returns/{id}/refund`

Gives the money back for the items that came back, and puts them back in stock.

- Who: staff who may give money back (`orillacart_refunds`); needs a nonce (not with an API key)
- Body (JSON):
  - `outside` (bool): default false
  - `restock` (bool): default true
  - `store_credit` (bool): default false

### `POST /returns/{id}/refuse`

Refuses a return, telling the customer why.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `answer` (string): at most 2000 characters

## /review-settings

### `GET /review-settings`

Shows who may review products: no one, anyone, or only buyers.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /review-settings`

Sets who may review products: no one, anyone, or only buyers.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `policy` (string): one of off, anyone, buyers; default 'anyone'

## /sample-data

### `GET /sample-data`

Whether the sample products are in the shop (GET), adds them (POST), or takes them away (DELETE).

- Who: full shop managers only

### `POST /sample-data`

Whether the sample products are in the shop (GET), adds them (POST), or takes them away (DELETE).

- Who: full shop managers only; needs a nonce (not with an API key)

### `DELETE /sample-data`

Whether the sample products are in the shop (GET), adds them (POST), or takes them away (DELETE).

- Who: full shop managers only; needs a nonce (not with an API key)

## /search-engine

### `GET /search-engine`

Shows the search engine the shop uses, how far behind its index is, and products that failed to index; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `PUT /search-engine`

Switches the search engine after checking OpenSearch answers; the view says what the check found. Pointing the shop at an OpenSearch server is the site administrator's (`manage_options`): the shop sends the address requests and reads the answers, and calls it only where it is a public address. An address on the server's own network is saved by whoever runs the server, which on a network of sites is the network's administrator (`manage_network_options`), not a site's. A shop manager switches back to the database search, which keeps the administrator's connection (address, user, password) as it was.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `engine` (string): required; one of database, opensearch
  - `host` (string): at most 300 characters
  - `username` (string): at most 200 characters
  - `password` (string): at most 200 characters; stays when left out
  - `index` (string): at most 100 characters; default 'orillacart'
  - `clear_password` (bool): default false

### `POST /search-engine/rebuild`

Indexes every product again, in the background, and answers with how many are queued.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /search-filters

### `GET /search-filters`

Lists the filters shoppers see in the shop, in their order; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `POST /search-filters`

Adds a filter shoppers see in the shop, over the product attributes with the names given.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `label` (string): required; not empty; at most 100 characters
  - `key` (string): required; matches `/^[a-z0-9][a-z0-9_-]{0,39}$/`
  - `attributes` (list<string>): required; 1 to 20 items; each at most 100 characters
  - `position` (int): 0 or more; default 0
  - `translations` (array|null): stays when left out

### `GET /search-filters/attributes`

Lists the attribute names products use, to build search filters from; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `PUT /search-filters/{id}`

Changes a search filter's label, key, attributes or position.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `label` (string): required; not empty; at most 100 characters
  - `key` (string): required; matches `/^[a-z0-9][a-z0-9_-]{0,39}$/`
  - `attributes` (list<string>): required; 1 to 20 items; each at most 100 characters
  - `position` (int): 0 or more; default 0
  - `translations` (array|null): stays when left out

### `DELETE /search-filters/{id}`

Removes a filter from the shop's search.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /session

### `GET /session`

A visitor's nonce for the storefront script: visitors' pages carry none, since a page cache would serve one that has expired. Never cached. Logged-in users' pages carry their own: the REST API ignores login cookies on a request without a nonce, so this route only ever sees visitors. For the same reason another site that reads it gets nothing more than a visitor's nonce, and the cart cookie (SameSite=Lax) is not sent to it.

- Who: anyone; at most 120 every ten minutes from each address

## /settings

### `GET /settings`

Shows the shop's settings: currency, units, address, where it sells, stock and order rules.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /settings`

Replaces all the shop's settings in one go: a field left out goes back to its default, so send every one. It can make the shop a catalog without checkout, hide prices, or change where it sells. Whether deleting the plugin also deletes the shop's data (`remove_data_on_uninstall`) is a full shop manager's to change: left out it stays as it is, and a change of it asked by anyone else refuses the whole request.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `currency` (string): required; matches `/^[A-Z]{3}$/D`
  - `fewer_decimals` (int|null): required; 0 or more
  - `weight_unit` (string): required; one of kg, g, lb, oz
  - `dimension_unit` (string): required; one of cm, m, mm, in
  - `shop_country` (string|null): required; matches `/^[A-Z]{2}$/`
  - `shop_state` (string|null): required; matches `/^[A-Z0-9]{1,3}$/`
  - `shop_postcode` (string|null): 1 to 20 characters
  - `currency_sign` (string): at most 8 characters
  - `currency_position` (string): one of before, before_space, after, after_space; default 'after_space'
  - `catalog_only` (bool): default false
  - `hide_prices` (bool): default false
  - `sell_to` (list<string>|null): at least 1 items
  - `show_lowest_price` (bool): default false
  - `remove_data_on_uninstall` (bool|null)
  - `low_stock_threshold` (int): 0 or more; default 2
  - `unpaid_hold_days` (int|null): 1 to 365; default 7
  - `return_days` (int|null): 1 to 365
  - `minimum_order` (string|null): matches `/^(\d{1,11}(\.\d{1,4})?)?$/`
  - `report_day` (string): one of paid, placed; default 'paid'
  - `free_items_on_return` (string): one of spread, charged, come_back, stay_free; default 'spread'
  - `history_days` (int): 90 to 3650; default 365
  - `unpaid_orders_each` (int|null): 1 to 100; default 3
  - `guests_at_unpaid_limit` (string): one of confirm_email, refuse; default 'confirm_email'
  - `refuse_without_maker` (bool): default false
  - `goods_from` (string|null): matches `/^[A-Z]{2}$/D`

## /settings-archive

### `GET /settings-archive`

The shop's settings as a file (GET /settings-archive), and a file of them taken in (PUT), section by section.

- Who: full shop managers only

### `PUT /settings-archive`

The shop's settings as a file (GET /settings-archive), and a file of them taken in (PUT), section by section.

- Who: full shop managers only; needs a nonce (not with an API key)

## /setup

### `GET /setup`

Whether the setup is finished (GET), and that it is (PUT), so the admin stops offering it.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /setup`

Whether the setup is finished (GET), and that it is (PUT), so the admin stops offering it.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `GET /setup/answers`

The setup's answers so far, by step: null for a step not answered yet.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /setup/answers/{step}`

Keeps one step's answers, as its questions ask for them; nothing in the shop changes until the plan is applied.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `POST /setup/apply`

Makes the plan the owner saw, replacing only what they chose to; the settings from before are kept.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `fingerprint` (string): required; matches `/^[0-9a-f]{64}$/`
  - `replace` (list<string>): at most 500 items; each at most 100 characters

### `GET /setup/countries/{country}`

What the setup knows of a country: its money and units, how it taxes, what its law asks of a shop.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `POST /setup/plan`

What the answers would change, in words, with what there is already; nothing is saved.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `GET /setup/readiness`

Whether the shop is ready to sell: what stops it, then what is advised.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `GET /setup/shipping-zones`

The zones the shipping step prices, from where the answers so far say the shop sells.

- Who: staff who may see the settings (`orillacart_view_settings`)

## /shipments

### `POST /shipments/{id}/arrived`

A shipment the shop sent itself arrived, or came back.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)
- Body (JSON):
  - `status` (string): one of delivered, returned; default 'delivered'

### `POST /shipments/{id}/cancel`

Cancels a booked shipment with the courier, as before it picks the parcel up.

- Who: staff who may change orders (`orillacart_orders`); needs a nonce (not with an API key)

### `GET /shipments/{id}/label`

A shipment's label, base64 in JSON, as the REST API speaks it; the admin screen saves or prints it.

- Who: staff who may see orders (`orillacart_view_orders`)

## /shipping-classes

### `GET /shipping-classes`

Lists the shipping classes by name; nothing changes.

- Who: any of the shop's staff

### `POST /shipping-classes`

Adds a shipping class, which products are put in and rates can be limited to.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters

### `PUT /shipping-classes/{id}`

Renames a shipping class.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters

### `DELETE /shipping-classes/{id}`

Removes a shipping class that no rate lists any more.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

## /shipping-methods

### `GET /shipping-methods`

The shipping methods add-ons registered, which a carrier can be priced with, with their settings.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `POST /shipping-methods/{method}/test`

Tries a shipping method's settings at the courier, as the form has them; nothing is saved.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key); at most 20 every ten minutes from each address
- Body (JSON):
  - `settings` (array)
  - `carrier_id` (int|null): more than 0

## /shop-pages

### `GET /shop-pages`

Shows which pages the shop, cart, checkout and account are on.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /shop-pages`

Sets which published pages the shop, cart, checkout and account are on; none for a page leaves that part without one.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `shop` (int|null): more than 0
  - `cart` (int|null): more than 0
  - `checkout` (int|null): more than 0
  - `account` (int|null): more than 0

## /staff-roles

### `GET /staff-roles`

The shop's staff roles and the rights each holds (design 78): GET lists them with the rights there are; POST makes a role of the owner's; PUT changes a role's name and rights; DELETE removes one the owner made, once nobody has it; POST …/restore puts a shipped role back as shipped. A full manager's, logged in: who may do what in the shop is not for a key to say.

- Who: full shop managers only

### `POST /staff-roles`

The shop's staff roles and the rights each holds (design 78): GET lists them with the rights there are; POST makes a role of the owner's; PUT changes a role's name and rights; DELETE removes one the owner made, once nobody has it; POST …/restore puts a shipped role back as shipped. A full manager's, logged in: who may do what in the shop is not for a key to say.

- Who: full shop managers only; needs a nonce (not with an API key)

### `PUT /staff-roles/{slug}`

The shop's staff roles and the rights each holds (design 78): GET lists them with the rights there are; POST makes a role of the owner's; PUT changes a role's name and rights; DELETE removes one the owner made, once nobody has it; POST …/restore puts a shipped role back as shipped. A full manager's, logged in: who may do what in the shop is not for a key to say.

- Who: full shop managers only; needs a nonce (not with an API key)

### `DELETE /staff-roles/{slug}`

The shop's staff roles and the rights each holds (design 78): GET lists them with the rights there are; POST makes a role of the owner's; PUT changes a role's name and rights; DELETE removes one the owner made, once nobody has it; POST …/restore puts a shipped role back as shipped. A full manager's, logged in: who may do what in the shop is not for a key to say.

- Who: full shop managers only; needs a nonce (not with an API key)

### `POST /staff-roles/{slug}/restore`

The shop's staff roles and the rights each holds (design 78): GET lists them with the rights there are; POST makes a role of the owner's; PUT changes a role's name and rights; DELETE removes one the owner made, once nobody has it; POST …/restore puts a shipped role back as shipped. A full manager's, logged in: who may do what in the shop is not for a key to say.

- Who: full shop managers only; needs a nonce (not with an API key)

## /status

### `GET /status`

Shows how the shop stands: its checks' findings, with what to do, and what it runs on; nothing changes.

- Who: staff who may see the settings (`orillacart_view_settings`)

## /stock-history

### `GET /stock-history`

Every move of a stock level, newest first, with who made it and why, and the totals in and out; a product, stockroom, order, reason or time narrows it. Nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)
- Query:
  - `product` (int|null): more than 0
  - `stockroom` (int|null): more than 0
  - `reason` (string|null): one of sale, release, return, count, import, bulk_edit
  - `order` (int|null): more than 0
  - `from` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `before` (string|null): a date and time, ISO 8601, such as 2026-10-26T09:30:00+02:00
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 50

## /stock-levels

### `PATCH /stock-levels`

Saves the cells of the stock sheet that changed, all or none. Each cell gives a quantity with the quantity it was loaded with (was, null when the stockroom had none), or a change to add (below zero to take). A level that moved since it was loaded, as a sale moves it, refuses the whole save with 409 orillacart_stock_changed, naming each such level as it is now.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `changes` (list<ChangeStockLevel>): required; 1 to 2000 items

## /stock-sheet

### `GET /stock-sheet`

A page of the stock sheet, by stockroom: products and their variations, or attribute options, with their levels to count and correct; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)
- Query:
  - `kind` (string): one of items, options; default 'items'
  - `stockroom` (int|null): more than 0
  - `category` (int|null): more than 0
  - `search` (string|null): at most 100 characters
  - `parent` (int|null): more than 0
  - `page` (int): more than 0; default 1
  - `per_page` (int): 1 to 100; default 25

## /stock

### `GET /stock/{kind}/{id}`

How many of a product, variation or option each stockroom holds; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `PUT /stock/{kind}/{id}`

Changes how many of a product, variation or option the stockrooms listed hold; the others keep their levels. Each level gives a quantity with the quantity it was loaded with (was, null when the stockroom had none; a quantity of null removes the level), or a change to add (below zero to take). A level that moved since it was loaded, as a sale moves it, refuses the save with 409 orillacart_stock_changed, naming each such level as it is now. When it comes back in stock, customers who asked are emailed.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `levels` (list<SetStockLevel>): required

## /stockrooms

### `GET /stockrooms`

The shop's stockrooms, by name; nothing changes.

- Who: staff who may see the catalog (`orillacart_view_catalog`)

### `POST /stockrooms`

Adds a stockroom, a place that holds stock, with its delivery times and when it warns of low stock.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `min_delivery_days` (int): 0 to 365; default 0
  - `max_delivery_days` (int): 0 to 365; default 0
  - `active` (bool): default true
  - `description` (string): at most 2000 characters
  - `delivery_unit` (string): one of days, weeks; default 'days'
  - `low_stock_threshold` (int|null): 0 or more

### `PUT /stockrooms/{id}`

Changes a stockroom's name, delivery times and low-stock warning, or turns it on or off. Turned off, its stock stops counting; turned on, it counts again and customers who asked to hear of an item back in stock are emailed.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `min_delivery_days` (int): 0 to 365; default 0
  - `max_delivery_days` (int): 0 to 365; default 0
  - `active` (bool): default true
  - `description` (string): at most 2000 characters
  - `delivery_unit` (string): one of days, weeks; default 'days'
  - `low_stock_threshold` (int|null): 0 or more

### `DELETE /stockrooms/{id}`

Deletes a stockroom and the stock it holds; not while it is the only one holding some items, or owes items on backorder.

- Who: staff who may change the catalog (`orillacart_catalog`); needs a nonce (not with an API key)

## /storefront-settings

### `GET /storefront-settings`

Shows the storefront's settings: product data for search engines, sharing tags, the wishlist, recently viewed products, the data layer, filters, and the store notice with its translations.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /storefront-settings`

Replaces the storefront's settings: product data for search engines, sharing tags, who may keep a wishlist, recently viewed products, the data layer, filters, and the store notice shoppers read over the shop's pages.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `structured_data` (bool): default true
  - `sharing_tags` (string): one of auto, always, never; default 'auto'
  - `wishlist` (string): one of guests, accounts, off; default 'guests'
  - `recently_viewed` (bool): default true
  - `data_layer` (bool): default false
  - `hide_single_value_filters` (bool): default true
  - `list_untranslated` (bool): default true
  - `notice` (bool): default false
  - `notice_text` (string): at most 300 characters
  - `notice_link` (string): at most 2000 characters
  - `notice_link_label` (string): at most 60 characters
  - `notice_dismissible` (bool): default true
  - `notice_translations` (array|null): stays when left out

## /tax

### `PUT /tax/eu-threshold`

Changes the EU's threshold of distance sales the shop measures against, alone: the tax settings then.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `threshold` (string): required; matches `/^\d{1,12}(\.\d{1,2})?$/`

### `GET /tax/groups`

Lists the tax groups by name, with their rates; nothing changes.

- Who: any of the shop's staff

### `POST /tax/groups`

Adds a tax group, which products and shipping are taxed by, with its tax service code.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `tax_code` (string|null): matches `/^[A-Za-z0-9][A-Za-z0-9._:-]{0,39}$/D`

### `GET /tax/groups/{id}`

Shows one tax group with its rates.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /tax/groups/{id}`

Renames a tax group, or changes its tax service code.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): required; not empty; at most 100 characters
  - `tax_code` (string|null): matches `/^[A-Za-z0-9][A-Za-z0-9._:-]{0,39}$/D`

### `DELETE /tax/groups/{id}`

Removes a tax group that is not the default and that no products or shipping use.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `POST /tax/groups/{id}/eu-standard-rates`

Fills a tax group with the standard VAT rate of every EU country it has none for: the group, as it is then.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `POST /tax/groups/{id}/rates`

Adds a rate to a tax group, for a country and, if given, a state, cities or postcodes.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `country` (string): required; matches `/^[A-Z]{2}$/`
  - `state` (string|null): required; matches `/^[A-Z0-9]{1,3}$/`
  - `percent` (string): required; matches `/^\d{1,3}(\.\d{1,4})?$/`
  - `name` (string): at most 64 characters
  - `priority` (int): 0 to 1000; default 0
  - `postcodes` (array): at most 500 items; each at most 21 characters
  - `compound` (bool): default false
  - `code` (string|null): matches `/^[A-Za-z0-9._-]{1,40}$/`
  - `cities` (array): at most 100 items; each at most 64 characters
  - `shipping` (bool): default true

### `GET /tax/groups/{id}/rates/csv`

A tax group's rates as CSV, in WooCommerce's columns: {csv}, for the browser to save as a file.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `POST /tax/groups/{id}/rates/csv`

Adds the rates of a CSV file (WooCommerce's columns) to a tax group, or puts them in place of its rates: the group, as it is then. Every row is checked first; one that cannot be is named and nothing is saved.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `csv` (string): required; not empty; at most 2000000 characters
  - `replace` (bool): default false

### `PUT /tax/groups/{id}/rates/{rate}`

Changes a rate of a tax group.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `country` (string): required; matches `/^[A-Z]{2}$/`
  - `state` (string|null): required; matches `/^[A-Z0-9]{1,3}$/`
  - `percent` (string): required; matches `/^\d{1,3}(\.\d{1,4})?$/`
  - `name` (string): at most 64 characters
  - `priority` (int): 0 to 1000; default 0
  - `postcodes` (array): at most 500 items; each at most 21 characters
  - `compound` (bool): default false
  - `code` (string|null): matches `/^[A-Za-z0-9._-]{1,40}$/`
  - `cities` (array): at most 100 items; each at most 64 characters
  - `shipping` (bool): default true

### `DELETE /tax/groups/{id}/rates/{rate}`

Removes a rate from a tax group.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)

### `GET /tax/import-schemes`

The import schemes there are for low-value goods, and those the shop sells under.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /tax/import-schemes`

Replaces the import schemes the shop sells under: those as they are then.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `schemes` (array): at most 10 items

### `GET /tax/nexus-thresholds`

The economic nexus thresholds the shop goes by.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /tax/nexus-thresholds`

Saves the economic nexus thresholds: for every US state, and for those whose own differ.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `everywhere` (SaveNexusThreshold): required
  - `states` (list<SaveNexusThreshold>): at most 60 items

### `GET /tax/settings`

Shows how the shop taxes: by which address, whether prices include tax, the default group, a tax service, and how tax is shown.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /tax/settings`

Replaces the tax settings: by which address the shop taxes, whether prices include tax, the default group, a tax service, and how tax is shown.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `basis` (string): required; one of shipping_address, billing_address, shop_address, eu_origin, eu_destination
  - `default_group_id` (int|null): required; more than 0
  - `prices_include_tax` (bool): default false
  - `reverse_charge` (bool): default false
  - `rounds_each_line` (bool): default false
  - `origin_regions` (array): at most 100 items
  - `provider` (string|null): matches `/^[a-z][a-z0-9_]{0,39}$/`
  - `when_provider_fails` (string): one of shop_rates, refuse; default 'shop_rates'
  - `accepts_certificates` (bool): default false
  - `shown_in_shop` (string): one of as_entered, with_tax, without_tax; default 'as_entered'
  - `shown_in_cart` (string): one of as_entered, with_tax, without_tax; default 'as_entered'
  - `price_suffix` (string): at most 80 characters; matches `/^[^<>\x00-\x1F]*$/`
  - `same_price_everywhere` (bool): default true
  - `shipping_taxed_as_items` (bool): default false
  - `eu_threshold` (string|null): matches `/^\d{1,12}(\.\d{1,2})?$/`; stays when left out

## /test-data

### `GET /test-data`

How many test orders and test customers the shop has: those made to try it out, never emailed and not counted.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `DELETE /test-data`

Removes every test order (an open one cancelled first, so its stock comes back) and every test customer's account; answers how many went. Sales and real customers are never touched.

- Who: full shop managers only; needs a nonce (not with an API key)

## /translations

### `GET /translations`

The translations of some of a type's objects, by object id, field and locale; nothing changes.

- Who: any of the shop's staff
- Query:
  - `type` (string): not empty
  - `ids` (string): matches `/^\d+(,\d+)*$/`

## /ucp

### `POST /ucp/carts`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `GET /ucp/carts/{id}`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `PUT /ucp/carts/{id}`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/carts/{id}/cancel`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/catalog/lookup`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/catalog/search`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/checkout-sessions`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `GET /ucp/checkout-sessions/{id}`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `PUT /ucp/checkout-sessions/{id}`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/checkout-sessions/{id}/cancel`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/checkout-sessions/{id}/complete`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

### `POST /ucp/mcp`

UCP's MCP binding (design 75): the same operations as tools (search_catalog, lookup_catalog, create_checkout, get_checkout, update_checkout, complete_checkout, cancel_checkout), the agent's profile and idempotency key in each call's `meta`. Stateless, as MCP allows: `initialize` is answered for clients that start with it, every other request stands alone. A business outcome is a result; a protocol failure is error -32000 (-32001 for the agent's profile), with UCP's code and words in its data.

- Who: the payment provider, signed

### `GET /ucp/oauth/.well-known/oauth-authorization-server`

The metadata of the sign-in buyers link their account through (RFC 8414), where a platform looks for it by appending a discovery path to the issuer; the site's root well-known addresses answer the same (UcpWellKnown).

- Who: anyone

### `GET /ucp/oauth/.well-known/openid-configuration`

The metadata of the sign-in buyers link their account through (RFC 8414), where a platform looks for it by appending a discovery path to the issuer; the site's root well-known addresses answer the same (UcpWellKnown).

- Who: anyone

### `POST /ucp/oauth/revoke`

The token and revocation endpoints of account linking (design 76): a code and its PKCE verifier for tokens, a refresh token for new ones, or either token to end the link (RFC 7009). Platforms are public clients and prove themselves with PKCE and the token itself, so no nonce: the action checks (signed). Errors are RFC 6749's.

- Who: the payment provider, signed

### `POST /ucp/oauth/token`

The token and revocation endpoints of account linking (design 76): a code and its PKCE verifier for tokens, a refresh token for new ones, or either token to end the link (RFC 7009). Platforms are public clients and prove themselves with PKCE and the token itself, so no nonce: the action checks (signed). Errors are RFC 6749's.

- Who: the payment provider, signed

### `GET /ucp/orders/{id}`

UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads by GET under a larger limit of their own.

- Who: the payment provider, signed

## /webhooks

### `GET /webhooks`

The webhooks, and the topics they can listen to.

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `POST /webhooks`

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): not empty; at most 100 characters
  - `url` (string): not empty; an address (URL); at most 500 characters
  - `topics` (list<string>): at least 1 items
  - `active` (bool): default true
  - `failure_limit` (int): 0 to 1000; default 10

### `PUT /webhooks/{id}`

Changes a webhook, or deletes it with what it delivered.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): not empty; at most 100 characters
  - `url` (string): not empty; an address (URL); at most 500 characters
  - `topics` (list<string>): at least 1 items
  - `active` (bool): default true
  - `failure_limit` (int): 0 to 1000; default 10

### `DELETE /webhooks/{id}`

Changes a webhook, or deletes it with what it delivered.

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)
- Body (JSON):
  - `name` (string): not empty; at most 100 characters
  - `url` (string): not empty; an address (URL); at most 500 characters
  - `topics` (list<string>): at least 1 items
  - `active` (bool): default true
  - `failure_limit` (int): 0 to 1000; default 10

### `GET /webhooks/{id}/deliveries`

A webhook's test (POST …/ping: a webhook.ping event, sent by the background jobs), its new secret (POST …/secret), and the tries at delivering to it (GET …/deliveries, newest first).

- Who: staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)

### `POST /webhooks/{id}/ping`

A webhook's test (POST …/ping: a webhook.ping event, sent by the background jobs), its new secret (POST …/secret), and the tries at delivering to it (GET …/deliveries, newest first).

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

### `POST /webhooks/{id}/secret`

A webhook's test (POST …/ping: a webhook.ping event, sent by the background jobs), its new secret (POST …/secret), and the tries at delivering to it (GET …/deliveries, newest first).

- Who: staff who may change extensions, keys and webhooks (`orillacart_extensions`); needs a nonce (not with an API key)

## /withdrawals

### `POST /withdrawals`

"Confirm withdrawal" with the items named, by the order's logged-in customer or from the link emailed to the order's address: the consumer's declaration, acknowledged at once by email. `items` names the items withdrawn from; left out, the whole order. An empty list is refused, never taken as all.

- Who: anyone; needs a nonce (not with an API key); at most 20 an hour from each address
- Body (JSON):
  - `token` (string): required; not empty; at most 200 characters
  - `name` (string): required; not empty; at most 200 characters
  - `confirmation_email` (string): required; not empty; an email
  - `items` (list<ReturnItem>|null): 1 to 200 items

### `POST /withdrawals/answers`

Whether a withdrawal declared by the order's number and email is the customer's, from the link in its acknowledgement. Nothing is refunded, refused or cancelled by the answer: the shop reads it.

- Who: anyone; needs a nonce (not with an API key); at most 20 an hour from each address
- Body (JSON):
  - `token` (string): required; not empty; at most 200 characters
  - `mine` (bool): required

### `POST /withdrawals/declarations`

"Confirm withdrawal" without an account or a link: the consumer's declaration, by the order's number and email. The answer is the same whether or not an order has them; the email that confirms the declaration says which.

- Who: anyone; needs a nonce (not with an API key); at most 20 an hour from each address
- Body (JSON):
  - `number` (int): required; more than 0
  - `email` (string): required; not empty; an email
  - `name` (string): required; not empty; at most 200 characters; matches `~\A(?:[\p{L}\p{M}\p{N}\s,;()#&+'"’%*\-–!?_]|(?![<>])\p{S}|/(?!/)|:(?!/)|\.(?!\p{L}{2}))+\z~u`
  - `part` (string|null): not empty; at most 500 characters; matches `~\A(?:[\p{L}\p{M}\p{N}\s,;()#&+'"’%*\-–!?_]|(?![<>])\p{S}|/(?!/)|:(?!/)|\.(?!\p{L}{2}))+\z~u`

### `POST /withdrawals/orders`

What of an order is left to withdraw from: for its logged-in customer, or from the link emailed to the order's address.

- Who: anyone; needs a nonce (not with an API key); at most 20 an hour from each address
- Body (JSON):
  - `token` (string): required; not empty; at most 200 characters

## /words

### `GET /words`

The kinds of things of add-ons' own whose words are translated in the shop, such as a bookings plugin's services; those with a screen of their own for it are not among them.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `GET /words/{name}`

The things of a kind that have words to translate, a page at a time: "next" is what to ask for the next page after.

- Who: staff who may see the settings (`orillacart_view_settings`)
- Query:
  - `after` (int): 0 or more; default 0

### `GET /words/{name}/{id}`

A thing's words and their translations in each of the site's other languages, with how many plural forms each language has.

- Who: staff who may see the settings (`orillacart_view_settings`)

### `PUT /words/{name}/{id}`

Saves translations of a thing's words, by the word's key and the locale; the words and languages not sent keep theirs, an empty text removes one. Answers the words and translations as they are now.

- Who: staff who may change the settings (`orillacart_settings`); needs a nonce (not with an API key)
- Body (JSON):
  - `translations` (array)

## /{kind}

### `PUT /{kind}/{id}/extensions/{extension}`

Saves an add-on's fields on a product, an order or a customer: the fields sent change, the others stay, null clears one. Each value is checked as the add-on's own write of it would be; a field the add-on declared read-only is refused. Answers the add-on's fields on the record afterwards.

- Who: any of the shop's staff; needs a nonce (not with an API key)
- Body (JSON):
  - `fields` (array)

## Shapes

The objects fields above take.

### AddressData

- `first_name` (string): required; not empty; at most 200 characters
- `last_name` (string): required; not empty; at most 200 characters
- `street` (string): required; not empty; at most 200 characters
- `city` (string): required; not empty; at most 200 characters
- `postcode` (string): required; not empty; at most 20 characters
- `country` (string): required; not empty; matches `/^[A-Z]{2}$/`
- `phone` (string): required; not empty; at most 40 characters; matches `/^[0-9 +().\/-]+$/`
- `state` (string|null): matches `/^[A-Z0-9]{1,3}$/`

### ChangeStockLevel

- `kind` (string): required; one of product, variation, option
- `id` (int): required; more than 0
- `stockroom_id` (int): required; more than 0
- `quantity` (int|null): 0 or more
- `was` (int|null)
- `change` (int|null)

### EditedItem

- `product_id` (int): required; more than 0
- `quantity` (int): required; 1 to 9999
- `option_ids` (list<int>): each more than 0
- `unit_price` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`
- `bundle_choices` (list<int>): at most 100 items; each more than 0
- `line` (int|null): 0 or more

### EmailWords

- `text` (string): required; not empty
- `locale` (string): required; matches `/^[a-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2}\z/`
- `words` (string): required

### OfferedCurrencyView

- `code` (string): required; matches `/^[A-Z]{3}$/D`
- `rate` (string): required; matches `/^\d{1,8}(\.\d{1,8})?$/`
- `rounding` (string): one of decimals, whole, ninety_nine; default 'decimals'

### PriceTierData

- `min_quantity` (int): required; 1 to 1000000
- `kind` (string): required; one of percent, amount_off, fixed_price
- `value` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/D`

### RefundLine

- `line` (int): required; 0 or more
- `quantity` (int): required; 0 or more

### ReturnItem

- `line` (int): required; 0 or more
- `quantity` (int): required; more than 0

### SaveAttribute

- `name` (string): required; not empty; at most 100 characters
- `options` (list<SaveOption>): required; at least 1 items
- `required` (bool): default false
- `price_hidden` (bool): default false
- `id` (int|null): more than 0
- `translations` (array|null): stays when left out
- `in_specifications` (bool): default true

### SaveBundle

- `items` (list<SaveBundleItem>): required; 1 to 50 items
- `pricing` (string): one of fixed, sum; default 'fixed'
- `discount` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/D`

### SaveBundleItem

- `product_id` (int): required; more than 0
- `quantity` (int): 1 to 9999; default 1
- `variation_ids` (list<int>): at most 100 items; each more than 0
- `optional` (bool): default false

### SaveDeliverySchedule

- `weekdays` (list<int>): required; 1 to 7 items
- `lead_days` (int): 0 to 60; default 1
- `cutoff` (string|null): matches `/^([01]\d|2[0-3]):[0-5]\d$/`
- `days_ahead` (int): 1 to 90; default 14
- `closed` (list<string>): at most 366 items
- `slots` (list<SaveDeliverySlot>): at most 24 items
- `required` (bool): default false

### SaveDeliverySlot

- `id` (string): required; matches `/^[a-z0-9][a-z0-9-]{0,39}$/`
- `from` (string): required; matches `/^([01]\d|2[0-3]):[0-5]\d$/`
- `to` (string): required; matches `/^([01]\d|2[0-3]):[0-5]\d$/`
- `limit` (int|null): more than 0

### SaveFieldChoice

- `label` (string): required; not empty; at most 100 characters
- `value` (string): at most 40 characters
- `price` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
- `translations` (array|null): stays when left out

### SaveFieldCondition

- `field` (string): required; not empty
- `values` (list<string>)

### SaveFormField

- `label` (string): required; not empty; at most 100 characters
- `kind` (string): one of text, textarea, number, date, checkbox, choice, file; default 'text'
- `key` (string): at most 30 characters
- `required` (bool): default false
- `help` (string): at most 300 characters
- `placeholder` (string): at most 100 characters
- `longest` (int): 1 to 2000; default 200
- `choices` (list<SaveFieldChoice>): at most 50 items
- `display` (string): one of list, buttons; default 'list'
- `price` (string|null): matches `/^\d{1,11}(\.\d{1,4})?$/`
- `min` (string|null): matches `/^-?\d{1,11}(\.\d{1,4})?$/`
- `max` (string|null): matches `/^-?\d{1,11}(\.\d{1,4})?$/`
- `whole` (bool): default false
- `section` (string): one of billing, shipping, order; default 'order'
- `condition` (SaveFieldCondition|null)
- `types` (list<string>): each one of image/jpeg, image/png, image/webp, image/gif, application/pdf
- `largest` (int): 1 to 20; default 10
- `pdf_links` (bool): default false
- `translations` (array|null): collection; stays when left out

### SaveNexusThreshold

- `sales` (string|null): matches `/^\d{1,11}(\.\d{1,2})?$/`
- `orders` (int|null): more than 0
- `state` (string|null): matches `/^[A-Z]{2}$/`

### SaveOption

- `name` (string): required; not empty; at most 100 characters
- `adjustment` (string): matches `/^-?\d{1,11}(\.\d{1,4})?$/`; default '0'
- `id` (int|null): more than 0
- `adjustment_kind` (string): one of amount, percent; default 'amount'
- `translations` (array|null): stays when left out

### SaveParcel

- `number` (string): required; not empty; at most 64 characters
- `tracking_url` (string|null): an address (URL); at most 500 characters

### SavePickupLocation

- `id` (string): required; matches `/^[a-z0-9][a-z0-9-]{0,39}$/`
- `name` (string): required; not empty; at most 100 characters
- `address` (string): required; not empty; at most 255 characters
- `hours` (string): at most 255 characters
- `fee` (string): matches `/^\d{1,14}(\.\d{1,4})?$/D`; default '0'
- `translations` (array|null): collection; stays when left out

### SaveRange

- `min` (string): matches `/^\d{1,14}(\.\d{1,4})?$/D`; default '0'
- `max` (string|null): matches `/^\d{1,14}(\.\d{1,4})?$/D`

### SaveSale

- `price` (string): required; matches `/^\d{1,11}(\.\d{1,4})?$/D`
- `from` (DateTimeImmutable|null)
- `until` (DateTimeImmutable|null)

### SaveShippingRate

- `name` (string): required; not empty; at most 100 characters
- `price` (string): required; matches `/^\d{1,14}(\.\d{1,4})?$/D`
- `id` (int|null): more than 0
- `per_item` (bool): default false
- `regions` (list<string>)
- `weight` (SaveRange|null)
- `volume` (SaveRange|null)
- `length` (SaveRange|null)
- `width` (SaveRange|null)
- `height` (SaveRange|null)
- `subtotal` (SaveRange|null)
- `taxable` (bool): default true
- `tax_group_id` (int|null): more than 0
- `shipping_classes` (list<int>)
- `postcodes` (list<string>): each at most 30 characters
- `excluded_regions` (list<string>)
- `excluded_postcodes` (list<string>): each at most 30 characters
- `items` (SaveRange|null)
- `translations` (array|null): stays when left out

### SetStockLevel

- `stockroom_id` (int): required; more than 0
- `quantity` (int|null): 0 or more
- `was` (int|null)
- `change` (int|null)

### ShipItem

- `line` (int): required; 0 or more
- `quantity` (int): required; more than 0

### UpdateEmailLook

- `logo` (int|null): more than 0
- `logo_width` (int): 40 to 400; default 180
- `accent` (string): css color; default '#2271b1'
- `background` (string): css color; default '#f4f4f5'
- `paper` (string): css color; default '#ffffff'
- `ink` (string): css color; default '#1e1e1e'
- `font` (string): one of system, arial, verdana, trebuchet, georgia, times; default 'system'
- `corners` (int): 0 to 24; default 6
- `foot` (string|null): at most 5000 characters
- `foot_translations` (array): each at most 5000 characters
