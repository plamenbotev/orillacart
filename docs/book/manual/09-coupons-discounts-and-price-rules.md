# 9. Coupons, discounts and price rules

**This chapter:** the three ways to lower a price, what each is for, and what happens when several apply to
the same cart.

## Three tools

| Tool | Where | The shopper | Use it for |
| --- | --- | --- | --- |
| **Coupon** | **Shop › Marketing › Coupons** | types a code | A campaign, a newsletter offer, an apology |
| **Automatic discount** | **Shop › Marketing › Automatic discounts** | does nothing: it applies where it holds | "10 % off orders over 100", "free shipping over 50" |
| **Price rule** | **Products › Price rules** | sees a lower price on the product itself | Trade prices for a group, quantity prices |

The difference that matters: **a coupon and an automatic discount take something off an order. A price rule
changes what a product costs**, for some customers or from some quantity, everywhere the price is shown.

## Coupons

**Add a coupon** asks, in four parts:

**The code and what it gives**

- **Code**: what customers type. Capitals and small letters are the same.
- **Description**: shown next to the code on the cart, the receipt and the emails.
- **Discount**: one of six kinds.

| Kind | Takes off |
| --- | --- |
| **Percentage off** | A percentage, optionally **at most** an amount |
| **Amount off the order** | A fixed amount from the order |
| **Amount off each item** | A fixed amount from every piece it applies to |
| **Free shipping** | The shipping |
| **Buy X, get Y** | Items free or cheaper when others are bought |
| **Free gift** | Adds an item for nothing |

**What it applies to.** Leave everything empty for the whole order. Otherwise name **Products**,
**Categories** (a category includes its subcategories) or **Brands**, and what it is **never for**. **Not for
items on sale** keeps it off prices that are already lowered.

**When it holds.** **Starts** and **Ends**; the **smallest order (before tax)** and the **largest**; how many
**items it applies to, at least**; and **only for orders shipped to** certain countries.

**Only for these customer groups** keeps it for the customers of the groups you name, who log in to use it: a guest is
in no group, whatever email they type. An order placed with it keeps its discount when the customer leaves the group
later. When you delete the group, nobody can use the coupon until you change it.

**Limits**

- **Uses in all** and **Uses per customer**, counted by account, or by email for guests.
- **First orders only.** Checked again when the money for a failed or cancelled order comes late: if the
  customer has ordered since, the order stays closed and the payment goes back, with the reason in its history.
- **Can be used with other codes that allow it.** Two codes combine only if both say so.
- **Show to shoppers**: the promotion blocks on the storefront tell shoppers of it, with the code. Otherwise
  only those you gave the code to know it.

**Active: customers can use it** switches a coupon off without deleting it. The list shows how often each was
used against its limit, when it ends, and its status.

An add-on or an extension may make codes too, such as one for each customer. The list leaves them out, so yours are not
lost among thousands: search for the code to find one, change it or delete it.

## Automatic discounts

An automatic discount is a coupon without a code. The form is the same, with two differences:

- The **Description** is what customers see, since there is no code: *10 % off orders over 100*.
- **Show to shoppers** makes the promotion blocks tell shoppers what it gives **and what their cart still
  needs for it**: *add 12.00 more for free shipping*.

They apply wherever they hold, **before** coupon codes. **Goes with other automatic discounts that allow it**
decides whether two of them may apply together. A code a customer types always applies on top of an automatic
discount, except a code that does not combine, which is refused while the automatic discount applies.

## Price rules

**Add a rule** asks:

- **Name**: for you, such as *Wholesale* or *Buy 10, save 10 %*.
- **Prices**: **from** how many **items**, and a **Percentage off**, an **Amount off**, or a **Price**. **Add
  a price for more items** makes steps: *from 3: 10 % off; from 10: 20 % off*.
- **Who gets it**: **Customer groups** (Chapter 8). Empty means everyone, guests too.
- **What it prices**: products, categories, brands. Empty means the whole catalogue.
- **When**: **Starts**, **Ends**, and **Active**.

And three switches that decide how the rule lives with everything else:

| Switch | On | Off |
| --- | --- | --- |
| **Also for items on sale (from their sale price)** | The rule lowers a sale price further | Items on sale are left alone |
| **Discount codes and automatic discounts still apply on top** | A coupon lowers the rule's price further | The rule's price is final. Use this for a price that is already the best deal, such as a trade price. |
| **Combine with other price rules** | This rule takes its amount off the price the other rules give | When several rules apply, the lowest price wins |

## When several things apply

In the order the shop works them out:

1. **Price rules** set the item's price. Where several hold, the shopper gets the lowest price; then the rules
   that combine take their amount off it, in the order they were made.
2. **Automatic discounts** apply to the order.
3. **Coupon codes** apply on top.

And three guards:

- An item on sale is left alone by a price rule, unless the rule says it goes with sales, and by a coupon
  marked **Not for items on sale**.
- A price whose rule keeps discounts out is not lowered by coupons, **except** by a coupon marked **Also on
  prices whose price rule keeps discounts out**. That switch is for the code that must always work: a staff
  code, an apology.
- Two codes, or two automatic discounts, combine only when both allow it.

## Recipes

| You want | Make |
| --- | --- |
| 10 % for newsletter readers this month | A coupon: percentage, start and end dates, one use per customer |
| A welcome offer | A coupon: **First orders only** |
| Free shipping over 50 | An automatic discount: free shipping, smallest order 50, **Show to shoppers** |
| A thank-you for your regulars | A customer group, and a coupon or an automatic discount **only for** that group |
| Third one free | An automatic discount: **Buy X, get Y** |
| A sample with every order over 80 | An automatic discount: **Free gift**, smallest order 80 |
| Trade prices | A customer group, and a price rule for it with discounts on top switched off |
| Cheaper by the dozen | A price rule with steps, for everyone |
| An apology that works on anything | A coupon: amount off, one use, **Also on prices whose price rule keeps discounts out** |

## Good practice

- **Give every coupon an end date and a limit.** A code without either will be on a voucher site within a
  month.
- **Prefer an automatic discount with "Show to shoppers"** to a code everyone knows. The cart then tells the
  shopper how close they are, which sells more than the discount itself.
- **Use price rules for what a price *is*, coupons for what you *give*.** Trade customers should see their
  price on the product, not discover it at checkout.
- **Decide once whether discounts stack**, and set the switches to match. Surprises here cost money in one
  direction or goodwill in the other.
- **Look at Reports › Coupons** (Chapter 11) after a campaign. A coupon that was used only by customers who
  would have bought anyway was a price cut, not a promotion.

Next: Chapter 10, *Gift cards*.
