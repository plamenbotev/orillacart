# 12. Payments

**This chapter:** the ways a customer can pay, how to set each up, how to go live safely, and what the shop
does when a payment is late, fails or is disputed.

## The methods

**Settings › Payments** lists the payment methods, in the order checkout shows them, each with the
countries it serves and its fee. The switch turns a method on or off at once, and the arrows at the end of its
row move it up or down.

| Method | The customer | The order |
| --- | --- | --- |
| **Bank transfer** | gets your bank details and pays from their bank | waits *On hold* until you **Mark as paid** |
| **Cheque** | sends a cheque | waits *On hold* likewise |
| **Cash on delivery** | pays the courier | waits for the delivery |
| **Card (Stripe)** | pays on Stripe's page | is marked paid by Stripe |
| **PayPal** | pays at PayPal | is marked paid by PayPal |

Extensions can add methods of their own, such as paying on account (Part II).

The rule at the top of the screen says who sees what: **checkout offers the methods that are on and serve
the customer's billing country, in this order.**

## What every method has

Open a method to set it up. All of them have:

| Field | Says |
| --- | --- |
| **Active** | Whether checkout offers it: the same as the switch in the list |
| **Name at checkout** | What the customer reads |
| **Instructions at checkout** | Shown when the method is chosen, such as your bank details for a transfer |
| **Note on the receipt** | Printed on the order's confirmation |
| **Billing countries** | Picked by name, or by a code such as `BG`. Empty for every country. |
| **Fee** | A **Fixed amount**, a **Percentage** of the items and shipping, or both. Leave both at 0 for none. |
| **Name in the totals** | What the fee is called, such as *Cash on delivery fee* |

The fee is what an order paid this way pays besides its items and shipping, and it is taxed at the default
tax group. Before charging a fee for a way of paying, check that your country allows it; many do not for
cards.

Each method says whether **Checkout offers it** or **Checkout does not offer it**, with the reason: a missing
key, for example. A method that is *Not ready* is never offered, however active.

## Cards, through Stripe

You need a Stripe account. Then:

1. **Secret key**: from *Developers → API keys* in the Stripe dashboard. Either the secret key (`sk_…`), or
   better, a restricted key (`rk_…`) that may write Checkout Sessions and Refunds, read the account's details
   (so the shop learns which Stripe account it is of), and nothing else.
2. **Test the keys** tells you at once whether Stripe accepts them, and learns which Stripe account the key
   belongs to.
3. **Webhook signing secret** (`whsec_…`): in Stripe, add an endpoint at the **Webhook address** the screen
   shows, with the events the screen lists, and paste the signing secret here.

The customer pays on Stripe's own page and comes back to the shop. Where your prices include tax, a note beside
the pay button says how much is inside, unless a gift card paid a part. Card numbers never touch your site.

### Why the webhook matters

A customer pays, and closes the browser before coming back. Without the webhook, the shop never learns that
the money arrived. With it, Stripe tells the shop directly, whatever the customer does next. The webhook is
also how the shop hears of refunds made in the Stripe dashboard and of disputes.

**Live payments need the webhook.** Do not skip it.

### Test mode

Tick **Test mode** and enter a test key (`sk_test_…`). Stripe then accepts its test card numbers and moves no
money. Use it to try the whole path before opening.

While test mode is on, the screen warns you: *customers cannot pay for real*. Going live means unticking it
**and** entering the live key **and** the live webhook signing secret. They are three different values from
the test ones.

Each payment remembers the mode, and the Stripe account its key belongs to, that it was made in. If you switch
to test mode, or move the shop to another Stripe account, the shop leaves the earlier payments alone: it does not
read them as gone, and it refunds them only once the settings point back there. A new key of the same account
(one you rolled) changes nothing. The shop asks Stripe once for each key which account it belongs to; while
Stripe cannot be asked, a new key takes no payments and no refunds: the shop says so rather than guess. Press
**Test the keys** after entering a new key, and try again.

