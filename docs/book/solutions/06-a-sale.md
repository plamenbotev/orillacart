# Solution 6. A sale

**The need:** lower prices for a time, show shoppers what they save, end on the day you said, and stay within
what the law asks of a shop that announces a reduction.

## The ways

| Way | The shopper sees | Best for |
| --- | --- | --- |
| **A sale price on the product** | The old price struck through and the new one, everywhere | Chosen products, each with its own new price |
| **A price rule** | The lower price as the product's price | A whole category or brand by a percentage; a sale for a group |
| **An automatic discount** | The ordinary price, and the saving in the cart | "20 % off everything over 100", "3 for 2" |
| **A coupon** | The ordinary price, until they type the code | A sale for some people: subscribers, returning customers |

## What we recommend

Choose by what you want the shopper to *see*.

- **Want the struck-through price on the product? Use sale prices.** It is the strongest signal, and the only
  one that shows on the product itself as a reduction.
- **Reducing a hundred products by the same percentage? Use a price rule** with a start and an end. One rule
  to make and to remove, and no product is forgotten on the last day.
- **The offer is about the cart, not the product? Use an automatic discount.**
- **The offer is for some people? Use a coupon.**

## Steps: sale prices

**For a few products**, on each: **Product data › Price and tax › Sale price**, with **Sale starts** and **Sale
ends**.

**For many**, with a file (Manual, Chapter 5):

1. **Products › Import and export › Export products.**
2. Keep the columns `sku`, `sale_price`, `sale_from`, `sale_until`. Fill them in for the products on sale;
   delete the other rows.
3. Import. Read what the shop says it will change (*SKU, Sale price, Sale from, Sale until*), then start.

The sale begins and ends by itself. You do not need to be awake at midnight.

Find what is on sale at any time: **Products**, filter **What is shown › On sale now**.

## Steps: a price rule

**Products › Price rules › Add a rule**: a name, **Percentage off**, the categories or brands, **Starts** and
**Ends**. Leave **Who gets it** empty for everyone.

Decide two switches on purpose:

- **Also for items on sale**: off, unless the rule should lower prices that are already reduced.
- **Discount codes and automatic discounts still apply on top**: off, if the sale is your best offer.

## The law on announcing a reduction

In the EU, a shop that announces a price reduction must show the **lowest price of the last 30 days** before
it. The rule exists to stop prices being raised shortly before a "sale".

**Settings › General › Selling › Show the lowest price of the last 30 days on sales.** Switch it on, and the
shop shows that price next to sale prices. It keeps each product's prices *from the day you switch it on*, so
switch it on at least 30 days before your first sale.

Other countries have their own rules about "was" prices. Ask before your first campaign.

## Telling shoppers

- **Store notice** (**Settings › Storefront**): a line over every page, with a link to the sale.
- **Product promotions** block: says on the product what applies to it, in words.
- **Promotion progress** block: in the cart, what is still needed for an offer.
- **Featured** products and a category for the sale give you something to link to.

## Check it works

- The day before: the ordinary price.
- During: the sale price on the product page, in lists, in the cart and on the order.
- With a coupon you did not mean to combine: refused, or without effect.
- The day after: the ordinary price again, without you touching anything.

Use test orders for the "during" check (Solution 2), and set the dates a day early on one product to see the
start and end happen.

## Afterwards

**Reports › Products**, for the sale's days against the same days a year before, ranked by net sales. A sale
worked if it sold more *and* earned more. Selling more at a loss is the usual way a sale goes wrong.

## Good practice

- **Always set an end date.**
- **One mechanism per sale.** Sale prices *and* a rule *and* a coupon on the same products give prices nobody
  planned.
- **Do not run sales back to back.** With the 30-day price shown, a permanent sale shows that it is one.
