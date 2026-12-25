# 7. Invoices

**This chapter:** what the shop issues when money comes in and when it goes back, how the numbers run, and how
customers receive their documents.

## What is issued, and when

- **A paid order gets an invoice**, with the next number of the series.
- **Money given back gets a credit note**, with the next number of its own series.

You do not write either. They follow from the order: its lines, its taxes, the buyer's address and VAT number,
and your details as the seller. Both are shown on the order's screen, where you open them, and on the
customer's own order page, where they print them or save them as a PDF.

An invoice shows the seller's details **as they were when it was issued**. Changing your address next year
does not rewrite last year's invoices.

Its amounts have the decimals **you charged in when it was issued**: a shop that prices in whole forints gets
invoices in whole forints, and stays with them if you change the decimals later.
If you switch to whole forints while an order awaits payment and its amounts still need decimals, the invoice
uses both decimal places throughout. Two items at 10.50 and 19.50 appear with a total of 30.00 HUF.

A test order takes no invoice and no credit note, so trying things out never leaves a gap in the numbers.

## Setting up: Settings › Invoices

### Seller

Who issues the invoice: **Legal name**, **Seller's address**, **VAT number**, **Company number**, a **Phone**
for customers with a question, and an **Invoice email** (the shop's email when empty). The setup steps fill
these from what you said about your business (Chapter 1).

### On the invoice

- **Bank details**: where a bank transfer goes. The account holder, the bank, the IBAN or account number.
- **Footer**: what every invoice and credit note says below its lines, such as the registered office or the
  terms of payment.

### Numbering

| Setting | Gives |
| --- | --- |
| **Invoice number prefix** | Numbers that read like `INV-2026-00001` |
| **Credit note number prefix** | Numbers that read like `CN-2026-00001` |
| **Start the numbers again every year** | The year goes into the number, and each year's series starts at 1 |

Each series counts up **without gaps**. This is what tax law in most countries asks, and it is why an invoice
cannot be deleted: a mistake is corrected with a credit note and a new invoice, never by removing a number.

Decide on the prefix and the yearly restart **before the first real sale**. Changing them later is allowed,
but a series that changes its shape halfway through a year invites questions from whoever audits it.

### Sending

- **Attach the invoice to the customer's emails, as a PDF**: the order confirmation and the completed order
  carry the invoice, and a refund carries its credit note.
- **E-invoices**: besides the PDF, each invoice and credit note can also be an XML file in the European
  standard EN 16931, which business customers and public bodies in the EU increasingly ask for.

| Choice | For |
| --- | --- |
| **None** | Shops that sell to consumers only |
| **UBL (Peppol BIS Billing 3.0)** | Peppol: Belgium, the Netherlands, the Nordic countries |
| **CII (XRechnung)** | Germany. It needs the seller's phone to be filled in. |

The standard takes at most two decimals. In a currency with three, such as the Kuwaiti dinar, the XML is rounded
to two and the PDF shows all three.

The XML is downloaded from the invoice's page and travels with the PDF on the customer's emails.

## Invoices in other alphabets

The PDF needs a font for every letter it prints. **Shop › System** checks this and tells you if an invoice
printed a letter it had no font for.

## Good practice

- **Fill in the seller's details completely before opening.** An invoice issued with a missing VAT number
  stays that way.
- **Sell to businesses in the EU? Turn e-invoices on now.** It costs nothing, and the customers who need it
  will not ask twice.
- **Never "fix" an invoice outside the shop.** Refund through the order, and the credit note is issued with
  the right number, amount and tax.
- **Try the shop with test orders, not with real ones you cancel.** Real ones use invoice numbers.

Next: Chapter 8, *Customers*.
