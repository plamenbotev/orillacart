# 77 · Agents that pay

Status: proposed (2026-12-17), not built, and **not now** (the owner, 2026-12-24): agents do not pay at all until
OrillaCart has a userbase and a community. The buyer pays on the shop's checkout, always. PLAN item 685 (this page); it decides how 686–690 are built. The
protocol is UCP 2026-08-25: payment handlers, `complete_checkout`, and `dev.ucp.common.payment.ap2_mandate`. The
parts to build are in [design 75](75-shoppers-agents.md), "Later".

Today an agent prepares the order and the buyer pays on the shop's checkout (design 75). "Order it for me" in one
sentence needs the agent to hand the shop a payment the buyer approved somewhere else. That moves money on a
third party's request, so this page says what the shop takes as the buyer's yes, and what it does when it has
none.

## Decisions

**Two kinds of yes, and nothing else.** UCP says a checkout is finished by the buyer in a trusted screen unless
AP2 mandates are in use. So the shop accepts:

1. *A wallet's token from a platform the owner named.* The buyer approved the payment in the wallet's own sheet
   (Google Pay), shown by the platform. The shop cannot check that sheet: it trusts the platform. So the platform
   must be on the owner's list for paying, and the request must be signed with a key of that platform's profile
   (RFC 9421, PLAN 673). An unsigned completion, or one from a platform not on the list, gets the answer it gets
   today: the buyer pays on the shop's checkout.
2. *An AP2 mandate the shop verifies* (PLAN 689). The buyer's yes is in the mandate, over the very checkout the
   shop signed. With a valid mandate the platform's place on the list still holds: the list says whose agents
   may pay here at all.

An agent's word ("the buyer agreed") is never one of them.

**An allow-list of platforms, off by default.** Shop › Integrations gets "Agents may pay", off, with the platforms
(hosts) that may, as "Buyers may link their account" has (design 76). Beside it, what it risks, in plain words:
a platform on the list can charge a buyer's wallet for an order here without the buyer visiting the shop.

**Each way of paying is its own switch.** A payment method that can take an agent's payment shows "Also from
agents" in its settings, off by default. The profile's `payment_handlers` and each checkout answer list only the
handlers of methods switched on, that the shop's own rules offer for this cart (country, currency, amount: the
same code as the checkout's list of methods), and only to a platform on the list. `complete_checkout` takes an
instrument only of a handler that answer listed.

**The shop charges what it last told the agent.** Each answer about a session records the total and currency it
gave. Completion is refused, as `incomplete` with a message to read the checkout again, when the cart now prices
differently (a price changed, a coupon ran out, stock fell). With AP2 the mandate's embedded checkout is compared
instead: id, lines and totals. Nothing is charged for an amount the buyer did not see.

**An owner's limit sends the buyer to the shop.** "Largest order an agent may pay" is a setting (empty for none;
the wizard suggests one). Above it the session is `requires_escalation` with its `continue_url`, as today.

**The order is the shop's order.** Completion places it through the same code as the shop's checkout, with the
session's cart, buyer and address: the same stock, rules, limits on unpaid orders, emails and invoice. The order
records that an agent placed and paid it, and for which platform (the order's source already says so). The
shop's terms were shown by the platform from the checkout's `links`; the order notes that, not a tick the buyer
never made here.

**One order per session, one open payment per order.** The order is placed, then charged. Completion runs under
the session's lock; a second request at the same moment waits and gets the first one's answer. The idempotency
key holds as now. Then:

- *Paid*: the session is `completed` with the order.
- *The bank asks for the buyer* (3-D Secure): `requires_escalation`, with a `continue_url` to the order's own
  payment page on the shop, where the buyer passes the challenge. No second order.
- *Declined*: the order stays, unpaid, for its payment window. The session answers `payment_failed` as a
  recoverable message, and the agent may complete again with another instrument and a new key: that pays the
  same order (PLAN 1007 keeps one payment open). The `continue_url` lets the buyer pay it themselves. Unpaid at
  the window's end, it is cancelled and its stock returns, as any order.
- *No answer from the gateway*: `complete_in_progress`; the gateway's notification or the shop's own check
  settles it, as for a browser's payment.

UCP's in-place challenge (`three_ds_challenge`) is left for later: the shop's page does the same with nothing new.

**The credential passes through.** It is read into the type that hides itself (`SecretText`), handed to the
gateway once, and never stored, logged, echoed, kept with the idempotency answer, or written to the change log
or a debugging record. The idempotency store keeps a digest of the body, as now.

**A gateway says it can.** Payment gains one interface a gateway may implement: what handler it advertises (id,
version, config, instruments) and how it charges an instrument for an order's payment, answering paid, asks for
the buyer (with where), declined (with words for the buyer), or unknown yet. Stripe implements it for Google Pay
(PLAN 688): the wallet's token becomes a payment confirmed on the shop's Stripe account, with the order's number
as on every Stripe payment, and the buyer's address and device signals (`dev.ucp.buyer_ip`, `user_agent`, each
checked for its shape) given to Stripe's fraud screening. Add-ons' gateways can implement it through the
extension API later (690), which changes by adding only.

**Refunds, disputes, shipments** reach the agent as they do now: the order capability and its webhooks (683, 684).

**Test data.** A test customer's session makes a test order, which no gateway is asked to charge. A gateway
on test keys advertises its handler as `sandbox`.

## Build order

1. 686 and 687 together, with a gateway in the tests' fixtures: the list of platforms, the switches, handlers in
   the profile and the answers, completion in all four outcomes, two completions at once, the credential absent
   from every log and store.
2. 688, Google Pay through Stripe: the first handler an owner can switch on. Until it exists, 686 and 687 give an
   owner nothing to use.
3. 689, AP2 mandates.

## Open

- 688's end-to-end test needs a Stripe test key on the test site, and the shape of the Google Pay token Stripe
  takes checked against Stripe's test mode. UCP's own page for the Google Pay handler could not be read (its
  address answered 404 on 2026-12-17); only the examples in the checkout pages were.
- Whether a linked buyer's saved cards are offered (UCP allows it). Not here.
