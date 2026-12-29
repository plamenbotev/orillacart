# Shoppers' AI agents (UCP)

An AI agent that shops for a person (an assistant asked "find me a desk lamp under €50 and order it") finds the
shop's products and prepares the order through the [Universal Commerce Protocol](https://ucp.dev), release
2026-08-25. The person always pays at the shop's own checkout: the agent hands them a link. This is the shoppers'
side; the manager's side, an assistant that runs the shop, is [the assistant](assistant.md). Design 75 has the
reasons.

## Switching it on

Shop › Integrations › Shoppers' AI agents. Off by default; while off, the profile and every endpoint answer 404.
The card shows where agents find the shop: `https://your-site/.well-known/ucp`. It also holds the choice to serve
only agents that sign their requests (see Signed requests).

## What an agent can do

| Operation | REST (`/wp-json/orillacart/v1/ucp`) | MCP tool (`/wp-json/orillacart/v1/ucp/mcp`) |
| --- | --- | --- |
| Find products | `POST /catalog/search` | `search_catalog` |
| Read products by id | `POST /catalog/lookup` | `lookup_catalog` |
| Start a checkout | `POST /checkout-sessions` | `create_checkout` |
| Read it | `GET /checkout-sessions/{id}` | `get_checkout` |
| Change it (the whole session) | `PUT /checkout-sessions/{id}` | `update_checkout` |
| Ask to complete it | `POST /checkout-sessions/{id}/complete` | `complete_checkout` |
| Cancel it | `POST /checkout-sessions/{id}/cancel` | `cancel_checkout` |
| Gather a cart | `POST /carts` | `create_cart` |
| Read it | `GET /carts/{id}` | `get_cart` |
| Change it (the whole cart) | `PUT /carts/{id}` | `update_cart` |
| End it | `POST /carts/{id}/cancel` | `cancel_cart` |
| Read the order it became, or a linked buyer's own | `GET /orders/{id}` (signed, or with the buyer's token) | `get_order` (the same) |

- **The catalogue is the shop page's.** The same search, only what shoppers may find (published, not behind a
  password, not "ask for the price"), priced as a visitor sees prices, or, with a linked buyer's token that may
  gather a cart or a checkout, as that customer sees them. Amounts are in the currency's smallest unit
  as ISO 4217 counts it (`1250` is €12.50), whatever decimals the shop shows: a shop of whole forints still says
  `199000` for 1990 Ft. The price filter reads the prices every visitor sees. A product's variants are its variations; a simple product is its own. A variant's id
  (`prod_12`, `prod_30_var_41`) is what a checkout takes.
