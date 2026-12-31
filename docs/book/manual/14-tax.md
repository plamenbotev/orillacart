# 14. Tax

**This chapter:** how the shop works out tax: whose rate applies, tax groups and rates, prices with or without
tax, business customers, and selling across borders.

> The shop applies the rules you give it. It cannot tell you which rules apply to your business. Settle that
> with a tax adviser, then set it up here.

## The four questions

Every tax setup answers four questions. **Settings › Tax** has one place for each.

| Question | Where |
| --- | --- |
| Whose rate applies: the customer's place, or mine? | **Tax is based on** |
| What kinds of goods do I sell? | **Tax groups** |
| What is the rate for each kind, in each place? | The **rates** of each group |
| Do my prices include the tax? | **Prices include tax** |

## Whose rate applies

**Tax is based on**:

| Choice | Charges the rate of | Typical for |
| --- | --- | --- |
| **Customer's shipping address** | where the goods go | The United States; most shops that ship |
| **Customer's billing address** | where the customer is | Digital goods |
| **Shop's address** | your own place | A shop that sells only locally |
| **Shop's address for EU customers, no tax outside the EU** | your country, for anyone in the EU | An EU shop below the EU's distance-selling threshold |
| **EU customers' own country (OSS), no tax outside the EU** | each EU customer's country | An EU shop registered for the One-Stop-Shop |

## Tax groups and rates

A **tax group** is a kind of goods for tax: *Standard rate*, *Reduced rate*, *Zero rate*. Each product
belongs to one (Chapter 3), and the **Default tax group** serves products and shipping rates that name none.
Without a default, those are not taxed.

Each group has its **rates**: a row for each place.

| Column | Says |
| --- | --- |
| **Country**, **State**, **Postcodes** | Where the rate holds. *All states*, *all postcodes* for a whole country. |
| **Rate** | The percentage |
| **Name** | What the customer and the invoice call it: *VAT*, *ДДС*, *Sales tax* |
| **Priority** | Which rate wins where several match |

**Add rate** makes one. Two shortcuts save typing:

- **Add the EU's standard rates** adds the standard rate of each EU country that has none yet. The screen
  says as of when they were known. Check them against the EU's own list before relying on them.
- **Rates as a CSV file**: **Import rates** and **Export rates**, in the columns WooCommerce uses, so a file
  exported from WooCommerce imports as it is. Every row is checked before any is saved, and **Replace the
  rates of** the group decides whether the file replaces or adds.

The setup steps (Chapter 1) make the groups and rates of your own country for you. Run them again for another
country and rates of the old one may be left in a group the new one does not have. **Review** lists them: tick
**Remove it** to take them away. Products in such a group are charged no tax until it has a rate again.

Where the customer's country decides, a country you sell to needs a rate, or its orders are charged no tax. The
setup's check names those that have none in the default tax group: for a shop in the EU the other EU countries,
for a shop elsewhere the countries you name under where you sell.

## Prices with or without tax

**Prices include tax** says how you *enter* prices. Ticked, a price of 12.00 is what the customer pays, tax
inside, as shops in the EU show them. Unticked, tax is added on top, as shops in the United States do.

With prices that include tax, every customer pays them as entered, and the tax inside is their own
country's. A customer who owes no tax, such as one abroad, pays the price less your own tax.

The receipt says how much tax is inside: *Including VAT (20%)*. So do Stripe's and PayPal's pages, as a note
rather than a line, since the tax is in the prices already.

How prices are *shown* is separate:

| Setting | Options |
| --- | --- |
| **Prices in the shop** | As they are entered, with tax, or without tax |
| **Prices in the cart and checkout** | The same three |
| **Text after prices** | Such as *incl. VAT*. `{price_including_tax}` and `{price_excluding_tax}` stand for the two prices, so you can show both. |

A trade shop enters prices without tax and shows them so; a consumer shop does the opposite. The totals and
the tax lines are the same either way.

## Shipping

**Tax shipping like the items it carries.** Ticked, the price of shipping is shared out by what the items
cost, and each share is taxed at those items' rates, as EU VAT asks: books and lamps shipped together are
taxed partly at the books' rate. Unticked, shipping is taxed at its own tax group.

## Business customers

**Ask businesses for their VAT or tax number.** The number goes on the order and the invoice.

For an EU shop it does more. A business **in another EU country than yours**, with a VAT number that the EU's
VIES service confirms, buys without VAT and accounts for it itself: the *reverse charge*. When VIES cannot be
asked, VAT is charged, which is the safe side.

