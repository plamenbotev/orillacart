# 75 · Shoppers' agents: the Universal Commerce Protocol

The first phase (2026-11-13, PLAN 658–665) covered the catalogue and checkout. The
[completed work](../plan-done.md) also records the handover that keeps the browser's cart, signatures, carts,
account linking, orders and their webhooks, extensions and the owner's figures (666–684, 693, 695, 696).

## What works today

- **Cart and checkout.** Once the owner enables shoppers' agents, an agent can find products,
  [gather a cart](../shoppers-agents.md#a-cart-before-a-checkout) and start checkout with its `cart_id`
  (PLAN 676). The buyer follows `continue_url`, reviews the order and pays at the shop's checkout.
- **Orders.** The platform can send a signed `get_order` request to see the items from its session (683).
  To receive [signed updates](../shoppers-agents.md#the-agent-is-told-when-the-order-changes)
  as well, it supplies `config.webhook_url` in the order capability of its profile (684).
- **Account linking** (680–681) is off by default. The owner enables it separately and lists the platforms
  that may ask. The buyer decides which access to grant. A linked agent can use the buyer's prices and saved
  address or read their orders within that grant ([design 76](76-buyers-link-their-account.md)).
- **Proposals.** The owner deferred payment by agents (685–690) on 2026-12-24. Letting extensions add
  capabilities (694) still needs design approval. See [Later](#later) and the [open plan](../../PLAN.md).

## Background

A manager's agent works the shop through its MCP server (design 49), and can extend it (design 56). A shopper's
agent could not: it read the storefront's HTML. Agents that shop for people (Google's, and any agent that speaks
the protocol) now look for a shop's `/.well-known/ucp` and prepare orders through its endpoints. Two protocols are in use:
OpenAI and Stripe's Agentic Commerce Protocol, whose ChatGPT checkout was retired in March 2026 and whose payment
step is Stripe's delegated token, and the Universal Commerce Protocol (UCP, Google with Shopify and retailers,
release 2026-08-25), which covers catalogue, cart, checkout, identity and orders over REST and MCP, and lets a shop
without delegated payments hand the buyer over to its own checkout. The shop speaks UCP.

## Decisions

**UCP 2026-08-25, as a business.** `/.well-known/ucp` publishes the shop's signing keys and the
`dev.ucp.shopping` service over REST (`/wp-json/orillacart/v1/ucp`) and MCP (`/wp-json/orillacart/v1/ucp/mcp`).
The profile lists `dev.ucp.shopping.catalog.search`, `…catalog.lookup`, `…cart`, `…checkout`, `…fulfillment`
and `…order`. It adds `dev.ucp.common.identity_linking` only when [account linking](../shoppers-agents.md#buyers-link-their-account)
is enabled and the site can issue tokens. The payment handler list is empty. The profile is served with
`Cache-Control: public, max-age=300` and an ETag. While the integration is off in Shop › Integrations ›
Shoppers' AI agents, the profile and endpoints answer 404.

**The agent's profile is fetched, safely, and capabilities intersected.** Every request names the agent's
profile (`UCP-Agent: profile="https://…"`, or `meta["ucp-agent"].profile` over MCP). The shop fetches it with
WordPress's safe HTTP (no private or special-use addresses), at most 128 KiB, keeps it an hour, and answers with
the capabilities both sides have, at the highest version both name. An unreachable profile is 424
`profile_unreachable`, a malformed one 422 `profile_malformed`, no common version 422 `version_unsupported`.

**The catalogue is the shop's listing.** `search_catalog` (REST `POST /catalog/search`) is `ShopListing`'s search,
as `shop.catalog.list` (design 74): words, categories, price in minor units, a cursor, pages of up to 24; only what
shoppers may find, priced for a visitor or for a linked buyer with cart or checkout access.
`lookup_catalog` (`POST /catalog/lookup`) reads products and
variants by id. Products carry UCP's shape: `price_range` and `list_price_range` in minor units, `variants` (the
first the featured one, the simple product its own variant), `media`, `options`, `url`, `availability`. A
variant's id is what checkout takes: `prod_12` for a simple product, `prod_12_var_34` for a variation.

**A checkout session is one of the shop's carts.** Creating one makes a cart the shop prices, with every rule,
coupon, line type, stock check and shipping quote its own checkout has (`CartService`, `CheckoutService::summary`),
and a session row (`agent_checkouts`): the cart, the buyer, the address, the shipping option chosen, the status,
the agent's profile, an expiry six hours on. Update (`PUT`, the whole resource) sets the lines, buyer and
fulfilment. Totals, line totals and fulfilment options are the summary's, in minor units; what cannot be ordered is
a message with UCP's codes (`out_of_stock`, `item_unavailable`, `quantity_adjusted`, `field_required`), never an
order changed silently.

**Payment is handed to the buyer, at the shop's checkout.** With no delegated payment (no handler is declared), a
session with everything set is `requires_escalation`, with a `requires_buyer_input` message and a `continue_url`:
a link, signed and for this session alone, that gives the cart to the buyer's browser, fills the checkout with the
buyer and the address the agent gave, and opens it. The buyer reviews and pays as any customer does: the shop's
terms, its payment methods, 3-D Secure, its confirmation email. The order is the shop's own; the session becomes
`completed` with `order { id, permalink_url }` when that cart is ordered. `complete_checkout` answers the
escalation again rather than placing anything: an agent never pays for a person here.

**The link and the session are two secrets.** The link travels through a chat, a mail or a browser's history, and
the session's id opens the buyer's details at the endpoints. So the link carries a random id of its own
(`AgentCheckout::handoverId()`), good for taking the cart and nothing else (PLAN 1331). The session's id opens it
only to requests that name the profile that made it, and, where the request that made it was signed whole, only to
requests signed the same way: an agent that signs has a session nobody else opens, one that does not has what its id
is worth. Once a session is over an unsigned request is told its state without the buyer and the address.

**Once handed over, the cart is the buyer's.** From the moment the buyer took the cart (`handedAt`) the agent reads
the session as it last saw it and changes nothing (PLAN 1331): what a person adds in the shop is theirs, and a cart
must not change under them while they pay. The price is that an agent cannot correct a session the buyer has open: it
makes another.

**An order is the agent's for what the agent put in it.** An order completes the session when the session is still
open and at least one of the items it held is in the order: with none, the buyer used the cart for something else,
and an order placed after its time ran out is nobody's sale either. Asking for all the items would lose the sale of
a buyer who took one lamp of two. Of the order the agent reads, and is sent, the lines of its session's items, by
product and variation, with what they come to; the rest is the buyer's own shopping. Lines are matched by item and
not by their place, which an edit of the order moves, and a line the buyer raised the quantity of is told as it is.
Shipping and fees are the whole order's and cannot be split honestly, so a part of an order is totalled without them
and says so in a message; an order of nothing but the session's items is told whole. The whole is also told to the
buyer's own link when they allowed `order:read` (design 76).

**A buyer who logs in takes the session along.** Logged in when they open the link (or logging in at checkout), the
buyer's cart becomes their account's, as every visitor's does: joined into the cart their account held, under a new
token (`CartClaimed`). The session follows that cart, and its order completes it. The account's cart may hold what
the buyer put in it themselves, so from then on the agent sees the session as it last saw it, waiting for the
buyer, and changes to it are refused (`checkout_closed`); cancelling ends the session and leaves the cart theirs.
The link then opens their checkout, which starts with the agent's address when the account has none.

**Retries are safe.** `Idempotency-Key` (REST) or `meta["idempotency-key"]` (MCP) is required on what changes a
session; the shop keeps each answer a day, gives it back for the same key and body, and answers 409 for the same
key with another body. `Request-Id` is echoed.

**Held as the shop's other public writes are.** Agents call the public endpoints server to server without a
WordPress nonce. The session has a cart of its own until handover. A buyer's token lets the agent act for
that buyer within the granted scopes. The `ucp` guard allows each caller 1 200 changes in 10 minutes, as a
platform calls for many shoppers from few addresses. GET requests have a separate limit of 6 000 in 10 minutes,
as an agent asks again while its buyer pays. Both limits apply before anything is read or kept. A request
about a missing session keeps nothing (PLAN 1331). A session's buyer and address are sealed, and forgotten
a day after it ends. An agent's cart sends no cart reminder: the buyer asked for none.

## What every phase keeps

1. **The shop decides, the agent asks.** Prices, taxes, stock, rules and shipping are the shop's own code paths
   (`CartService`, `CheckoutService`), never a second implementation for agents.
2. **The buyer consents, provably.** The buyer pays at the shop's checkout. The deferred proposal (685–690)
   would require proof of the buyer's consent. An agent's word is never consent.
3. **Act for no one by default.** An unauthenticated agent request reaches only what a visitor could, and its
   own sessions. A buyer's account needs identity linking ([design 76](76-buyers-link-their-account.md)).
4. **Off until the owner says.** Account linking has its own switch. The deferred payment design would give
   each handler its own switch too.
5. **The spec's words.** Codes, statuses and field names are UCP's; where the shop adds meaning it uses UCP's
   extension mechanism, not new fields.

## Later

PLAN items, with what each is.

**Agents that pay: not now** (the owner, 2026-12-24). They do not pay at all until OrillaCart has a userbase and a
community: the secure choice. The profile offers no payment handler, and completing a session answers with the shop's own
checkout. The following items describe the deferred design.

- **685** **Design.** Proposed in [design 77](77-agents-that-pay.md), put off by the owner. What the shop accepts as the buyer's consent (an AP2 mandate it verifies, a wallet's token the buyer approved in the wallet), what it never does without (the shop's terms accepted, the exact total), limits (an order total above the owner's limit escalates to the buyer), 3-D Secure and other challenges (escalation with `continue_url`, the session resumed), fraud signals (`dev.ucp.buyer_ip`, `user_agent`) to the gateway, and how a refund or a dispute reaches the agent 
- **686** **Payment handlers in the profile.** The `payment_handlers` registry from the gateways the owner switched on for agents, filtered by the cart (currency, country, amount), each with its id, version and config; `complete_checkout` takes an instrument only of an advertised handler
- **687** **Placing the order from the session.** `complete_checkout` with a valid instrument: `complete_in_progress`, `CheckoutService::placeOrder` with the session's cart, buyer and address (as the shop's checkout places one, with its terms and emails), the credential passed to the gateway and never echoed or logged; `completed` with the order, or `requires_escalation` when the gateway asks for the buyer (3-D Secure), or a recoverable message when it declines
- **688** **Google Pay** (`com.google.pay`) through the shop's Stripe gateway: the handler's config (gateway `stripe`, the publishable key, the merchant's name and country), the token confirmed as a Stripe PaymentMethod
- **689** **AP2 mandates** (`dev.ucp.common.payment.ap2_mandate`): the mandate verified against the agent's keys, its amount, currency, merchant and expiry checked against the session before anything is charged
- **690** **More handlers** as gateways offer agent tokens: PayPal's, and Shop Pay's where it opens to other merchants

**The other protocol (ACP): only if a platform needs it.** OpenAI and Stripe's Agentic Commerce Protocol (spec 2026-04-17): its checkout sessions, product feed and Stripe's
Shared Payment Token. Since March 2026 ChatGPT takes merchants' feeds and sends buyers to the merchant's checkout,
which this design already offers; the checkout API matters again only where a platform completes payment in ACP.

- **691** **The product feed** in ACP's format, pushed to the platforms the owner connects (the catalogue of 660)
- **692** **ACP's checkout endpoints** as a second binding over the same sessions (`AgentCheckouts`), with Stripe's Shared Payment Token as a handler

**Extensions and agents.** Needs a design first.

- **694** **Extensions add capabilities.** An extension declares a UCP extension of its own (`capability "dev.example.gift_wrap" { extends: checkout, schema: "…" } fn …`), listed in the profile and run in the sandbox like a route, so a shop's add-ons are agents' too
