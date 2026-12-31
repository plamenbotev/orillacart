# 97 · Customs data: what a parcel says at the border

Status: built (2026-12-31). PLAN item 1532. The commercial invoice is an extension (1537), and so is anything that
files or reports.

A parcel that crosses a customs border is declared by the courier, from what the shop tells it. Today a courier's add-on
or script gets the name, weight and size of the goods, and nothing customs asks for. It is not given the import scheme's
number (IOSS) that the order was sold under either, so the parcel can be taxed a second time at the door.

## What the EU asks for

From the Commission's guidance on the 3 euro duty (DG TAXUD, 2026), for goods sent to consumers in the EU in parcels worth
up to 150 euro:

| What | Rule |
| --- | --- |
| Customs code | 6 digits in the shortest declaration (H7), 8 in H6, 10 in H1 |
| Country of origin | in H1; H6 and H7 have no place for it |
| The seller's own number (M-PID) | always, since 1 November 2026 |
| The maker's number (NS-PID) | always; the barcode may serve where the maker uses it so |
| The barcode (S-PID) | where there is one; otherwise the declaration says that none exists (Y081) |

Each number names one variant: two sizes or colours do not share one. Of goods sold as a bundle, each part's numbers
are given.

## Decision

**1. Three new fields on a product:** the customs code (6 to 10 digits, kept as text so a leading zero stays), the country
of origin, and a customs description of up to 100 letters in English, such as "USB-C wall charger, 65 W". Its variations
share them. A shirt's sizes are one kind of goods to customs; what is not is another product.

**2. A variation gets a barcode and a part number of its own.** Without them, every size would be declared under one
number. Left empty, the part number is the product's. The barcode is not taken from the product, since a barcode that
belongs to another size is a wrong declaration.

**3. A barcode's last digit is checked.** It is computed from the others, so a mistyped barcode is refused where it is
typed: the editor, the import (with its row), REST and add-ons.

**4. "It has no barcode" is said, never assumed.** An empty field may only mean that nobody typed it in, and Y081 states
that none exists. It is one tick with the customs fields: the barcode itself
is saved with the post.

**5. The seller's number is the SKU,** or the product's or variation's id where there is none. No new field.

**6. The courier gets one customs part with the booking.** `ShipmentRequest::$customs` is null for a parcel that crosses no
customs border. Otherwise it has the import scheme and its number as the order keeps them, the currency, and the goods
line by line: quantity, description, customs code, origin, value of one before tax, weight of one, and the three
numbers. A bundle is its parts, its price shared among them by what each costs. A shipment of part of an order has only
what is in it.

**7. The scheme's number goes to the courier that books the parcel, and nowhere else.** Whoever has it can send parcels in
the shop's name. It is in no order an extension reads, no webhook, no email and no log. A courier needs no new
permission: the owner already chose it to send the order.

**8. What is missing is shown, and stops nothing.** The products list gets a filter, "Missing customs details". The
readiness check counts such products once the shop sells across a customs border. The booking screen names what the
parcel lacks before it is booked. The courier decides what it refuses, since each country asks for something else.

## Where it is kept and reached

- The three fields and the tick are columns of the product; a variation's barcode and part number are columns of the
  variation. The product's own barcode and part number stay where they are.
- One owner makes the customs part (`CustomsContents` in Shipping), and asks `CustomsBorder` whether there is a border.
- The product editor, bulk edit (code and origin) and the products file have them. Add-ons, scripts and the assistant
  set them on products they may already change. The product page's structured data gives a variation its own barcode.

## Considered and left

- **Customs codes inherited from a category.** The list filtered by category and the bulk edit do it in the open, as for
  product safety (design 96), and the product shows its own answer.
- **A setting that stops a parcel lacking something.** The core would need to know every country's rules.
- **The duty of 3 euro at checkout.** It is counted by declaration line, which the courier makes up, and it ends on
  1 July 2028. An extension can charge it as a fee.
- **The exporter's EORI number.** The courier's account usually has it. The commercial invoice needs it, and asks for it
  there.
- **Goods sent from another country than the shop's.** A shop in Bulgaria that sends straight from China is judged as if it
  sent from Bulgaria, and its orders miss the import scheme. It changes how tax is decided at checkout, for orders
  that may come from two stockrooms, so it is PLAN 1538, on its own.

## Not settled

- The guidance was read, not the regulation it explains. It says itself that an amendment limiting the rule to parcels
  of up to 150 euro was still being made.
- What customs of other countries (the United Kingdom, the United States, Switzerland) ask for was not looked up. The
  fields are the usual ones; a courier's documentation says what it needs.

## How it is built

1. The fields, the barcode's check, the editor, bulk edit and the products file.
2. The customs part of a booking, and what is missing on the booking screen.
3. The list filter and the readiness check; add-ons, scripts, the assistant; the manual.

Done when a courier's script books a parcel from a shop in the United States to a customer in Germany, with one size of a
shirt and a bundle, and is given the IOSS number and each item's code, origin, value and numbers; and when the same
parcel sent inside the EU has no customs part.
