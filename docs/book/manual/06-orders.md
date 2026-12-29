# 6. Orders

**This chapter:** the life of an order from the moment it is placed until it is completed, and everything
that can happen on the way: a late payment, a change, a shipment, a refund, a return.

## The list

**Shop › Orders** lists every order, newest first: number, when it was placed, customer, status, total,
and how it is paid. An order that needs your attention says so beside its status.

Above the list are **quick views**, one press each, with how many orders each holds:

| View | Shows |
| --- | --- |
| **All** | Everything |
| **Needs attention** | Orders where something went wrong or waits for a decision |
| **On hold** | Placed, waiting for their money |
| **To ship** | Paid, waiting for you |
| **Today** | Placed today |

The search box finds an order by its number, a name, an email, a phone number, an address, a SKU, a tracking
number, an invoice number or a coupon. A number with its "#" (#85) finds that order alone; without it, 85 is also
looked for in the orders' addresses, phones and the rest.

**Add filter** narrows further: by status, payment method, whether it is paid or shipped, shipping method,
country, the day it was placed, the total, the delivery day, currency, who placed it, and what it contains
(such as a coupon, an open return, items on backorder). **View options** chooses the columns.

The address of the page keeps your filters. Bookmark a filtered list, or send its link to a colleague, and it
opens the same way.

## The statuses

| Status | Means | What moves it on |
| --- | --- | --- |
| **Pending payment** | The customer is at the payment provider right now | The provider's answer |
| **On hold** | Placed, not paid: a bank transfer, a cheque, an account | **Mark as paid**, or the provider |
| **Processing** | Paid. Yours to pack and send. | Recording a shipment |
| **Shipped** | On its way, or **Ready to collect** | **Change status** to completed |
| **Completed** | Done | |
| **Cancelled** | Will not happen. Its stock is back. | |
| **Refunded** | The money went back | |
| **Failed** | The payment did not go through | The customer tries again |

Most orders walk this path without you touching the status: paying moves them to *Processing*, a shipment to
*Shipped*. **Change status** is for the steps that only you know about, and it offers only the moves that make
sense from where the order stands. You may add a **Note for the history**: it shows as a line of its own.

## One order

Opening an order shows it on one screen. From the top:

**The heading** says where it stands: *Order #165 — On hold*, when it was placed, how it is paid, and when it
was paid. The buttons beside it are the usual next steps.

The order opens to be read. What can be changed has a button at the top of its card, which opens the form, and
**Close** puts it away again.

**Items**: each line, then subtotal, shipping, fees, tax and total. **Tax by jurisdiction** opens the detail an
accountant asks for.

While an order waits for its payment, it can still change. The buttons above its items are:

- **Change the items**: change a quantity or a unit price, remove a line, **Add a product**, choose another way to ship,
  then **Save the items**. Taxes, shipping and stock follow.
- **Charges**: a price with no product behind it, such as gift wrapping or a rush fee. You say what the
  customer sees, how much each, how many, and how it is taxed.
- **Price changes**: lower or raise the price, on the whole order or on one line. A negative amount lowers
  it. You give the words the customer sees and, separately, the reason for your own records.

Each change prices the order again from what it holds: whatever you leave alone stays as it was, items a
discount gave, add-on prices, answers at checkout, the VAT reverse charge and an import scheme's decision
included. A unit price you set stands; the import scheme is decided again only when the items change, on what
the customer pays for them.

The customer is not emailed about these changes. If they should know, send them the *Order received* email
again (see *Emails* below). Once an order is paid its items are settled; from then on money moves by refund.

**Shipments**: see the next section.

**History**: everything that happened to the order, with the time. **Add a note** writes into it; tick
**Email it to the customer** to send the note as well.

**Customer**: email, billing and shipping address, and what the customer answered at checkout under *Other
details*. **Edit** corrects any of it. The email and the phone number are links: a press writes or calls.

**Account**: whose account the order is in, with a link to the customer. **Change** moves a guest's order into a
customer's account, or makes an order a guest's.

**Emails**: **Send again** sends any of the order's emails once more.

**Extensions**: what installed extensions keep about this order, each under its own name.

## Taking an order yourself

**Add order** is for the order that arrives by phone, by email or at the counter. Choose the customer's
**Account** (or leave it empty for a guest and type the email), fill in the address, add the products, and
press **Create the order**. Choosing an account fills in its email and addresses.

A business customer's **VAT number** goes here too, for the reverse charge within the EU.

The history of such an order says *Taken by the shop*, and the list can filter by who placed an order.

## Payment

- **Mark as paid** records that the money arrived: for a bank transfer, when you see it on the statement.
  It needs the right to refund. So does completing an unpaid order, or taking one as already paid, when a gift
  card is in it: a paid order makes the card (Chapter 10).
- An order paid by card or PayPal is marked by the provider; you do nothing. Where the provider holds the payment
  for review, **Mark as paid**, or completing the order, records that the money came and keeps its transaction, so
  it can be refunded through the provider.
- An unpaid order can be reminded: send the **Reminder to pay** email again from *Emails*.
- The shop can cancel orders that stay unpaid: **Settings › General › Cancel unpaid orders after (days)**.

Chapter 12 covers payments, including what happens when one is disputed.

## Shipping an order

Under **Shipments**, **Send** lists what is still to go, with how many of each are left.

- **With a carrier connected to the shop**, **Book with …** books the parcel with the carrier, and the
  tracking number comes back by itself. **Print the label**, **Follow it** and **Cancel the shipment** are on
  the shipment afterwards. When the carrier does not answer whether it booked the parcel, the shipment shows
  **Not answered: check with the courier** and keeps its items, so they are not booked twice. Look in the
  carrier's own account: if it booked the parcel, use that booking; if not, **Cancel the shipment** and book
  again.
- **By hand**, open **Record a shipment you sent**: who it was **Sent with**, the **tracking number** and
  **tracking link** of each parcel. **Add a parcel** when one order leaves in several boxes.
- **For an order the customer collects**, **Tell the customer it is ready** and, later, **Collected**.

You do not have to send everything at once. Send what you have; the order stays open for the rest, and each
shipment emails the customer its own tracking.

## Refunds

A paid order has a **Refunds** section, which says how much is left to refund. **Refund…** opens the form. A
refund is built from what you are giving back:

1. For each line, how many **items to refund**.
2. Whether to **refund the shipping**.
3. The **Amount to refund** is what the items and shipping you chose are worth, as a return of them would give
   back: tax included, a coupon's share taken off, and the last item of a line taking the last cent. A deposit
   for bottles goes back with the bottles by itself; set its items to 0 to keep it back. A coupon's share a
   refund keeps back (what is kept no longer reaches the coupon's least order) is remembered: a later refund or
   return gives it back with the rest, and never keeps it twice. Change the amount to keep a fee, or type an
   amount alone to refund as a goodwill gesture.
4. A **Reason (for the history)**.
5. **Put the refunded items back in stock**, if they are sellable.
6. **How the money goes back**:

| Choice | Does |
| --- | --- |
| **Through** the provider (Stripe, PayPal) | Sends the money back the way it came. It leaves at once. |
| **I gave it back outside the shop: only record it** | Moves no money. For cash, or a transfer you made yourself. |
| **As store credit, to spend in the shop** | Adds to the customer's balance (Chapter 8) |
| **As a gift card** | Sends a gift card to the customer's email (Chapter 10) |

The shop asks once more before money moves, naming the amount and the way.

A refund through a provider can take time. Until the provider confirms, the refund shows as *waiting for the
provider*. If it fails, **Try again**, or **Give up (it did not go through)** and refund another way. The
section always says how much *is left to refund*.

An order refunded in part is marked **Partly refunded**; refunded in full, its status becomes **Refunded**.

**A second payment.** A customer who left a payment open and paid again can pay an order twice. The order asks
for your attention, and the Refunds section shows *A second payment of … through …*. **Give this payment back**
sends all of it back through the provider; the order stays as it was, paid once. Its refund is listed as *a
second payment given back*. A provider that cannot give money back from the shop is refunded at the provider;
the shop records it when the provider tells of it.

## Returns

If you take returns (**Settings › General › Customers may return items within (days)**; empty means you take
none), a customer asks from their order's page, within that many days of shipping. The request appears on the
order under **Returns**, and the order *needs attention*.

| Step | You |
| --- | --- |
| **Asked for** | write an **Answer for the customer** and **Approve** or **Refuse**. To approve, say where and how to send the items. To refuse, say why. |
| **Approved: on its way back** | wait for the parcel, then press **The items came back** |
| **Came back** | **Give the money back**: the way the customer paid, as store credit, as a gift card, or only recorded. **Put the items back in stock** unless they came back broken. |
| **Refunded** | nothing more |

What happens to an item that was free because of a deal, when part of the deal is returned, is a shop setting
with four answers: **Settings › General › Returns from a deal that gave free items**. The screen explains each
with an example.

## A person's data

**More › Erase the customer's details** removes the personal details from one order and keeps the order
itself, which the books need. In its history, what the shop did stays: the amounts, the states, the shipments. What
anybody wrote is deleted, whether it names the person or not: your notes, and the reasons you typed for a refund or a
price change. Chapter 8 covers a customer's right to be forgotten as a whole.

## Test orders

An order marked **Test** was made to try something out. It sends no email, takes no invoice number, and is
left out of the reports and the exports.

To make one, tick **A test order** on the **Add order** screen. The choice to email the customer then goes,
since a test order emails no one. The mark is set when the order is made and never later: a real order cannot
become a test, and a test cannot become a sale. Every order of a test customer is a test order too.

Test orders are removed together, not one by one: **Shop › System › Status › Test data** counts them and has
**Remove the test data**. Open ones are cancelled first, so that their stock comes back.

## Good practice

- **Work from the quick views**, not from the whole list: *Needs attention*, then *To ship*.
- **Write a note when you do something unusual.** The history is what the colleague on the next shift reads.
- **Prefer a refund through the provider.** "Only record it" is for money that really went another way; used
  carelessly, it leaves a customer waiting for money the shop believes it has returned.
- **Offer store credit, do not impose it.** In many countries a customer who returns goods is owed their
  money.
- **Do not edit a paid order's prices by cancelling and re-entering it.** Refund the difference, or add a
  charge on a new order.

Next: Chapter 7, *Invoices*.
