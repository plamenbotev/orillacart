# 13. Shipping

**This chapter:** carriers and their rates, where and what each rate ships, pickup, delivery estimates,
letting customers choose a day, and shipping classes.

## How shipping is organised

**Settings › Shipping** lists **carriers**. A carrier is a way to ship. It gets its prices from one of
three places, chosen under **Prices from**:

| Prices from | Means |
| --- | --- |
| **Its own rates** | You enter the rates: by region, weight and order value |
| **Pickup at the shop's places** | Customers collect the order |
| A shipping method of an extension | A courier's own system quotes the price (Part III, Lesson 7) |

The rule at the top of the screen says what checkout shows: **every rate whose regions include the address
and whose limits the order fits, carriers in this order.**

So you do not tell the shop which rate to use. You describe each rate truthfully, and the shop offers every
one that fits the order in front of it.

## A carrier

**Add a carrier** asks for its **Name**, where its **Prices** come **from**, and whether it is **Active**. A new one goes
last. In the list, the switch turns a carrier on or off at once, and the arrows at the end of its row move it up or
down, as checkout shows them.

**How long it takes to deliver**: **Working days, at least** and **at most**. Product pages then tell
shoppers by when an order arrives. Empty, they are told nothing.

## A rate

For a carrier with its own rates, **Add a rate**. A rate has a **Rate name**, a **Price**, and three kinds of
conditions.

### Where it ships

| Field | Takes |
| --- | --- |
| **Ships to** | Country codes such as `BG`, or states such as `US-CA`, separated by commas. Empty for everywhere. |
| **Except to** | Countries or states it does not ship to, such as `US-HI` when it ships to `US` |
| **Postcodes** | Postcodes such as `1000`, starts such as `SW1*`, or ranges such as `1000–1999`. Empty for any postcode in the regions. |
| **Except postcodes** | Postcodes, starts or ranges it does not ship to |

### What order it fits

A **Limit** on any of these, each with **From** and **To** (empty for no limit):

- **Weight**
- **Order value**
- **Number of items**
- **Volume**, and the largest **Length**, **Width** and **Height**

A table of prices by weight is simply several rates: *up to 2 kg: 4.90*, *2 to 10 kg: 8.90*, *10 to 30 kg:
14.90*.

**Free shipping from an amount** is a rate with the price 0 and an order value **From** that amount. Or use
an automatic discount (Chapter 9), which can also tell shoppers how much more they need.

### What it carries

- **Every item**, or only certain **shipping classes**, or **Items without a class**. *An order gets this
  rate only when the rate carries every item in it.*
- **Price is for each item shipped**: the price is multiplied by the number of pieces.
- **Taxed**, and its **Tax group** (the shop's default, or one you choose).

## Shipping classes

Some goods cannot go the ordinary way: a sofa, a pane of glass. Under **Shipping classes** on the same screen,
make a class such as *Bulky*; give it to those products in the product editor (Chapter 3); then make a
freight rate that **carries** *Bulky*.

One switch decides what happens next: **Goods of a class one of these rates is for go only by the rates for
it.** With it on, *Bulky* goods go by the freight rate alone, and not also by an ordinary rate that carries
"every item". The screen warns you when a class would otherwise slip through a general rate.

## Pickup

A carrier whose prices come from **Pickup at the shop's places** lists the places where customers collect:
**Add a place**, with a **Place name**, an **Address** and **Opening hours** (such as *Mon–Fri 9–18, Sat
10–14*).

On the order's screen such an order shows where it is collected, with **Tell the customer it is ready** and
**Collected** (Chapter 6).

## When it arrives

A carrier can have a delivery schedule, which then tells shoppers more exactly than the working days:

| Field | Says |
| --- | --- |
| **Days it needs** | How long from order to delivery |
| **Orders after this count from the next day** | The cut-off time of day |
| **Closed on** | The weekdays it does not deliver |
| Dates it does not deliver on | Holidays, written year-month-day and separated by commas |

### Customers choose the day

Tick **Customers choose the day of delivery** for goods that must arrive on a certain day: flowers, food,
furniture.

- **Days to choose among**: how far ahead they may pick.
- **The customer must choose a day**: or it stays optional.
- **Add a time slot**: slots **from** and **to** an hour, each with a limit of **orders a day**. A full slot
  is no longer offered. The place is taken as the order is placed, so two customers who press **Place order**
  at once for the last place cannot both have it: the second is asked to choose another time. A cancelled,
  failed or refunded order gives its place back; a test order takes none.

The chosen day is on the order, and the orders list can be filtered by delivery day: tomorrow's deliveries in
one view.

## Collecting stock from the right place

Which stockroom an order's pieces come from is decided by the stockrooms, not by the carrier: the active one
that delivers fastest (Chapter 4).

## Couriers that quote their own prices

When an extension brings a courier, the carrier's **Prices from** names the courier's method, and the
carrier's form shows the fields that method needs: an account number, a key. The shop asks the courier for a
price at checkout, and the order's screen can book the parcel and print its label (Chapter 6).

If the extension is switched off, the screen says so: *the add-on that brings this shipping method is not
active, so checkout leaves the carrier out.* If the courier's system does not answer, checkout leaves that
carrier out and offers the others. **Have at least one carrier with its own rates**, so that there is always
a way to ship.

## Parcels that cross a customs border

When you book such a parcel, the courier is given what customs asks: for each product its customs code, where it was
made, its description, value, weight and numbers (Chapter 3), and, for an order sold under an import scheme such as
IOSS, the scheme and your number there. A bundle goes as the products in it. The value is what the customer paid
before tax, after discounts. A shipment of part of an order has only what is in it.

If something is missing, the order's **Shipments** name the product and what it lacks. You can send the parcel all the
same; the courier or customs may refuse it. A courier's add-on passes on what it supports: ask its maker if a
declaration comes out empty.

## Good practice

- **Enter the weight of every shipped product** (Chapter 3). A rate by weight treats a missing weight as none.
- **Test with real addresses**: your own town, the far end of the country, an island, abroad. Look at what
  checkout offers for each.
- **Leave no gaps between weight steps.** If one rate ends at 10 and the next starts at 10.01, an order of
  exactly that weight between them gets nothing. Let them meet.
- **Say when an order arrives.** A delivery estimate on the product page answers the question most shoppers
  have before they ask it.
- **Make exceptions explicit** with **Except to** and **Except postcodes**, not by listing everything else.

Next: Chapter 14, *Tax*.
