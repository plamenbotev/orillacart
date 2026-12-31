# 4. Stock

**This chapter:** how the shop knows what it can sell: the three ways an item can be stocked, stockrooms, the
stock sheet, selling below zero, and the history of every change.

## Three ways to stock an item

Each product, and each variation of a product, has a **Stock** choice in its **Product data** box:

| Choice | Means | Use it for |
| --- | --- | --- |
| **Count stock** | The shop counts pieces and stops selling at zero | Anything you hold a number of |
| **Always available** | Sold without limit; nothing is counted | Downloads, things made to order, services |
| **Not available** | Not sold, whatever the count | Something you want shown but cannot deliver now |

A product with variations has no stock of its own: each variation has its own.

## Stockrooms

A stockroom is a place that holds stock: a warehouse, the back room of a shop, a supplier who ships for you.
Every shop has at least one. **Products › Stock › Stockrooms** lists them, and **Add a stockroom** makes
another.

| Field | Says |
| --- | --- |
| **Name** | What you call it |
| **Delivery time**, **At least**, **At most** | How long an order from here takes, in days or weeks |
| **Description** | A note for yourself |
| **Low stock at** | When this stockroom's stock counts as low. Empty: the shop's setting. |
| **Active** | Whether its stock is sold |

Three rules, all stated on the screen:

- **Orders take stock from the active stockroom that delivers fastest first.** So the delivery time is not
  decoration: it decides which shelf a sale empties.
- **Stock in an inactive stockroom is not sold.** Switch a stockroom off while you count it, or when a
  supplier is closed, and its pieces leave the storefront without anything being deleted.
- **All stockrooms are in one country**, the one under **Settings › General › Goods are sent from** (Chapter 14): the
  tax of an order depends on it.

## The stock sheet

**Products › Stock** is one table for all of it: a row for each product and each variation, with its SKU (or its
ID, where it has none), and a column for each stockroom. An item every stockroom is out of says **None left**.

- Type the number a stockroom holds into its field. A bar at the bottom of the window then counts
  the changes: **Save** them, or **Undo changes**.
- **An empty field means the stockroom does not hold the item** and keeps no count of it. That is different
  from 0, which means "holds it, and has none".
- An item with every field empty is counted at 0 in one stockroom.
- Narrow the sheet with **Stockroom**, **Category** and **One product**, or search by name, SKU or ID.

On a product's own screen, each variation shows its stockrooms too, with **Save stock**. Both places change
the same numbers; use the sheet when you count many items, the product when you look at one.

## When an item runs out

For an item that counts stock, **When out of stock** decides what happens at zero:

| Choice | A shopper |
| --- | --- |
| **Stop selling** | sees it as out of stock and cannot order it |
| **Take backorders** | can order it; the shop owes the pieces |
| **Take backorders and tell the customer** | can order it and is told it will come later |

**Owe at most** limits how far below zero the item may go. Without it, backorders have no limit.

A variation follows its product in this unless it says otherwise.

## Low stock

The shop tells you daily about items that are running low; **Home** lists them under *Needs you*. "Low" is
decided by the nearest of three settings:

1. the product's or variation's own **Low stock at**;
2. the stockroom's **Low stock at**;
3. the shop's: **Settings › General › Orders and returns › Low stock at**.

Set the shop's number to what suits most items, and override it only for the few that sell much faster or
slower than the rest.

## When stock is taken, and when it comes back

- Stock is taken when an order is placed, not when it is paid. Two shoppers cannot buy the last piece.
- An order that waits for a bank transfer holds its stock while it waits. So that such orders do not hold
  stock forever, the shop can cancel them: **Settings › General › Cancel unpaid orders after (days)**. The
  stock then sells again and the customer is told.
- You can also limit how many unpaid orders one shopper may have at once, in the same place.
- A cancelled order gives its stock back, and so does a return (Chapter 6).

## History

**History**, beside the title, lists every change to every count: when, which item, which
stockroom, the change, the count after it, why, and who.

| Why | It happened because |
| --- | --- |
| **Sold** | an order took it |
| **Given back by an order** | an order was cancelled |
| **Returned** | a customer's return was taken in |
| **Counted** | someone typed a number on the sheet or the product |
| **Imported** | a products file set it |
| **Bulk edit** | many products were changed at once |

Filter by product, stockroom, reason and dates. Above the list is a summary for each stockroom: how much came
in and how much went out in what you filtered.

When a count is not what is on the shelf, this is where to look first. It shows whether the shop sold the
pieces or someone changed the number.

History older than **Settings › General › Keep history for (days)** is deleted daily. Orders are kept.

## Good practice

- **Count on the sheet, in one sitting per stockroom**, with the stockroom switched to inactive if the count
  takes long enough for orders to arrive meanwhile.
- **Leave a field empty rather than typing 0** for an item a stockroom will never hold. The sheet stays
  readable, and orders are not routed to a place that never has the item.
- **Prefer "Take backorders and tell the customer" with an "Owe at most"** to unlimited backorders. A customer
  who was told waits; one who was not, complains.
- **Use "Not available" to pause an item**, not a count of 0. The count stays true, and you remember why it
  stopped selling.

Next: Chapter 5, *Import and export*.
