# Solution 1. Before you open

**The need:** to be sure, on the day the shop opens, that a customer can find a product, pay for it, receive
it, and be told the right things on the way; and that you can prove what you sold.

## The ways

| Way | What it gives |
| --- | --- |
| Open and see | You learn from your first customers. Some of them do not come back. |
| The setup's **Open** step alone | Catches what the shop can see for itself: a missing page, a payment method without a key |
| **The Open step, and one order walked through by hand** | Also catches what only a person can see: a wrong price, an email that reads badly, a parcel that costs too much to send |

**We recommend the third.** The shop's own checks are necessary and not sufficient: they know the shop is
*able* to sell, not that it sells what you meant.

## The checklist

Work through it with the shop still showing *Opening soon* (Manual, Chapter 1).

### The shop can sell

- [ ] **Shop › Setup › Open** says *Nothing stops the shop from selling*, and you have read its *Advised* list.
- [ ] **Shop › System › Status** shows nothing marked *Needs fixing*.

### Products

- [ ] In **Products**, the filter **What is missing** finds nothing for *a picture*, *a price*, *a category*,
      and, for what ships, *a weight*.
- [ ] Every product and variation has a SKU.
- [ ] Stock counts are true, or the item is **Always available**.

### Money

- [ ] **Tax**: a product of each tax group in the cart, checked with an address at home, one in another
      state or country you sell to, and one abroad. The tax lines are what you expect (Chapter 14).
- [ ] **Shipping**: the same three addresses are offered what you expect, at the price you expect, for a
      light and a heavy cart (Chapter 13).
- [ ] **Payments**: every method you offer was used once. For cards: test mode is off, the live key and the
      webhook are in, and **Status** shows the provider as good (Chapter 12).

### One real order, start to finish

Place it yourself, with a real card, for a small amount.

- [ ] The *order confirmed* email arrives, from an address on your own domain, and not in spam.
- [ ] The order is *Processing* in **Orders**. The invoice has the right seller details and number.
- [ ] Close the browser straight after paying on a second order. It still becomes *Processing*: the webhook
      works.
- [ ] Record a shipment. The *order shipped* email arrives with its tracking.
- [ ] Refund the order through its screen. The money comes back, and the credit note is issued.

### The law

- [ ] Terms of sale, right of withdrawal, shipping and payment, legal notice and privacy policy are
      **published**, not drafts (Chapter 17).
- [ ] The order button says what your country requires.
- [ ] Prices say whether they include tax.

### The day after

- [ ] Someone reads the mailbox that *the shop's own emails go to*.
- [ ] You know where **Home › Needs you** is, and will open it every morning.
- [ ] There is a backup, and you have restored it once.

## Then open

Switch off *Visitors see "Opening soon"* on the setup's **Review** step. Place one more order as a stranger
would, from a phone, not logged in.

## Why this order

The list goes from what is cheapest to check to what is most expensive to get wrong. A missing picture costs
a sale. A wrong tax rate costs every sale until someone notices. A payment that is taken and never recorded
costs a customer's trust, and that is why the closed-browser test is on the list.
