# 17. Pages and legal

**This chapter:** the pages the law asks a shop to show, how the shop helps you keep them true, and what
checkout asks of the customer before an order.

> Nothing here is legal advice. The shop gives you the places and keeps the facts up to date. What your pages
> must say is a question for the law that applies to you, and for a lawyer.

## The legal pages

**Settings › Pages and legal › Legal pages** names the WordPress page for each:

| Page | Says | The shop |
| --- | --- | --- |
| **Terms of sale** | The contract between you and the buyer | Checkout links them, and can ask for them to be accepted |
| **Right of withdrawal** | How a consumer may cancel a purchase | Checkout links it below the order button. Required in the EU and the UK. |
| **Withdraw from contract** | The page where a consumer actually withdraws | Every page links it at its foot. Required in the EU. |
| **Shipping and payment** | Where you ship, what it costs, how customers pay | Kept up to date from your settings |
| **Legal notice** | Who sells: name, address, registration, VAT number (*Impressum*) | Kept up to date from your settings |

A draft can be chosen while it is being written. The **Open** step of the setup (Chapter 1) tells you which
are still unpublished.

Each part needs a page of its own. The settings refuse one the shop or the site uses for something else: the
products, the cart, checkout, the account or the blog. They also refuse a page that is private or asks for a
password: buyers could not read it, and its text is what the order's email carries. Given a password later, such a page
is no longer sent or linked, and the **Open** step says so. That step also stops at a page that is still the
sample page WordPress made, and at a **Withdraw from contract** page without that block on it. For any of these the
setup's **Legal** step offers to make the right page; the page chosen before stays on the site.

It also looks at the countries you sell to. A shop outside the EU that sells there is **advised** of what the law
there asks: the right of withdrawal, the page to withdraw on, and an order button that says ordering means paying.
This is advice and does not stop the shop, because the law counts for you when you turn to consumers there, not when
one happens to order. If you do not, name the countries you sell to in **Settings › General**. When you name such a
country in the setup, its **Legal** step offers the pages too.

The privacy policy is WordPress's own: WordPress's **Settings › Privacy**. The shop adds a suggested section to
WordPress's policy guide saying what it keeps (Chapter 8).

## Two kinds of pages

The five pages are not alike, and the difference saves work.

**Pages you write.** *Terms of sale* and *Right of withdrawal* are your words. The setup's **Legal** step
offers to draft them, as drafts for you to check and publish. A draft is a starting point. Read every
sentence against your own business before publishing.

**Pages that write themselves.** *Shipping and payment* and *Legal notice* hold a block each, and the block
prints what the shop knows:

- The **Shipping and payment** block shows where the shop ships and what it costs, and the ways to pay, *as
  the shop has them now*. Add a carrier or change a rate, and the page is already right.
- The **Legal notice** block shows the seller's name, address, contacts, registration and VAT number, as the
  invoices name them (Chapter 7).

You may write around the blocks. What is inside them cannot drift away from what the shop actually does,
which is the usual way a legal page becomes wrong.

## Withdrawing from a contract

EU law asks online shops to give consumers a way to withdraw from a purchase as easily as they made it. The
**Withdraw from contract** block is that way, without an account and in one step: a consumer gives the order's
number, the email they ordered with and their name, says whether they withdraw from the whole order or which items,
and presses **Confirm withdrawal**. The shop confirms it by email, with what was declared and the date and time.

- **The whole order**: a return of everything left of it is made, and the order needs your attention.
- **Some of the items**: the order needs your attention, with the customer's words for the items. The confirmation
  also brings a link where they can choose the items from the order; when they do, the return is made.
- **No order with that number and email**, or a closed one: the page does not say so, as anyone could ask it. The
  email to the customer does, and the shop gets an email too, so you can look for the order.

A customer who is logged in chooses one of their orders and then its items. Every item is chosen at first; one set to
0 stays, and at least one must be left.

