# Solution 5. Trade customers

**The need:** some customers are businesses that buy regularly. They should see their own prices, be taxed
correctly, and pay the way businesses pay.

## The parts

Trade selling is not one feature. It is four decisions, and the shop has a tool for each.

| Decision | Tool | Manual |
| --- | --- | --- |
| Who is a trade customer? | A **customer group** | Chapter 8 |
| What do they pay? | A **price rule** for the group | Chapter 9 |
| How are they taxed? | **VAT numbers**, **tax exemptions**, how prices are shown | Chapter 14 |
| How do they pay? | Payment methods; on account, with an extension | Chapter 12 |

## The ways to price

| Way | Trade customers see | Use when |
| --- | --- | --- |
| A coupon code given to trade customers | The public price, and a discount at checkout | Never as the main way. Codes leak, and the customer never sees "their" price. |
| **A price rule for a group** | Their own price, on every product page, in search, in the cart | Almost always |
| A second shop for trade | A different catalogue | The trade range truly differs from the public one |

**We recommend a group with a price rule.** The customer logs in and the shop is priced for them. Nothing to
remember, nothing to type.

## Steps

### 1. The group

**Customers › Accounts and groups › Customer groups**: add *Trade*. Put each trade customer into it from
their details.

Decide how a business becomes a trade customer. The simplest honest way: they register an account, write to
you, and you put them in the group after checking who they are.

### 2. The prices

**Products › Price rules › Add a rule**:

- **Name**: *Trade*.
- **Prices**: from 1 item, **Percentage off**, 20. Add steps for quantity: from 10, 25; from 50, 30.
- **Who gets it**: the group *Trade*.
- **What it prices**: empty for the whole catalogue, or the categories you sell to trade.
- **Discount codes and automatic discounts still apply on top**: **off**. A trade price is already your best
  price, and public campaigns should not lower it further.
- **Also for items on sale**: your choice. Off means a trade customer pays the lower of the sale price and
  nothing more; on means the rule lowers the sale price too.

For a product with a fixed trade price, make a second rule for that product with **Price** instead of a
percentage. Where several rules hold, the customer gets the lowest price.

### 3. Tax

- **Settings › Tax › Ask businesses for their VAT or tax number.** In the EU, a business in another member
  state with a number the EU's service confirms buys without VAT (the reverse charge).
- **A reseller or exempt body** elsewhere: record their certificate on the customer under **Tax
  exemptions**, or let them send it (**Customers send their tax exemption certificates**).
- **Showing prices.** Businesses think in prices without tax, consumers with. One shop has one setting for
  this (**Prices in the shop**). If you serve both, show prices as your main audience expects and use **Text
  after prices** to show the other as well: *{price_excluding_tax} excl. VAT*.

### 4. Paying

- **Bank transfer** suits most trade customers at once: the order waits on hold, they pay your invoice, you
  mark it paid. Set **Cancel unpaid orders after (days)** generously, or empty, for a shop that sells mostly
  this way.
- **Billing countries** on a method can keep it to where you offer it.
- **Paying on account** (order now, pay within 30 days, with a credit limit) is not built in. It is exactly
  the kind of thing an extension adds: a payment method of its own, a limit per customer, a list of what is
  overdue, reminders. Part III teaches every piece it needs.

### 5. What only trade customers should see or answer

- **A purchase order number**: a checkout form with one text question (Chapter 16).
- **A minimum order**: **Settings › General › Minimum order** is for everyone. A minimum for trade only is a
  small cart rule in an extension (Part III, Lesson 8).
- **Hidden prices for the public**: **Settings › General › Hide prices; shoppers ask for them**, with single
  products set to *Always show it*. This suits a trade-only catalogue more than a mixed shop.

## Check it works

- Logged out: the public price.
- Logged in as a customer in *Trade*: the trade price on the product, in the list and in the cart.
- Twelve pieces in the cart: the step for 10.
- A public coupon code: refused on the trade price, or without effect.
- An EU business with a valid VAT number in another country: no VAT, and the invoice says why.

## Good practice

- **Check who you let into the group.** A trade price given to anyone who asks is a public price.
- **Review the group yearly.** Businesses close, buyers leave.
- **Tell trade customers what to expect**: a page that says how to register, what the terms are, and how they
  pay.