## PayPal

1. **Client ID** and **Secret**: from your REST app at developer.paypal.com.
2. **Sandbox**: PayPal's test mode, with sandbox credentials.
3. **Webhook ID**: needed for live payments. Through it PayPal tells the shop of payments by customers who
   closed the window before coming back, of reviews, of refunds made at PayPal, of reversals and of disputes.

## Paying offline

Bank transfer, cheque and cash on delivery need no provider. Put what the customer must know into
**Instructions at checkout**: for a transfer, the account holder, the bank and the IBAN, and that they should
quote the order number.

Such orders wait *On hold*, holding their stock. Three settings under **Settings › General › Orders and
returns** keep that under control:

| Setting | Does |
| --- | --- |
| **Cancel unpaid orders after (days)** | Cancels orders on hold for a bank transfer or cheque. Their stock sells again and the customer is told. Cash on delivery waits. |
| **Unpaid orders a shopper may have at once** | A shopper with this many unpaid orders waits for them to be paid or cancelled before ordering again |
| **A guest ordering from where that many wait** | Is asked to confirm their email by a link, or is refused |

The last two exist because an unpaid order holds stock. Without a limit, one person could empty your shelves
by placing orders they never pay for.

## When a payment does not go as planned

| What happened | The shop |
| --- | --- |
| The customer's card is refused | marks the order **Failed** and sends the *Payment failed* email. The customer can pay again from their order's page, for the same order at the same price, unless a catalog price changed since; a unit price you set on the order stands. |
| The customer never finished paying | the order stays *Pending payment*; when the provider says the attempt has expired, it fails |
| A bank transfer does not arrive | the order stays *On hold*; send the *Reminder to pay*, and it is cancelled after the days you set |
| The amount paid is not the order's amount | the order **needs attention** and is not treated as paid until you have looked |
| Money comes for a payment the customer had given up, after you changed the order's items | it pays the order only when it covers what the order asks now. If it is less, the order **needs attention**, stays unpaid, and gives nothing a paid order gives (no gift card, no download): ask for the rest and mark the order paid, or give the money back at the provider. If it is more, the order is paid and **needs attention**: give the difference back. |
| The customer disputes the payment with their bank (a chargeback) | the order **needs attention** and the shop is emailed. Answer the dispute at the provider, within their deadline. |
| A refund is made at the provider, not in the shop | the shop hears of it through the webhook and records it on the order |
| The customer paid twice (a payment left open, finished after paying again) | the order **needs attention**. Give the second payment back at the provider: the shop records it against that payment and leaves the order as it was. A refund from the order always goes back through the payment that paid it. |
| A refund's answer never came from the provider | the refund waits. Try it again from the order: it is never sent twice. After a day, the shop first asks the provider whether it made it (Stripe and PayPal can say); the hourly check asks too. |

Orders that need attention are one press away: **Shop › Orders › Needs attention**, and **Home** counts them.

If a disputed order bought gift cards, the shop warns you that the cards still spend while the money may go
back, so that you can disable them until the dispute is settled.

## Going live: a checklist

1. Live key entered, **Test mode** unticked.
2. Live webhook signing secret (Stripe) or webhook ID (PayPal) entered.
3. **Shop › System** shows the provider as good.
4. One real order placed with a real card for a small amount, paid, seen as *Processing*, and refunded
   through the order. The refund arrives.
5. Close the browser halfway through a second payment, right after paying. The order still becomes
   *Processing*. That proves the webhook.

## Good practice

- **Use a restricted Stripe key.** If it ever leaks, it can do little.
- **Never share keys by email or chat.** The shop keeps them sealed and never shows them again in full.
- **Offer at least one way to pay that needs no card.** Some customers have none, and some businesses pay
  only by transfer.
- **Put the method most of your customers use first.**
- **Read "Needs attention" every day.** A dispute has a deadline, and it is the provider's, not yours.

Next: Chapter 13, *Shipping*.