## Customers who are exempt

**Customers send their tax exemption certificates.** Signed-in customers send a certificate (resale,
nonprofit, government) with a copy of it, at checkout or in their account. You check it on the customer's
page; once you approve it, their orders into the places it covers are not taxed. You can also record an
exemption yourself (Chapter 8).

## Rounding

**Round the tax of each line.** Ticked, each item's tax is rounded to the cent and the rounded amounts are
added up, as some accounting systems expect. Unticked, each rate is rounded once over the whole order, which
is closer to the exact tax. The two can differ by a cent. Choose what your accounting software does.

## Selling in the United States

Three things are particular to the US:

- **States that tax at the seller's address.** For sales within your own state, when it is one of these, tax
  is charged at your shop's address instead of the customer's.
- **Economic nexus.** A state may tax your sales into it once they cross its threshold in a year, even
  without an office there. The **US economic nexus** table counts your sales into each state over the last
  twelve months, this year and last year, against the threshold, and says where you stand. The thresholds are
  yours to set, for every state and for single states.
- **Tax codes.** A group, and a product, can carry the code a tax service uses for those goods.

Reaching a threshold means registering with that state and starting to collect its tax. The table tells you
when; the registering is yours.

## Selling into the EU, the UK and others from outside

**Import schemes for low-value goods.** Registered under a scheme such as the EU's Import One-Stop-Shop
(IOSS), you charge the destination's VAT or GST at checkout on orders up to the scheme's limit. Your
number for the UK, Norway, Australia or New Zealand goes on the invoice. Your IOSS number does not: whoever has it
could send parcels under it, and the tax office would count them as yours. The invoice says that the VAT was
collected, and the order's page in the admin shows you the number to give to the carrier. Without a number, or over the limit, no tax is charged and the goods travel as
an export, taxed at the border.

Enter your number for each scheme you are registered under.

**When your goods are sent from another country than your shop's.** A shop in Bulgaria may have a supplier in China who
sends straight to its customers. Choose that country under **Settings › General › Goods are sent from**. Then:

- List the import scheme here. For the EU it is IOSS. With your number, VAT is charged at checkout up to the limit, to
  customers in your own country too. Without a number, or over the limit, none is charged and the customer is told that
  import VAT and duties may be due.
- A business with a VAT number gets no reverse charge on those goods: they are an import.
- The invoice does not call them an export, because they never left your country.

**Make sure the courier gets your IOSS number.** Customs knows that the VAT is paid only when the number is in the
parcel's customs data; without it your customer may pay the VAT again. The shop gives the number to the add-on that books
the parcel, but the add-on must be written to pass it on. Ask its maker. Until it does, or when you book parcels
yourself, give the courier the number from the order's page.

All your stockrooms must be in that one country. A shop that sends some goods from Bulgaria and others from China
cannot be taxed correctly for both: sell one of the two in a shop of its own. The table of sales to other EU countries
still counts these sales, so it may say you passed the EU's threshold too early.

**What the customer is told.** Whenever goods cross a customs border and no scheme took the tax, checkout says above
the order button that import VAT and duties may be due on delivery, and so do the receipt, the email and the invoice.
It does not matter whether you listed a scheme. When the order has no VAT and your shop has a VAT number, the invoice
calls it a *VAT-exempt export*, because an invoice without VAT must say why. Nothing is said inside the EU, from the EU to Northern Ireland, or
for downloads.

If you have a tax rate for a country across the border and no scheme listed for it, its customers may pay the tax
twice: to you, and on delivery. The **Open** step of the setup (Chapter 1) names those countries.

## Checking your setup

1. Put a product of each tax group into the cart.
2. At checkout, try an address in your own place, one in another state or country you sell to, and one
   abroad.
3. Compare the tax lines with what you expect. **Tax by jurisdiction** on the order shows exactly which rate
   was applied and why.
4. After the first period, compare **Reports › Taxes** with your own books.

## Good practice

- **Ask an adviser before you sell across a border.** This chapter explains the switches, not the law.
- **Keep the groups few.** Three is typical. A group for every product is a sign that rates are being used to
  do something else.
- **Recheck rates each January**, and whenever a country announces a change.
- **Watch the nexus table quarterly** if you sell across US states.
- **Never change "Prices include tax" on a running shop** without repricing. It changes what every customer
  pays.

Next: Chapter 15, *The storefront*.
