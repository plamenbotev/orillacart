# 19. The AI assistant

**This chapter:** connecting an AI assistant such as Claude or ChatGPT to the shop, deciding what it may do,
and working with it safely.

## What it is

The shop can be run by conversation. Connected to it, an assistant can answer *"which orders from this week
are still unpaid?"*, do *"put the mugs on sale at 15 % until Sunday"*, or walk through the whole setup with
you.

Three facts make this safe enough to use on a real shop:

1. **It acts as you, within a role.** When you connect it you choose the staff role it works in, such as
   *Order desk* (Solution 11). It can do what that role allows and what you may do yourself, and nothing
   more. It is shown only the tools of that role. A tool runs the same request the admin's screen sends,
   with the same checks.
2. **It asks before anything that matters.** You decide what "matters" means, below.
3. **Everything it changes is recorded** in the change log, marked as done through the assistant, with the
   name of the key it used. The log is under **Shop › System › Status › Changes**, and behind **Choose…**
   beside the key.

## Connecting

**Settings › Integrations › AI assistant (MCP)** shows the shop's address for assistants, and
instructions for each app: Claude (claude.ai and Claude Desktop), ChatGPT, Claude Code, Cursor and VS Code.

The steps are the same everywhere:

1. Give the app the address shown on the screen.
2. The app sends you to a screen in your shop's admin. Log in.
3. Choose whether it may **only read** or **also change** things.

Your yes then appears under **API keys** as *an app you connected*. **Revoke** there disconnects it.

Logging in this way needs the site on https with pretty permalinks. A client or script that cannot log in
connects with a key instead: make one under **API keys**, choose **An AI assistant (MCP)** under **It is
for**, and the lines to paste are shown with it.

An assistant's key, like an app you connected, opens the assistant's address only. The rest of the shop's API
refuses it. What you choose for the assistant below, such as being asked before a refund, holds at that address;
the API would do the same work unasked, so the assistant's key does not open it.

**Check the connection** tells you whether the shop's side is ready.

Start with **Read only**. An assistant that can read the shop is already useful for questions and reports,
and can change nothing.

## Deciding what it may do

Beside each key, **Choose…** sets four things for the assistant that uses it.

### Ask me first when

Six boxes, all ticked to start:

| It asks before | For example |
| --- | --- |
| **money moves** | A refund, store credit, a price, a tax rate, a customer's group |
| **something is deleted** | A product, a coupon, a tax group |
| **customers hear of it** | An email, a note sent to the customer |
| **the shop opens or closes** | Switching "Opening soon" off |
| **a page customers read goes live, changes or comes down** | The terms, shipping and payment; putting a product on sale; the design of every product page |
| **something else in the shop changes** | Any other change that is not plainly harmless: a rate, a stock count, an extension switched off |

The question says what the call would do, in the shop's own words: a refund with its amount, the order and
the customer, how the money goes back and whether the items return to stock; a setting, from what it is to
what it becomes; a page, with its text and every block in it. It names only what the key's role may look at:
a key that may not look at orders is asked about an order by its number, without the buyer's name.

**A yes covers what you read.** If the thing changed between your reading and the call (the order's items
were edited, a file was changed), the call does not run and the assistant must ask again.

**Switching an extension on asks as long as any box is ticked**: its code may do anything on this list. The question
says what each of its permissions lets it do, and which sites it may send data to.

Untick a box only when you have watched the assistant do that kind of thing often enough to trust it.

### Where you say yes

| Choice | Means |
| --- | --- |
| **On the shop's page** (the default) | The assistant gives you a link to the shop's approval page. You, logged in, read and answer there. |
| **In the app's own window** | The app shows the question and reports your answer |

The first is safer, and the reason is worth understanding. On the shop's page, the yes comes from *you*,
logged in. In the app's window, the app reports the answer, so anything that holds the key could say yes for
you: a script, or an assistant that was steered by text it read in the shop's data, such as a product review.
Choose the app's window only for an app you watch. A call that comes without a key, for example with a
WordPress application password, is always asked on the shop's page.

### Not asking again for a while

For pages and other changes, the approval page also offers *Yes, and don't ask again for this tool* for 15
minutes, an hour or 4 hours. It is never offered for money, deleting, customers hearing of it, or opening the
shop. The key's settings list what is currently not asked, so that you can take it back.

