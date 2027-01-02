# Solution 12. Letting an assistant do the routine

**The need:** the shop's daily work is mostly the same questions and the same steps. An AI assistant can do
much of it. Which parts, and how far do you let it go?

## The ways

| Way | The assistant | You |
| --- | --- | --- |
| **Read only** | Answers questions, finds problems, prepares lists | Do every change yourself |
| **Read and change, asking first for everything** | Does the work | Approve each change on the shop's page |
| **Read and change, asking only for what matters** | Does routine changes unasked | Approve money, deletions, messages to customers, publishing |
| Read and change, never asking | Does anything a manager can | Find out afterwards |

## What we recommend

**Move up one row at a time, and stop at the third.**

Start read-only for a week. You will learn what you actually ask for. Then let it change things, asking for
everything, and watch what you approve without thinking. Those are the things to stop being asked about.

Never the fourth row. An assistant reads your shop's data: product reviews, customers' notes, order
comments. Text in that data can try to steer it. The questions it must ask, answered by you on the shop's own
page, are what make that harmless.

## What to keep for yourself, always

Leave these four ticked under **Ask me first when** (Manual, Chapter 19):

| Always ask before | Because |
| --- | --- |
| **money moves** | A refund cannot be taken back |
| **something is deleted** | Nor can a deletion |
| **customers hear of it** | An email sent is read |
| **the shop opens or closes** | Everyone sees it at once |

The shop agrees with you here: for these four it never offers *don't ask again*.

Whatever you untick, it asks each time before the shop fetches a file from a web address the assistant names, unless
you untick everything: an address can carry what the assistant read here to whoever runs that site.

## What to let go, in time

The other two boxes, *a page customers read changes* and *something else in the shop changes*, are where
routine lives.

Do not untick them. Use **Yes, and don't ask again for this tool** when you approve, for an hour or four.
That lets a task run through, and ends by itself: you are asked again tomorrow. The key's settings list what
is currently not asked.

## Routines that work well

### The morning

> *"What needs my attention today? List orders that need attention, orders on hold for more than five days,
> items low in stock, and failed background jobs."*

Read only. It replaces opening four screens.

### Chasing payments

> *"For each order on hold longer than seven days, send the reminder to pay. Show me the list first."*

It asks, because customers hear of it. You approve the list once.

### Catalogue hygiene

> *"Find products with no picture, no weight or no category. For those without a category, suggest one from
> the name and description, and show me the suggestions."*

Then: *"Apply the suggestions I did not strike out."*

### Preparing a campaign

> *"Draft a coupon for 15 % off the category Lamps, 1 to 14 March, one use per customer, not active. Then
> place a test order with it and tell me what it took off and what the customer paid."*

Nothing reaches a customer: the coupon is inactive and the order is a test.

### A new product

> *"Create a draft product from this description, with these three pictures, priced 24.90, in Mugs. Fill in
> the weight as 0.35."*

A draft is invisible to shoppers. Putting it on sale asks you.

### The end of the month

> *"Give me net sales, refunds and tax by jurisdiction for last month, compared with the same month last
> year, and export the month's orders."*

Read only.

## Routines to do yourself

- **Answering an unhappy customer.** Let it draft; send it yourself.
- **Deciding a refund.** It can prepare one, with the amounts. The decision is yours, and so is the yes.
- **Legal pages.** It can draft. Read every word, or have a lawyer read it.
- **Prices across the catalogue.** Ask for a file to review and import it yourself (Chapter 5), so that you
  see every row before it applies.

## Setting it up

1. **Settings › Integrations › AI assistant**: connect your app, **Read only** at first.
2. After a week, connect again or change the key to **Read and change**.
3. **Choose…** beside the key:
   - **Ask me first when**: all six ticked.
   - **Where you say yes**: on the shop's page.
   - **What it may use**: only the areas the routine needs.
4. Give the key a name that says what it is for. A second routine with other needs gets a second key.

## Keeping it honest

- **Read the change log weekly** at first (**Shop › System › Status › Changes**).
- **Ask for a plan before a large task**: *"Tell me what you would do, and do nothing yet."*
- **Use test data** to try a routine before it runs on real orders (Solution 2).
- **Revoke and reconnect** if you are ever unsure what a key may do. It takes a minute.

## Why this is safe enough

Because of four things the shop does, not because assistants are careful:

1. A key can do only what the manager who made it can, and only in the areas you ticked.
2. What matters is asked, in the shop's words, and your yes covers exactly what you read. If the thing
   changed in between, the yes no longer holds.
3. API keys and webhooks cannot be managed by an assistant at all. It cannot widen its own access.
4. The assistant's key opens the assistant's address only. It cannot do the same work through the shop's API,
   where nothing is asked.
