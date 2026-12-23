# 76 · Buyers link their account to an agent

Status: built (2026-12-15). PLAN items 679 (this page), 680–682. The protocol is UCP
2026-08-25, `dev.ucp.common.identity_linking`; the guide it will change is `docs/shoppers-agents.md`.

An agent shops for a person without knowing who they are at the shop (design 75): visitor prices, no saved
address, and only the orders its own sessions placed. A buyer who links their account lets one platform's agents
act as them: their prices, their addresses, their orders. That hands a third party what the account holds, so the
buyer says yes on the shop's own page, to a platform the owner allowed, for named things, and takes it back when
they like.

## Decisions

**Its own grants, not the manager's keys.** The OAuth server of design 49 gives an assistant an API key under a
shop manager's name, on a screen in wp-admin, for the manager's MCP endpoint. None of that fits a customer. A
link is a record of its own: the customer, the platform, the scopes, and the one pair of tokens it has now. It
lives with the agents' code. Nothing a link's token opens is reachable with a manager's token, or the other way
round: the tokens are written differently (`ual_…`, `url_…`) and looked up in different tables.

**Off until the owner says, and only for platforms the owner names.** Shop › Integrations gets "Buyers may link
their account", off by default, with the list of platforms (hosts) that may ask. An allow-list: anyone can
publish a client, and a consent page on the shop's own address asking a customer to "allow" an unknown site is
what phishing looks like. A platform is its client's address: the client is named by a client ID metadata
document (`https://platform.example/…`), fetched as design 49 fetches them, and its host must be on the list.
There is no self-registration for customer links.

**The buyer says yes on a storefront page, logged in.** The authorization endpoint is a page of the shop's
theme. A visitor is sent to log in first and comes back. It names the platform by its host (the name a client
gives itself is shown smaller, as a claim), says in plain words what it may do, each scope a line, and has Allow
and Not now, posted with a nonce. Staff accounts cannot link: an agent acting as a shop manager is design 49's
business, with its own yes.

**Scopes, in the protocol's names.**

| Scope | The agent may |
| --- | --- |
| `dev.ucp.shopping.cart:manage`, `dev.ucp.shopping.checkout:manage` | prepare carts and checkouts as the buyer: their prices and saved addresses |
| `dev.ucp.shopping.order:read` | read the buyer's orders, whoever prepared them |

`order:manage` (cancelling, returns) is not offered: those have consequences the buyer decides at the shop. The
profile's `config.scopes` lists the three. An operation is never refused for lacking a link: without a token an
agent works as today.

**OAuth, as the protocol asks.** Authorization code with PKCE S256 only; exact redirect addresses (a loopback's
port aside); `iss` in every answer of the authorization page; public clients (`none`), never a secret. Access
tokens last an hour, refresh tokens thirty days and are used once: the one replaced, shown again, ends the link.
Tokens are random, kept hashed, good at the shop's UCP endpoints only. Revocation (RFC 7009) of either token
ends the link at once, as a link has one pair. Metadata at `/.well-known/oauth-authorization-server` and
`/.well-known/oauth-protected-resource`, beside `/.well-known/ucp`, with `scopes_supported`,
`code_challenge_methods_supported` and `authorization_response_iss_parameter_supported`. No identity providers
(`providers`) and no token exchange: the shop is its own sign-in.

**A linked request.** `Authorization: Bearer` on a UCP request, REST or MCP. A token that is wrong or ran out is
401 `identity_required` with `WWW-Authenticate: Bearer realm="<issuer>", error="invalid_token"`; one without the
scope an operation of a linked session needs is 403 `insufficient_scope` naming the whole set. With a good token:

- a cart or checkout it creates is the customer's session: priced with their groups and tax exemption, answered
  with their saved addresses as destinations and their contact as the buyer. It stays a cart of its own, apart
  from the cart the customer has open on the site, until they open the agent's link;
- only the same link changes or reads that session afterwards; the id alone no longer does;
- its `continue_url` hands it to that customer, logged in: anyone else is sent to log in first, and what the session
  knows of the customer fills nobody else's checkout (PLAN 1331);
- `get_order` answers the customer's own orders, with `order:read`.

What the account holds beyond that (store credit, gift cards, downloads) is not shown to an agent.

**Taking it back.** The customer's account page lists the platforms they linked, when each last acted, and
unlinks one (PLAN 682). A link also ends when the customer changes their password, is erased under a privacy
request or deleted, when the owner takes the platform off the list or switches linking off, and when it is not
used for thirty days.

An account's password or its deletion is the network's, while links and codes are each site's. So ending an
account's links also keeps the moment with the account (`LinkedAccounts`, in the user's metadata, which a network's
sites share): a code, a refresh token or an access token given up to that second holds nowhere (PLAN 1331), and
nothing holds for an account that is gone.

## What is left out

Identity providers and token exchange; `order:manage`; per-scope policies (`min_acr`, `require_mfa`); security
event feeds (RISC). Paying with what the account holds waits for design 685.

## As built

- The sign-in is `AgentLinks`, the links the table `agent_links`; codes are kept apart from the manager's
  (`LinkCodes`). The consent page is `AgentLinkConsent`, at `/?orillacart_agent_link=1`.
- A session is linked when it is made (`AgentCheckout::$linkId`, `$customerId`), not later.
- The session's cart stays a visitor's cart that is read as the customer: reading prices it for them and joins
  nothing; changes are made as the visitor, so nothing is merged into the customer's own cart. An emptied cart is
  read as a visitor's, as the account's own cart would otherwise show through.
- `get_order` with a buyer's token needs no signature: the token is the proof. Without a signature the profile a
  request names is not proven, so only the buyer's orders are answered, not that profile's sessions'.
- An idempotency key is the link's too: an answer made for a linked buyer is not repeated to a request without
  the token.
- The catalogue is priced for the linked buyer too (PLAN 1020), when the link may gather a cart or a checkout; a
  link that only reads orders is shown what a visitor is. The price filter reads the prices every visitor sees.