### What it may use

The shop's areas, and each extension's tools, one tick each. An assistant that only helps with products needs
nothing of customers or payments.

A **read** key is offered only the tools that read, whatever else is ticked.

### How the tools are listed

The shop has more than 300 tools, and an app reads the list before it does anything. A new key lists the everyday
ones, for orders, products, stock, customers and reports, and the assistant finds the others by itself when you ask
for something else. Leave it so unless your app sorts through long lists of tools itself, or takes only a few.

## What it can do

Every screen of the admin has its tools: orders, products, customers, stock, tax, shipping, payments, coupons,
reports, emails, settings and the setup. Extensions can add tools of their own.

**The design of the shop's pages.** The assistant can rearrange the blocks of the product, category, brand and tag
pages. Each is one template, so a change shows on every page of that kind. A good way to go about it:

1. Ask it to **try the design on a draft product**. Only that product changes, and you get a link to look at it.
2. If you like it, ask for it on every product. The assistant asks you first, and lists every block.
3. If you change your mind, ask it to **put the original back**.

**The cart, the checkout and the account.** The assistant can move the parts of these pages and put your own words and
pictures between them. Ask for it the same way:

1. *Show me the checkout with the order summary first and a line about our packing.* You get a link to a **copy** of
   the page, with your own cart in it. Only you see it, and its order button is off.
2. Look at it, on your phone too. Open it in the editor to see the parts a visit does not show, such as the empty cart,
   and change what you like.
3. Ask for it on the real page. The assistant asks you first and lists all the page will hold.
4. If you change your mind, ask it to go **back one step**, or to the **original** parts.

It cannot leave out what an order needs: the contact, the addresses, delivery, payment, the totals, the terms and the
order button stay on the checkout, wherever they stand.

The assistant builds pages and product texts from the same blocks: WordPress's layout, text and picture blocks, the
shop's, and add-ons'. Its pictures come from your media library, never from another site; its links may lead anywhere. Blocks of other plugins are yours to add in the editor; the assistant leaves them as they are.

For the templates, an administrator must have connected the assistant, and the theme must be a block theme. It works with blocks alone:
it writes no files and no code, and it cannot touch the header, the footer or the menus.

Some things are left out on purpose. **API keys and webhooks are managed by a person logged in, never by an
assistant.** The assistant cannot give itself more access.

Text the assistant saves as a page or a product description is cleaned of scripts, as a manager's is. It has
read your shop's orders and reviews; its words are treated accordingly.

Three ready-made requests come with the connection: **Set up my shop**, **Review today's orders** and **What
is running low**.

## Trying things out safely

An assistant trying the shop out marks what it makes as **test data**: a test customer, a test order.

Test data is never emailed, whatever its address. A test order takes no invoice number, issues no gift card,
is told to no webhook and no tax service, and is left out of the reports and the exports. The orders list
shows it with a **Test** badge.

Ask the assistant to *show the test data* to count it, and to *remove the test data* when you are done. Open
test orders are cancelled first, so their stock comes back. Sales and real customers are never touched. You
can do both yourself under **Shop › System › Status › Test data**, and make a test order with the tick on
the **Add order** screen (Chapter 6).

## Things to ask

- *"What needs my attention today?"*
- *"List orders on hold for more than five days, with the customer's email."*
- *"Which products have no picture or no weight?"*
- *"Draft a coupon for 10 % off lamps, valid in March, one use per customer. Do not activate it yet."*
- *"Place a test order for two mugs to Sofia and tell me what shipping it was offered."*
- *"Compare this month's net sales with the same month last year, by category."*

## Good practice

- **A key for each app**, named for what uses it. Revoking one then disturbs nothing else.
- **The narrowest role its work needs.** An assistant that answers questions about orders needs *Order
  desk* or *Bookkeeper*, not *Shop manager*.
- **Read only until you need more.**
- **Leave all six boxes ticked** at first, and say yes on the shop's page.
- **Read what you approve.** The question is written to be read, and your yes covers exactly it.
- **Ask for drafts.** "Draft it and show me" costs one more message and saves most mistakes.
- **Look at the change log** now and then, as you would look over a new colleague's work.

Next: Chapter 20, *Shoppers' AI agents*.