- **What a product says.** A product sold in variations lists what is chosen in `options` (each attribute's
  `name` and its `values`), and each variant says which it is in its own `options` (`name`, `label`, and the
  value's `id`). A variant's `availability` has `available` and a `status`: `in_stock`, `backorder` or
  `out_of_stock`. `media` holds the product's picture and then its gallery's, up to 12. `categories` name each
  category by path (`Lighting > Desk lamps`, `taxonomy: merchant`), and `filters.categories` takes that path, the
  category's own name, or its id. `rating` (`value`, `scale_min` 1, `scale_max` 5, `count`) is there once the
  product has published reviews.
- **A lookup says which id gave what.** Asked for a product's id, the shop answers the product with all it is
  sold as; asked for a variant's, with that variant alone. Each variant carries `inputs`: the ids of the request
  that gave it, `match: exact` for its own id and `featured` for its product's.
- **Only what can be bought now.** `filters.in_stock: true` in a search leaves out what is sold out: a filter of
  the shop's own, as UCP lets a business add.
- **The filters shoppers see.** `filters.brands` takes brand names (or ids), any of them. `filters.options` takes
  the shop's own filters, each with the values wanted, any of them: `{"Size": ["M", "L"], "Colour": ["Red"]}`. A
  filter is named by the label shoppers see beside the product list, or by the name a product's `options` carry;
  the values are the option labels, in any case. Every filter given must hold. A brand or a filter the shop has
  not finds nothing, never everything. The results come in the shop's own order, or by best match when there
  are words: UCP has no field to choose an order.
- **A checkout session is one of the shop's carts.** Items are added as a shopper adds them, refused for the same
  reasons (out of stock, not for sale, a cart rule), and priced by the shop's own checkout: taxes, discounts, fees,
  the ways to ship to the address given. What cannot be ordered comes back as a message on its line
  (`out_of_stock`, `item_unavailable`), never as an order changed silently.
- **Products that need choices.** A product ordered with a choice or an answer (an option that is no variation,
  a bundle's parts, a text to print) is not put in a cart by an agent: its line comes back `item_unavailable`
  with the shop's reason and the product's page, where the buyer orders it. The other lines are taken. A search
  or a lookup says so before the agent tries: a message for each such product, `type: info`,
  `code: buyer_input_required`, `path: $.products[n]`, with its page; the shop asks as its cart asks (a product,
  or its first variation, added with nothing chosen). An agent cannot give those choices yet (PLAN 1021).
- **What else the checkout asks.** Questions the shop's checkout asks besides (an add-on's field, a checkout
  form's: a gift note, a VAT number) come back on a checkout session as messages, one each: `type: info`,
  `code: buyer_input_required`, `severity: requires_buyer_input`, saying the question, whether it must be
  answered, and what may be chosen. The buyer answers them at the shop's checkout; they keep no session from
  being handed over, and a cart is asked none. An agent cannot give the answers yet (PLAN 1021).
- **The buyer pays at the shop.** Once the session has the items, the buyer's email, and where it ships with a way
  to ship chosen, it is `requires_escalation` with a `payment_required` message and a `continue_url`. That link
  asks the buyer once ("An assistant prepared a cart for you…"), then
  gives the cart to the buyer's browser and opens the shop's checkout, filled with the buyer and address the agent
  gave. A browser that holds a filled cart of its own keeps it, as a reminder's link does: the agent's items are
  added to it. Once the buyer took the cart it is theirs, also when they log in with it: the agent reads the
  session as it last saw it, not what the buyer adds or takes out, and changes it no more (`checkout_closed`);
  cancelling ends the session and leaves the buyer their cart. An agent that wants something else in it makes a
  new session. The link names the session by a random id of its own, never the `chk_…` the agent uses, so whoever
  has the link can open the cart and nothing of the endpoints. They review it, choose how to pay, and place the order as any customer does: the shop's terms, payment
  methods, 3-D Secure, confirmation email. An order placed while the session is open, with at least one of its
  items in it, completes it; after its six hours, or with none of its items, the order is the shop's own and no
  agent's. The session is then `completed`, with the order's id and, as its
  `permalink_url`, the shop's account page: the buyer has the receipt's link in their confirmation email, and
  whoever holds the session's id (who made it, and need not be the buyer) is given none.
  `complete_checkout` never pays: it answers where the buyer does.
- **Who may open a session.** Only requests that name the profile that made it. One made by a signed request (a
  signature of the whole of it, see Signed requests) opens to requests signed the same way for that profile, for
  every operation, its cart included; one made unsigned opens to whoever knows its id. A session that does not
  open is answered as one that is not there: 404 `not_found`, or a cart's error answer. Once a session is over
  (completed, cancelled or run out), an unsigned request is no longer told who the buyer is or where it ships:
  `buyer` and `fulfillment` are left out.

## What an agent sends

- `UCP-Agent: profile="https://…"` on every REST request (`meta["ucp-agent"].profile` in an MCP call). The shop
  reads that profile (https only, never a private address, no redirects, at most 128 KiB; its `ucp` member kept an hour,
  a profile that could not be read not asked for again for a minute; 30 profiles a caller in ten minutes, then
  429) and answers with the
  capabilities both name at version 2026-08-25. A profile that cannot be read is 424 `profile_unreachable`, one
  that is not a profile 422 `profile_malformed`; a profile at another version gets `capabilities_incompatible`.
- `Idempotency-Key` on every REST change (in MCP, `meta["idempotency-key"]`, required to complete or cancel). The
  same key and body, from the same agent for the same session, is answered as before, for a day; the same key
  with another body is 409. The key is claimed before the change runs, in the database: a second request with it
  while the first runs changes nothing and gets 409 `idempotency_in_progress` (send it again in a moment). A
  claim whose request never answered runs out after a minute.
- Every request is counted per caller's network, before anything else is done for it: a change, a catalog search
  or lookup and every MCP tool call 1200 in ten minutes, reads by GET 6000 in ten minutes of their own; then 429
  `rate_limited`, over REST with `Retry-After` (PLAN 1154, 1331).
- A request about a checkout or a cart that is not there keeps nothing: neither its signature nor its
  `Idempotency-Key` is taken.
- Every answer of the checkout endpoints (REST and MCP) is sent `Cache-Control: no-store, private`: it holds the
  buyer's details.
- Once the buyer took the cart, the agent's change or cancel leaves it as it is, also when it
  comes at that very moment.
- `Request-Id` is echoed back.

## Amounts and tax

A platform shows the buyer every entry of `totals`, so the entries before the `total` always add up to it. Where
the shop's prices are before tax, the tax is an entry of its own (`type: tax`). Where they already include it, there
is no `tax` entry: the `total` says it in its `display_text` ("Total, including 1.00 € tax"). This holds for
checkouts, carts and orders alike.

## A cart before a checkout

An agent that is still gathering items, with nobody asked to buy yet, keeps them in a cart (UCP's cart
capability, `dev.ucp.shopping.cart`).

- A cart is one of the shop's carts, priced as a visitor sees prices: `line_items`, `currency`, `totals` and
  `expires_at`. It has no status, no buyer and no link to pay at. Its totals are an estimate: shipping and the
  tax of where it ships are worked out by the checkout. The agent's `context` (country, currency) and
  `attribution` are taken as for a checkout.
- `create_checkout` with `cart_id` makes the checkout of it. The cart's lines and context are the checkout's,
  whatever the request names for them; the buyer and where it ships, which a cart has not, come from the request.
  Asked again for the same cart, the shop answers the checkout there is, as it is: a cart becomes one checkout,
  also when asked several times at once.
- The cart and its checkout are one session (`cart_…` and `chk_…` with the same digits), so they cannot drift
  apart: changing either changes both, and the cart can still be changed while the checkout waits.
- A cart lasts as a checkout does (six hours; a checkout made from it starts its own six). Cancelling a cart
  answers it as it was and ends the checkout made from it. A cart that was cancelled, ordered or ran out is
  answered `not_found` in an error answer with status 200, as UCP writes it, not as a missing page.
- Changes carry an `Idempotency-Key` (over MCP, cancelling does) and are counted per caller like a checkout's.
  Shop › Integrations counts a checkout as started when one is made from the cart, not when the cart is.

## Buyers link their account

A buyer can let one platform's agents shop as them (UCP's identity linking, `dev.ucp.common.identity_linking`;
[design 76](designs/76-buyers-link-their-account.md)). Off until the owner says.

**The owner.** Shop › Integrations › Shoppers' AI agents › "Buyers may link their account to an agent", and
below it the platforms that may ask, one host a line (`agents.example.com`). Only a platform on the list may ask a
customer for anything; one taken off the list loses the links it had. The site needs pretty permalinks and https.

**The buyer.** The platform sends them to a page of the shop. They log in as at any time, and the page says which
platform asks, named by its address, and what it will be able to do; they press Allow or Not now. An account that
manages the shop cannot be linked. On their account page, under Assistants, they see the platforms they linked,
when each last acted, and unlink one. Changing the password unlinks all of them; so does deleting the account or
erasing the person. That ends everything given for the account until then, codes not used yet included, on every
site of a network (PLAN 1331).

**What a linked agent gets.** With the buyer's token on a request:

- a cart or checkout it makes is the customer's: their group's prices and tax exemption, and a checkout starts
  with who they are (email, name) and where they have things sent (their saved address), which the agent may
  replace. It is still a cart of its own: nothing is added to the cart the customer has open at the shop until
  they open the agent's link, and they still review and pay at the shop's checkout;
- only that link opens the session afterwards. Its id alone, or another buyer's token, finds nothing;
- its `continue_url` is for that customer, logged in. Anyone else who opens it is sent to log in, and comes back to
  it, and is shown nothing of the session until then; nor does a checkout start with its buyer and address for
  anyone else;
- `get_order` answers the customer's own orders, wherever they were placed, as it answers an agent its session's
  order (the street, phone and email left out), but whole, what the buyer added included, and needs no
  signature. An order placed at the shop's own
  checkout has no `checkout_id`.

Store credit, gift cards and downloads are not shown to an agent. A request without a token works as before.

**For platforms.** OAuth 2.1, authorization code with PKCE (`S256` only), public clients.

| | |
| --- | --- |
| Discovery | `/.well-known/oauth-protected-resource` names the issuer, `…/wp-json/orillacart/v1/ucp/oauth`; its metadata is at `/.well-known/oauth-authorization-server/wp-json/orillacart/v1/ucp/oauth` and at `{issuer}/.well-known/openid-configuration` |
| Client | A client ID metadata document: `client_id` is its https address, whose host the owner named; `redirect_uris` matched exactly (a loopback's port aside); `token_endpoint_auth_method: none`. Nothing registers itself |
| Scopes | `dev.ucp.shopping.cart:manage`, `dev.ucp.shopping.checkout:manage`, `dev.ucp.shopping.order:read`; all three when none is asked. Asked again for more, a link keeps what it had |
| Authorization | The answer carries `code`, `state` and `iss` (RFC 9207). A code is good once, for ten minutes; shown a second time, it ends the link it made |
| Tokens | `POST {issuer}/token`. Access tokens last an hour; refresh tokens thirty days and are used once: the one replaced, shown again after a minute, ends the link |
| Revocation | `POST {issuer}/revoke` with `token` and `client_id` (RFC 7009): either token ends the link at once |
| On a request | `Authorization: Bearer …`, over REST and over MCP's HTTP request. A token that is wrong, ran out or was taken back is 401 `identity_required` with `WWW-Authenticate: Bearer realm="{issuer}", resource_metadata="…", error="invalid_token"`; one the buyer did not allow the operation to is 403 `insufficient_scope` with the `scope` needed. A token the shop does not know is never read as no token |

A session is linked when it is made: a token on a later request does not make an older session the buyer's.

## The order, for the agent that prepared it

Once the buyer has placed the order, the agent whose session it was can read how it stands (UCP's order
capability, `dev.ucp.shopping.order`): `GET /orders/{id}` with the id the completed session gave, or `get_order`
over MCP.

- **Signed requests only**, whatever the owner chose for the rest: an order's number can be guessed, and the name
  in `UCP-Agent` is anyone's to write, so the shop answers the platform that proves it is the one (see Signed
  requests). An unsigned request is refused `signature_missing` (401); an order of another platform's session, of
  the shop's own pages, or none at all is `not_found` (404) alike.
- **The session's own items.** The buyer may add things to the cart before they order. The agent is told of the lines
  whose items its session held when it last saw it: those `line_items`, the shipments and refunds that had any of
  them, and `totals` of them alone (`subtotal`, `discount`, `total`, and `tax` where it is not in the prices), without the order's shipping and fees,
  with an `info` message, `items_of_the_session`, that says so. A refund that also gave back something else is
  listed without its amount. An order of nothing but the session's items is answered whole, gifts and shipping
  included. A buyer's account link with `order:read` reads the whole order.
- The answer is the order as it is now: `checkout_id`, the lines with `quantity { original, total, fulfilled }`
  and their status (`processing`, `partial`, `fulfilled`, `removed`), `fulfillment.expectations` (what ships and
  where to, what is digital), `fulfillment.events` (each shipment with its carrier, tracking number and link, as
  `processing`, `shipped`, `delivered` or `returned_to_sender`; for a shop that books no shipments, one `shipped`
  event when the order left), `adjustments` (each refund, its amount below zero, with the lines it was for),
  the totals, and the `attribution` the agent sent.
- What the buyer gave the shop is not read back: no name, street, phone, email or way of paying. The destination
  is the town, region, postcode and country. `permalink_url` is the shop's account page, where the buyer finds the
  order with their own number and email.
- A line's `total` is what is left of it after refunds; a cancelled order's lines are `removed`, with a message.
- The session stays the order's for as long as the shop keeps the order, so the agent can ask months later. A day
  after it ended, what the session held of the buyer (contact, address, what it showed) is dropped; an order
  deleted takes its session along, and a session that became no order is forgotten a day after it ended.
- A buyer who linked their account can have their own orders read through that agent (see Buyers link their account).

### The agent is told when the order changes

A platform that wants to hear of its orders names an address in its profile, in the order capability's
`config.webhook_url`. The shop then POSTs the order there, as it is at that moment (the same body
`GET /orders/{id}` answers the agent: the session's own items), when it is placed, paid, moved along (sent, completed, cancelled), edited, refunded,
or a shipment is booked for it.

- **Signed by the shop.** Each message carries `Content-Digest`, `Signature-Input` and `Signature` (RFC 9421, over
  the method, the address, the digest, `Content-Type` and `UCP-Agent`), made with the key the shop's profile
  publishes first (`keys`), and `UCP-Agent` naming that profile: the platform checks it as the shop checks the
  platform's. Nothing is sent unsigned.
- `Webhook-Id` is the message's id, the same on every try, and `Webhook-Timestamp` when it was sent.
- Any `2xx` is taken as received. Anything else is tried again after 1, 4, 16 and 64 minutes and about 4 hours,
  then left among the failed jobs (Shop › Status) for the owner to see or retry.
- Changes that come together are one message. A message says how the order is, not what happened: the platform
  compares it with what it knew.
- The address is `https`, on the public internet; the shop follows no redirect from it. A profile without one is
  told nothing: its agent asks.
- A test order is told to nobody, and nothing is sent while the shop does not sell through agents, or not through that
  platform's (Which platforms may buy); what was queued before is not sent then.
- A courier's later word on a shipment (on its way, delivered) is told when it moves the order along; where it
  does not, the agent reads it with `get_order`.

## What the agent says of the buyer

An agent may send hints with a search, a lookup or a session (UCP's `context`), and what it says brought the buyer
(`attribution`). They are the agent's word, not proof; an address, once given, replaces them.

- `context.currency`: the catalogue and the session are priced in it when the shop offers the currency (Shop ›
  Settings › Currencies), by the shop's own rate and rounding; otherwise in the shop's own. The answer's
  `currency` says which. It stays the session's on later requests until the agent names another the shop offers,
  and the buyer's browser is given it with the cart, so the checkout shows the prices the agent showed. A price
  filter of a search is read in the same currency.
- `context.address_country` (two letters), with `address_region` and `postal_code`: before an address is given,
  tax and the ways to ship are estimated for that place, and the session lists the shipping options with their
  prices. The session is still not ready without an address.
- `attribution`: up to twenty names with text values, as a link's parameters are written (`campaign_id`,
  `gclid`…). They are kept with the session and written on the order as a note for the shop ("The agent says
  what brought the buyer: …"). Whether it is sent or not changes no answer.
- The hints and the attribution are sealed with the session, are part of the buyer's export, and go when the
  buyer is erased.
- `context.language`, else the request's `Accept-Language` (BCP 47 tags, with their `q` weights; REST and MCP
  alike): the answer is in the first of them the shop has (PLAN 1017), as a storefront page in that language
  answers (`RequestLanguage`, design 51): products' names and descriptions from their translations, the shop's
  words in `messages`. A tag is matched whole (`fr-CA` to `fr_CA`) before its language alone (`fr` to `fr_FR`).
  Only a language of the shop's Polylang or WPML is ever chosen; any other, or a shop with one language, is
  answered in the shop's own. Each request is answered in the language it asks for. A session also keeps the
  language (PLAN 1177), as the shop's code for it (UcpService finds it among the shop's; no tag of the agent's is
  kept as written), and a later request that names none, or one the shop has not, leaves it: the `continue_url`
  asks the buyer, and opens the checkout's translation, in that language (`AgentHandover::checkoutUrl()`, through
  the shop's Polylang or WPML).
  Protocol errors (a 4xx's `content`) stay in English, for the agent's developer.
- `intent`, `eligibility`, `location` and `payment` are ignored.

## Which orders came through an agent

An order a buyer places from a cart an agent prepared keeps where it came from: the host of the agent's profile,
written `agent:assistant.example`. It is recorded once, as the order is placed, and never for an order of the
shop's own pages.

- Shop › Orders has a Source column (among the columns to show) and a Source filter, by platform or "Any AI
  agent"; both appear once the shop has such an order. `GET /orders?source=agent` or
  `?source=agent:assistant.example` over the API.
- The order's screen says "Prepared by an AI agent: assistant.example".
- The orders export has a Source column, and add-ons read it as `OrderSummary::$source` (API 35).
- Shop › Reports › Sales splits the paid orders of the period between the shop's checkout and each agent's
  platform ("Where orders came from"), once an agent sold in it; `sources` in `GET /reports/sales`. Orders counted
  before this was built say so after the reports are built again (`wp orillacart reports rebuild`).
- Extension scripts read it as the order map's `source` and hear `on agent_checkout_completed` (language 3).
- Shop › Integrations shows, under the agents' switch, what each platform's agents did in the last 30 days:
  checkouts started, opened by the buyer (the link the agent handed them), ordered and abandoned, with the paid
  orders and sales the report counts for it to staff who may see the reports (`activity.sales`, null for the
  others, PLAN 1152); and the last 20 errors agents were answered (platform, what it
  tried, the error's code and words), so you see what stops agents buying: a product that cannot be ordered, a
  missing signature, a profile the shop could not read. Each platform's row says the last day it came.
  `activity` in `GET /agent-commerce`. The counts are kept
  by day and platform, with nothing of a buyer in them, for 400 days; what a session still lacks (the buyer's
  email) is its state and no error, and the same error from the same platform is listed once in ten minutes.
  An error is listed under a platform only when a signature proved the request is that platform's: an unsigned
  request may name any profile, so what such a caller met is listed as "An agent that did not sign its request",
  once a minute at most, and only the last 3 of those are kept, so they never push the proven ones off.
- Home shows how many of the last seven days' orders came through agents, once there is one; test orders are not
  counted.
- The host is the profile's, as the agent named it in `UCP-Agent`: it is proven only when the request was signed
  (see Signed requests). Ask for signatures if the figure must not be claimed by another.

## Which platforms may buy

Shop › Integrations, "Platforms whose agents may buy": any (as it starts), only the ones you name, or any but the
ones you name. A platform is named by its profile's host, exactly (`agents.example.com`; a subdomain is another
platform), as the table of the agents' work shows it; up to 50. `platforms` (`any`, `only`, `except`) and
`platform_names` in `PUT /agent-commerce`.

- A platform turned away is answered 403 `platform_blocked` on every operation, before its profile is read, and
  is not listed among what stopped agents.
- Orders it already prepared stay as they are, but it is told no more of them; the buyer's link to the shop's checkout still opens.
- A request without a signature only names its platform. Where the choice must hold against an agent that names
  another's profile, also switch on "Only agents that sign their requests".
- "Only the ones I name" with no platform named turns every agent away.

## Signed requests

An agent may sign its requests (HTTP Message Signatures, RFC 9421, as UCP writes them), with a key its profile
publishes in the top-level `keys` (a JWK set). A signature proves which platform sent the request and that nobody
changed it on the way.

- A request that carries `Signature-Input` and `Signature` is taken only when one of its signatures holds. The
  owner chooses in Shop › Integrations whether an unsigned request is taken too (the default, as many agents do
  not sign yet) or only signed ones are ("Only agents that sign their requests").
- A signature counts when it covers the whole request: `@method`, `@authority` and `@path`; `@query` when the
  address has one; `content-digest` and `content-type` when there is a body; and `ucp-agent`, `signature-agent`
  and `idempotency-key` when the request has them. It names its key by `keyid`, the `kid` of a key in the
  profile. One that covers less, or carries an `alg` or a `tag` other than `web-bot-auth`, is passed over.
- `@authority` is the shop's own address: the host (and port, when it has one) of the REST endpoint its profile
  publishes, whatever `Host` the request names. A signature made for another shop is no good here.
- A signature says when it was made (`created`, in seconds since 1970): one without it is refused, and so is one
  made more than a minute later than the shop's clock. It holds until its `expires`, a day after `created` at
  most; one that names no `expires` holds for five minutes. Sign each request as it is sent.
- A signature of the whole request is taken once, and so is each of them when a request carries several. The shop
  keeps a digest of it until it would expire, and a copy of the request sent again, with all its signatures or
  one, is refused (`signature_invalid`, "was sent already"), whoever sends it. An ECDSA signature can be written
  in two forms (`s`, or the curve's order less `s`): both are taken, as one signature.
  So a retry, even one with the same `Idempotency-Key`, is signed anew. A key whose signatures come out the same
  for the same input (Ed25519) signs two identical requests in the same second apart only with a `nonce`.
  A Web Bot Auth signature that names only the sender is not kept: it gives nothing an unsigned request lacks.
- **Web Bot Auth.** A signature tagged `web-bot-auth` is read too: its `keyid` is the thumbprint (RFC 7638) of a
  key in the same profile, it carries `created` and `expires` a day apart at most, and it covers `@authority`
  (or `@target-uri`) and, when the request has a `Signature-Agent` field, the member that names the signer
  (`"signature-agent";key="sig1"`). The key directory that field points to is not read: the profile named in
  `UCP-Agent` is what says whose keys count. One that also covers the whole request, as above, counts as any
  other signature. One that covers only what Web Bot Auth asks says who sent the request, not what was sent, so
  the request is taken as an unsigned one is: served by default, and refused with `signature_missing` where the
  owner takes signed requests only, or for what is answered to signed requests only.
- Keys: ECDSA P-256 (ES256), P-384 (ES384), with the signature as `r` and `s` side by side, and Ed25519. The
  key's curve decides the algorithm. A key marked for encryption, or without `verify` among its `key_ops`, signs
  nothing.
- The body is checked against `Content-Digest`, which gives it in `sha-256`.
- A key id the kept profile does not have makes the shop read the profile again, at most once a minute, so a
  key the platform added is found without waiting for the hour the profile is kept.
- Refusals, in UCP's codes: `signature_missing` (401, only when the owner asks for signatures),
  `signature_invalid` (401: the request is not the one signed, the signature says not when it was made, is too
  old or expired, or none covers enough),
  `key_not_found` (401), `digest_mismatch` (400), `algorithm_unsupported` (400). Over MCP they are JSON-RPC
  errors with the same HTTP status, and a signed MCP request acts as the profile its `UCP-Agent` header names:
  one whose message names another is refused (`invalid_agent`).
- The address is read as the web server received it (`REQUEST_URI`). A proxy in front of the site that rewrites
  it makes every signature fail: have it pass it on as sent. The host is the shop's own, as above.

## The shop's own key

The shop has a signing key of its own (ES256), so an agent can check what the shop signs. Its public half is in
the shop's profile, in the top-level `keys` (a JWK set: `kid`, `kty`, `crv`, `x`, `y`, `use: sig`, `alg`); the
private half is kept sealed, as the payment providers' keys are, and never leaves the shop.

- The key is made the first time the profile is asked for while the shop sells through agents. Nothing is to be
  set up.
- `wp orillacart agents rotate` gives the shop a new key. The one before it stays in the profile for a week, so
  what was signed with it shortly before still checks. Rotate when the key may have been seen by someone else.
- A site whose salts changed can no longer open its key: the shop then makes a new one by itself and publishes
  the old one a week more. `wp orillacart doctor --fix` seals the key again with the site's current salts, as it
  does every sealed value.
- Uninstalling with the shop's data removes the keys.
- Order updates sent to the agent are signed with it (PLAN 684).

## Limits and what is kept

- Every request counts per caller: reads by GET 6 000 in 10 minutes, everything else 1 200 (an agent platform calls
  for many shoppers from few addresses). A site changes the limits with `orillacart_rate_limits`, guards
  `ucp_reads` and `ucp`.
- A session lasts six hours. Its buyer's details and address are kept sealed in `agent_checkouts`, and forgotten a
  day after it ends; the cart and any order are the shop's, as for every customer.
- WordPress's privacy tools (Tools › Export Personal Data, Erase Personal Data) find a person's sessions by the
  email the agent gave: the export lists each with its agent, name, phone and address; erasing forgets those and
  what the session last showed, and ends a session still open. Erasing a customer from an order does the same to
  the session that order completed.
- The endpoints act for no one: a session is its own cart, never the caller's cookies' or account's, so they take
  no nonce (agents call server to server) and need no account.
- Opening the `continue_url` asks first, with a button; then it gives that cart to the browser, or adds its
  items to the filled cart the browser holds, which keeps its own token. A browser that holds the cart already is not asked again. The cart's cookie is HttpOnly and set
  at the site's own path, so on a network with sites in folders of one domain (`/shop-a/`, `/shop-b/`) another
  site's scripts cannot read it. They share the site's origin, though: a script on `/shop-b/` can still send
  requests to `/shop-a/`, which carry the cookie, and read the answers. Sites in folders trust one another's
  scripts; give a shop its own subdomain or domain where they should not.
- A buyer logged in (or who logs in at checkout) makes it their account's cart, joined with what the account's cart
  held. The session follows it and completes with its order. The agent reads the session as it last saw it from the
  moment the buyer took the cart, without what the account held, and can no longer change it (`checkout_closed`).
- What a session holds is kept a day after it ends, but which items it had, by id and quantity, as long as its order:
  they say which of the order's lines the agent is told of.

## Not yet

Payment the agent completes with the buyer's proven consent (Google Pay, AP2 mandates; Stripe's delegated token
for the Agentic Commerce Protocol).
