# Solution 7. Selling in the EU

**The need:** to sell to consumers and businesses across the European Union and get the parts right that EU
law is particular about: VAT, what the customer is told, the right to withdraw, and invoices.

> This solution tells you which switch does what. Whether a rule applies to *you* depends on where you are
> established, what you sell and how much. Settle that with an adviser first.

## The picture

| Area | The question | Where |
| --- | --- | --- |
| VAT | Whose rate, and on what? | **Settings › Tax** |
| Businesses | Who buys without VAT? | **Settings › Tax** |
| Prices | What must a consumer see? | **Settings › Tax**, **Settings › General** |
| Checkout | What must it say and ask? | **Settings › Pages and legal** |
| Withdrawal | How does a consumer cancel? | **Settings › Pages and legal**, **Settings › General** |
| Invoices | What must they hold, in which form? | **Settings › Invoices** |
| Data | What may you keep, and for how long? | WordPress's **Tools**, **Settings › Privacy** |

## 1. VAT: whose rate

An EU shop selling to consumers in other member states charges either its own country's VAT or the
customer's, depending on how much it sells across borders.

| Your situation | **Tax is based on** |
| --- | --- |
| Below the EU's threshold for distance sales, selling from one country | **Shop's address for EU customers, no tax outside the EU** |
| Above it, registered for the One-Stop-Shop | **EU customers' own country (OSS), no tax outside the EU** |

The second needs the rates of every country you sell to. **Tax groups › Add the EU's standard rates** adds
the standard rate of each member state that has none yet. Check them against the EU's own list, and add the
reduced rates you need by hand: they differ by country and by kind of goods.

Tick **Tax shipping like the items it carries**. EU VAT treats shipping as part of the sale, at the rates of
what it carries.

## 2. Businesses: the reverse charge

Tick **Ask businesses for their VAT or tax number.**

A business in *another* member state, with a number that the EU's VIES service confirms, then buys without
VAT and accounts for it itself. The number and the reason go on the order and the invoice. When VIES cannot be
asked, the shop charges VAT: the mistake that can be corrected, and not the one that cannot.

A business in your own country pays VAT as a consumer does.

## 3. Prices a consumer sees

- **Prices include tax**: ticked. Consumers in the EU are shown the price they pay.
- **Text after prices**: *incl. VAT*, so that it is said.
- **Products › Makers**: who made what you sell and, for makers outside the EU, who answers for it in the EU. The
  product pages must show both, with the product's warnings (manual, Chapter 3).
- **Show the lowest price of the last 30 days on sales** (**Settings › General › Selling**): on, at least 30
  days before your first sale (Solution 6).
- **Delivery costs before the order.** The **Shipping and payment** page and the cart must show them. The
  page's block keeps itself true from your settings.

With prices that include tax and OSS, a customer in a country with another rate pays the same shelf price,
and the VAT inside it is their country's. Your margin, not their price, moves with the rate.

## 4. Checkout

**Settings › Pages and legal › At checkout**:

- **The order button says**: **Buy now** or **Order with obligation to pay**. The button must make clear that
  ordering means paying. *Place order* does not.
- **Checkout asks customers to accept the terms of sale**: common, and required in some countries.
- **Buyers of downloads agree to lose the right to withdraw once they start one**: on, if you sell files. Without it a
  customer may download a file and withdraw all the same (Manual, Chapter 17).

Checkout links the terms and the right of withdrawal by itself.

## 5. The pages

All five legal pages published, and the privacy policy (Manual, Chapter 17). In several member states the
**Legal notice** is mandatory and must be reachable from every page; its block prints your details from the
invoice settings.

## 6. Withdrawal and returns

A consumer in the EU may withdraw from most online purchases within 14 days of receiving the goods, without
giving a reason.

- **Right of withdrawal** page: says so and where to withdraw online, as the law asks since 19 June 2026 (the
  drafted page does; add it to a page you wrote yourself), with the exceptions that apply to your goods (made to order,
  perishable, sealed and opened, digital and downloaded).
- **Withdraw from contract** page, with its block: the function to actually withdraw. Every page links it, and no
  account is needed.
- **Settings › General › Customers may return items within (days)**: at least 14. This is your returns
  process, which carries out what the law grants.
- For digital goods, see Solution 4.

## 7. Invoices

**Settings › Invoices**:

- **Seller**: legal name, address, **VAT number**, company number. An EU invoice without the seller's VAT
  number is not one.
- **Numbering**: a series without gaps. The shop guarantees that; do not delete orders to tidy up.
- **E-invoices**: **UBL (Peppol)** or **CII (XRechnung)** if you sell to businesses or public bodies. Several
  member states already require e-invoices between businesses, and more follow.
- **Attach the invoice to the customer's emails.**

## 8. Data

- **Confirm new subscribers by email** for the newsletter (Chapter 8).
- A published privacy policy that says what the shop keeps. WordPress's guide gets a suggested section from
  the shop.
- Answer access and erasure requests through WordPress's **Tools › Export Personal Data** and **Erase
  Personal Data**. Orders are anonymised, not deleted: you must keep your books.
- **Settings › General › Keep history for (days)**: do not keep what you do not need.

## Selling into the EU from outside it

Goods sent to EU consumers from outside are taxed on import. Registered for the **Import One-Stop-Shop
(IOSS)**, you charge the customer's VAT at checkout on consignments up to the scheme's limit, and they pay
no VAT at the door. Enter your number under **Settings › Tax › Import schemes for low-value goods**. Give it only to
the carrier, for customs: the order's page shows it, and the customer's invoice leaves it out. A courier that books
parcels from the order is given it with the parcel.

This is for a shop in the EU too, when its goods go to customers straight from outside: name the country under
**Settings › General › Goods are sent from** (Chapter 14).

Since 1 November 2026, customs asks for each product's numbers too: yours (the SKU), the maker's, and the barcode, or that
none exists. Fill in **Product data › Customs** and the barcodes before you send (Chapter 3), and filter the
products list by **Missing customs details (ships)** to see what is left.

## Check it works

Test orders (Solution 2), one each:

- A consumer at home: your VAT, price as shown.
- A consumer in another member state: their rate under OSS, yours otherwise; the same shelf price.
- A business in another member state with a valid VAT number: no VAT, the reverse charge on the invoice.
- A business with an invalid number: VAT charged.
- A customer outside the EU: no VAT.

Then **Reports › Taxes** for the period: one line per country and rate. That is your OSS return.
