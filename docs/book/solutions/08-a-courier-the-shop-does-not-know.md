# Solution 8. A courier the shop does not know

**The need:** you ship with a courier whose prices depend on things you cannot put in a table, or you want to
book parcels and print labels without leaving the order's screen.

## The ways

| Way | Prices | Labels and tracking | Effort |
| --- | --- | --- | --- |
| **Its rates typed into a carrier** | Your table: by region, weight, order value | By hand: you book on the courier's site and record the tracking number | Minutes |
| **An extension for that courier, from someone else** | The courier's own, asked at checkout | From the order's screen | Installing and granting |
| **An extension you write** | The same | The same | A few hours, with Part III |

## Which to choose

**Start with a table.** Most couriers' price lists *are* a table: zones and weight steps. The shop's rates
hold exactly that (Manual, Chapter 13). Until you send enough parcels for booking by hand to hurt, this is
the right answer, and it cannot fail at checkout.

**Move to an extension when one of these is true:**

- the price depends on something a table cannot hold (the exact address, volume, a fuel surcharge that
  changes weekly);
- customers must choose a locker or pickup point from the courier's own list;
- you send more parcels a day than you want to book by hand.

**Write it yourself when** no extension exists for your courier, or the ones that exist ask for more than
they need. A courier integration is one declaration and six small functions.

## Steps: the table

1. **Settings › Shipping › Add a carrier.** Name it after the courier. **Prices from: Its own rates.**
2. A rate for each zone and weight step from the courier's price list. Let the steps meet, with no gaps.
3. **How long it takes to deliver**: the courier's promise, in working days.
4. On each order, book the parcel with the courier, then **Shipments › Record a shipment you sent**: sent
   with, tracking number, tracking link. The customer is emailed the tracking.

## Steps: an extension from someone else

1. **Settings › Extensions › Import** the file. It arrives as a draft.
2. **Enable**, and read what it asks for. A courier needs to reach the courier's address. It should not ask
   to read your customers: the shop hands it each parcel's address when it books (Chapter 21).
3. **Settings › Shipping › Add a carrier**, and under **Prices from** choose the courier's method. Fill in
   the account number and key the form now shows.
4. Keep your table carrier too, **Active**, lower in the order. See *When the courier does not answer*.

## Steps: writing it

Part III, **Lesson 7** builds a shipping method, **Lesson 13** teaches calling the courier's service
correctly, and **Lesson 18** builds a whole courier integration from an empty file: prices, lockers, booking,
labels, tracking and cancelling, in 175 lines with ten tests.

The shape is always the same:

| The shop calls | When | It answers |
| --- | --- | --- |
| `quote` | A shopper reaches the shipping step | The rates for this parcel and address |
| `pickup_points` | A rate needs a pickup point | The lockers near the address |
| `create_shipment` | Staff press **Book** on the order | The tracking number |
| `label` | Staff press **Print the label** | The label as a PDF |
| `track` | The shop asks where the parcel is | Its state |
| `cancel_shipment` | Staff cancel | Done |

Write only the ones you need. A method with `quote` alone already gives live prices.

## When the courier does not answer

Its system will be down one day, at the worst moment. What happens then is decided now.

- The shop leaves a carrier out of checkout when its method fails, and offers the others.
- **So have another carrier that cannot fail**: one with its own rates. Without it, a shopper at checkout
  sees no way to ship, and leaves.
- A well-written courier extension can also fall back to a fixed price itself when the courier is down (Part
  III, Lesson 13). Then the shopper notices nothing.
- **Booking is different: say no only when the courier said no.** When the courier answers that it will not
  take the parcel, the extension ends `create_shipment` with `fail refused("why")`, and the shop lets the items
  go to book again. When it cannot tell (the courier timed out, its answer made no sense), it fails any other
  way: the courier may have booked the parcel, so the shop keeps the shipment as unanswered and its items held.
  Staff check with the courier, then cancel the unanswered shipment to book again. That way a parcel is never
  booked and paid for twice.

**Recent runs**, on the extension's screen, shows each failure with its message. **Shop › System** counts the
problems the shop logged.

## Check it works

- A test order to each zone: the rate you expect.
- A parcel heavier than the courier takes: not offered, and another carrier is.
- With the extension disabled for a minute: checkout still offers shipping.
- Book, print, track and cancel one real parcel before the first customer's.
