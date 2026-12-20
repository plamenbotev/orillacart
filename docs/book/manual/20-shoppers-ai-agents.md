# 20. Shoppers' AI agents

**This chapter:** letting the AI agents that shop for people find your products and prepare orders, what they
can and cannot do, and how you see what they did.

This is the other side of Chapter 19. There, an assistant works for *you*. Here, an agent works for a
*shopper*: someone has asked theirs to "find a desk lamp under 50 and order it".

## What happens

1. The agent finds your shop and searches your catalogue.
2. It gathers a cart and prepares a checkout: items, address, shipping.
3. It hands the shopper **a link to your own checkout**.
4. The shopper opens the link, sees the prepared order, and pays.

**The buyer always pays at your checkout.** Your terms, your payment methods, your emails, as for any order.
The agent never holds a card and never places an order by itself.

The shop speaks the Universal Commerce Protocol (UCP), an open standard, so any agent that speaks it can shop
here without an arrangement between you and its maker.

## Switching it on

**Settings › Integrations › Shoppers' AI agents (UCP)**, tick **Let shoppers' agents buy here**. It is
off by default, and while it is off agents find nothing.

The card then shows the address where agents find the shop.

## What an agent can do

| It can | It cannot |
| --- | --- |
| Search and read the catalogue: products, prices, stock | See customers, orders of others, or anything of the admin |
| Gather a cart and change it | Pay |
| Prepare a checkout with an address and a shipping choice | Place an order without the buyer |
| Read the order that its checkout became | Read any other order |

An agent sees your shop as a visitor does: the prices a guest sees, the products a guest can buy.

**In the buyer's language.** An agent may say which language its buyer reads. If your shop is translated with
Polylang or WPML and has that language, the agent gets your products' names and the shop's messages in it, as a
visitor on that language's pages does. A language your shop does not have gets your shop's own. The cart keeps
the language: the link that hands it to the buyer opens your checkout page in that language too.

**What the agent cannot choose for the buyer.** Some products are ordered with a choice an agent cannot make
yet: an option that must be picked and is no variation, a bundle's parts, a text to print. The agent is told so
when it finds such a product, with the product's page, and the buyer orders it there. The same goes for the
questions your checkout asks (a gift note, a VAT number, Chapter 16): the agent is told them, so it can warn
the buyer, who answers them at your checkout.

## Which platforms may buy

**Platforms whose agents may buy**: any (as it starts), only the ones you name, or any but the ones you name.
A platform is named by the address of its profile, exactly.

**Only agents that sign their requests** goes further. Without a signature, a request only *claims* to come
from a platform. With this on, the shop serves only agents that prove it. Switch it on if you restrict
platforms and the restriction must hold, or if the figures per platform must be trustworthy.

## Buyers who link their account

A returning customer may want their agent to shop *as them*: their addresses, their prices, their orders.

**Buyers may link their account to an agent** allows it, for the platforms you list below it. It is off until
you say so.

The buyer is always in control:

- The platform sends them to a page of your shop. They log in as usual, and the page says which platform is
  asking and what it will be able to do. They press **Allow** or **Not now**.
- On their account page, under *Assistants*, they see the platforms they linked and when each last acted, and
  can unlink any.
- Changing their password unlinks all of them. So does deleting the account.

An account that manages the shop cannot be linked. A platform you take off the list loses the links it had.

## Seeing what agents did

- **Orders** have a **Source** column and filter, once the shop has an order that came through an agent. The
  order's screen says *Prepared by an AI agent*, with the platform.
- **Reports › Overview** splits the period's paid orders between your own checkout and each agent's platform.
- **Home** shows how many of the last seven days' orders came through agents.
- **Integrations**, under the switch, shows what each platform's agents did in the last 30 days: checkouts
  started, opened by the buyer, ordered and abandoned, with the sales to staff who may see the reports. A test
  order an agent's checkout became is not counted.

Below that is the most useful list: **the last errors agents were answered**. A product that cannot be
ordered, a missing signature, a profile the shop could not read. It shows what stops agents buying from you,
which you would otherwise never hear about. An error is listed under a platform only when its agent signed the
request: an unsigned one can claim any platform's name, so its errors are listed as **An agent that did not
sign its request**, a few at most.

## What is kept

A prepared checkout lasts six hours. The buyer's details in it are kept sealed and forgotten a day after it
ends. WordPress's privacy tools (Chapter 8) find and erase a person's sessions by their email.

## Getting found and chosen

An agent chooses among shops by what it can read. What helps a person helps an agent more:

- **Complete product data**: a description that says what the thing is, attributes filled in, a weight, a
  barcode (Chapter 3).
- **True stock.** An agent that prepares an order for something you do not have will not come back.
- **Clear shipping**, with delivery estimates (Chapter 13).
- **A checkout a buyer finishes in one step**: guests allowed (Chapter 8), few questions (Chapter 16).

## Good practice

- **Switch it on.** An agent's buyer pays at your checkout like anyone else; there is little to lose.
- **Read the errors list monthly.**
- **Ask for signatures before you rely on per-platform figures.**
- **Offer account linking only to platforms you have looked at.**

Next: Chapter 21, *Extensions and integrations*.
