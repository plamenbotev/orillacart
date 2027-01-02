# Solution 2. Trying things without consequences

**The need:** to try a new shipping rate, a coupon, an extension or a change to an email on the real shop,
without emailing anyone, without using an invoice number, and without the trial showing up in the reports.

## The ways

| Way | Good for | The cost |
| --- | --- | --- |
| **A copy of the site** (staging) | Anything risky: an update, a new theme, a large import | Must be made and kept; it is not the real shop, so some things differ |
| **Real orders, cancelled afterwards** | Nothing, really | Each is counted until cancelled, emails the address it was placed with, and a paid one takes an invoice number for good |
| **Test data on the real shop** | Everything about an *order*: prices, tax, shipping, discounts, an extension's rules | The order is taken by you in the admin, not placed at the storefront's checkout |
| **Test mode of the payment provider** | The payment itself | While it is on, nobody can pay for real: not for a shop that is open |

**We recommend test data for everyday trials, a copy of the site for anything that changes the shop itself,
and the provider's test mode only before opening.** They answer different questions, and one does not
replace another.

## Test data

A customer or an order can be *marked as a test* when it is made. The mark cannot be added later, and so a
real sale can never be turned into test data and removed.

What the mark does:

| A test order | A real order |
| --- | --- |
| Sends no email, to anyone | Emails the customer and the shop |
| Takes no invoice number | Takes the next one |
| Issues no gift card | Issues the cards it bought |
| Is told to no webhook and no tax service | Is told to all |
| Is left out of reports, lifetime values and exports | Is counted |
| Shows a **Test** badge | |

Every order of a test customer is a test order, from checkout too. On a network of sites there are no test
customers, since its users belong to the whole network: try the shop there with test orders, which need no account.

### Making it

**In the admin:** **Shop › Orders › Add order**, fill in the customer and the items as for any order you take
yourself, and tick **A test order** before **Create the order**. Tick **Already paid** as well to see what a
paid order does. The order is priced as checkout would price it: taxes, shipping, discounts, and the rules of
your extensions.

**Shop › System › Status › Test data** says how many test orders and test customers there are, and **Remove
the test data** removes them all.

**With an assistant** (Manual, Chapter 19), ask in words:

- *"Make a test customer in Sofia."*
- *"Place a test order for two Ceramic Mugs for that customer, shipped by courier, and show me the totals."*
- *"Place a test order with the coupon SPRING10 and tell me what it took off."*
- *"Show me the test data."*
- *"Remove the test data."*

Removing gives back the stock each test order still holds, paid or not, cancelling those still open, then
removes them and the test customers. Sales and real customers are never touched.

### An extra guard

No email is ever sent to an address that cannot be delivered: `example.com`, `example.org`, and names ending
in `.test`, `.example` or `.invalid`. Use such addresses for anything you try, and a mistake stays harmless
even where the mark is missing.

## For an extension

An extension's own tests go further still: what a test creates is undone when the test ends, whether it
passed or failed (Part III, Lesson 16). Test an extension's rules there, and its whole behaviour with a test
order.

## A copy of the site

Use a copy when you change the shop and not only its data: updating, switching themes, importing thousands
of products, moving servers.

On the copy:

1. Switch card payments to test mode at once.
2. Change the **From address** of the emails to one of yours, or stop the copy from sending mail. A copy of
   a live shop holds real customers' addresses.
3. Remove webhooks and revoke API keys on the copy, so that it does not tell your real warehouse about
   orders that do not exist.

## Why not just place an order and cancel it

Because the shop cannot know you did not mean it. It emails, it counts, and if the order is paid it issues
an invoice whose number then stays in the series for ever. Three trial orders are three numbers your
accountant will ask about.