Whoever knows an order's number and email can declare a withdrawal from it. So the confirmation, which goes to the
order's own email, has a link where the customer says whether it was them. The return on the order's page shows:

- **Not confirmed by email**: they did not answer. The withdrawal counts all the same, and you may not refuse it for
  that alone; check with the customer before you stop a shipment or refund.
- **The customer confirmed it by email**.
- **The customer says they did not send it**: the order needs your attention. Ask them before you act on it.

Nothing is refunded, refused or stopped by itself. A withdrawal by a logged-in customer, or one whose items were
chosen through the link, needs no confirming.

Keep this page published and chosen in the settings. Every page of the site then links it at its foot.

Withdrawal is the law's minimum for consumers. **Returns** (Chapter 6) are your own policy on top of it: how
long you take goods back, and from whom.

## At checkout

**At checkout**, on the same screen:

- **Checkout asks customers to accept the terms of sale.** A box the customer must tick, linked to the terms.
- **Buyers of downloads agree to lose the right to withdraw once they start one.** A box, shown only when the cart
  has a product that is not shipped and has files. The tick holds for the downloads it was given for:
  recalculating the total or removing one of them keeps it, and a download added later asks the customer again.
  See *Downloads* below.
- **The order button says**: *Place order*, *Buy now*, or *Order with obligation to pay*.

The button is not a matter of taste. In the EU the button must say that ordering means paying. Choose **Buy
now** or **Order with obligation to pay** if you sell to consumers there.

### Downloads

In the EU, the UK and Norway a consumer may withdraw from a download for 14 days, even after downloading it, unless
they asked to get it at once **and** accepted that they lose the right, and you confirmed that to them. With the box
on, the shop does all three: checkout asks, the order keeps the answer, and the email that confirms the order says it.
The setup turns it on for a shop in such a country, or one that names such a country to sell to.

On the order's page, each item in a withdrawal shows its total downloads to date. The advice uses the time the
customer declared the withdrawal, even if the shop processed it or the customer named the items later.

- If the first download was **after the declaration**, it does not change the advice for that withdrawal.
- If the customer agreed and started a download **before the declaration**, the shop flags that item. Check each
  item separately when deciding what to refund.
- If the shop cannot tell which came first, check the timing before deciding. This can happen when both events
  fall in the same second or the file was already downloaded before the shop began recording the first start.
- A download without agreement, or a file that comes with physical goods such as a book, leaves the right intact.

The shop leaves the refund decision to staff. Recording a withdrawal alone keeps the download links active.

## Prices and the law

Three settings elsewhere exist because of consumer law:

| Setting | Where | Why |
| --- | --- | --- |
| **Show the lowest price of the last 30 days on sales** | **Settings › General › Selling** | The EU's Omnibus directive asks it of shops that announce a price reduction |
| **Publish a product only once its maker is named** | **Settings › General › Selling** | The EU asks every offer to show who made the product (Chapter 3) |
| **Text after prices**, such as *incl. VAT* | **Settings › Tax** | Consumers must see whether tax is included |
| Verified buyers on reviews | **Settings › Storefront › Reviews** | Shops must say whether reviews come from real buyers |

## Changes by the assistant

If you let an AI assistant work on the shop (Chapter 19), it may draft and change these pages. Publishing one,
changing a published one, or taking one down **asks you first**, under its own tick, and shows you the page
and its text. A page your customers rely on does not change without a person reading it.

## Good practice

- **Publish all five before opening**, and the privacy policy.
- **Use the blocks for facts.** Never type your shipping prices into a legal page by hand.
- **Reread your terms when you change how you sell**: a new country, a new way to pay, returns, gift cards.
- **Have a lawyer read the pages once.** It costs less than the first dispute.
- **Keep the date of the last change on the terms**, and keep old versions. A customer's contract is the one
  that was published when they ordered.

Next: Chapter 18, *Several currencies and languages*.
