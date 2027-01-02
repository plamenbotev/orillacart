# Solution 11. Staff with limited rights

**The need:** several people work in the shop, and not all of them should be able to do everything.

## What the shop has

The shop divides its work into **rights**, and ships **roles** made of them. You give a person a role on
WordPress's **Users** screen.

| Role | May |
| --- | --- |
| **Shop manager** | Everything under **Shop** and **Products**. Also pages, posts and media, like an editor. |
| **Order desk** | Take, edit, ship and cancel orders; record returns. Look at customers and at the catalog. |
| **Order desk with refunds** | The same, and give money back: refunds, store credit, marking an order paid by hand. |
| **Catalog editor** | Products, stock, price rules, attribute sets, filters, imports. Upload pictures. |
| **Marketer** | Coupons, automatic discounts, gift cards. Look at the catalog and the reports. |
| **Bookkeeper** | The reports, and looking at orders with their invoices and exports. Changes nothing. |

An **Administrator** can do all of it, and runs the site besides: plugins, themes, users. No shop role can
do those, and none but Shop manager can edit the site's pages.

What Shop manager holds of WordPress is a list of the shop's own: pages, posts, media, comments and categories,
and never raw HTML. It is given once, when the role is first made, and does not follow the site's Editor role.
If your site gives its editors more, Shop manager does not get it; what you take from Shop manager stays taken.

The rights behind the roles, each with a way to look and a way to change:

| Right | Covers |
| --- | --- |
| Orders | Orders, shipments, returns, invoices |
| Refunds | Giving money back, store credit, marking paid by hand |
| Customers | Customers, their addresses and notes; exporting and erasing them |
| Catalog | Products, stock, price rules, attribute sets, filters, imports |
| Marketing | Coupons, automatic discounts, gift cards |
| Reports | Home's figures and the reports |
| Settings | Every settings page, payment methods and their keys, Status, background jobs |
| Extensions | Extensions, API keys, webhooks, the assistant's setup |

Three things to know:

- **Whoever may change extensions can do everything.** An extension is code that runs in the shop. Give that
  right only to people you would make a full manager. **System › Status** says how many people hold it.
- **A few things take a full manager:** the change log, removing the test data, the sample data, and saving
  or loading all the settings as one file. Each reaches across every right at once.
- **Home shows figures,** so it opens for those who may see the reports. Others land on their own first
  screen.

A person sees only the menu items of their work. Where a screen shows something they may look at and not
change, the shop refuses the change and says their role does not include it.

## The ways

| Way | Gives | Limits |
| --- | --- | --- |
| **A role for each person's work** | Each account can do its job and no more | The shipped roles are six; a different mix is a role of your own (below) |
| **An API key held to a role** | A tool or an assistant that can do one job | Made by someone who may change extensions |
| **A read-only key** | Reading without any way to change, within its role | Through a tool or the API, not the admin screens |
| **A role of your own** | Any mix of the shop's rights, under **Settings › Advanced › Staff roles** | Made and changed by a full shop manager; holds the shop's rights and those your plugins add to that screen, nothing of WordPress |

## What we recommend

**Give every person their own account, with the narrowest role their work needs. Keep Shop manager and
Administrator for the one or two people who run the shop and the site.**

Start from the shipped roles. Most shops need two or three: an order desk, a catalog editor, and a
bookkeeper for whoever only reads the numbers.

### Keys and assistants get a role too

When you make an API key, or connect an assistant, you choose **Within the role** for it. No role is chosen
for you. The key can then do what that role allows **and** what you may do yourself, checked at every call:

- a key never does more than the person who made it, and loses what they lose;
- change the role later and its keys change with it, at their next call;
- remove the role and its keys can do nothing.

An assistant is shown only the tools of its key's role. An order-desk assistant is never offered "change the
tax rates". A key is also never an administrator of the site, whoever made it: at most a Shop manager. A key
held to Shop manager gets the shop's rights and the role's list of WordPress as the shop ships it, whatever was
added to the role by hand.

A key also says whom it is for, under **It is for**: an app or a script, which calls the shop's API, or an AI
assistant, which reaches the shop only through the assistant's address, where it asks you first (Manual,
Chapters 19 and 21). Neither opens the other's door.

So for a person who only answers "where is my order?" and books shipments: an account as **Order desk**, or
an assistant whose key is held to **Order desk**, with every box under *Ask me first* ticked (Manual,
Chapter 19; Solution 12).

### Accountability as well as restriction

With an account for each person, what the shop records carries a name or a reason:

- **Stock › History** says who changed each count;
- an order's **History** says what happened to it and when, and a note is its author's;
- a change to store credit asks **why**, and keeps the answer;
- the change log (**System › Status › Changes**, for full managers) records every change, by whom, and for a
  key its name and role. Of a change to an order or a customer it names the fields
  and keeps amounts and states, never names, addresses or notes.

Shared logins destroy this. Never share one.

### For people who only need to know

An accountant, an investor, a marketing agency:

- give them an account as **Bookkeeper**; or
- give their tool a **Read only** key held to **Bookkeeper** (Manual, Chapter 21); or
- send them the **Reports** as files (Manual, Chapter 11).

None of these can change anything.

### For money

Only **Order desk with refunds** and **Shop manager** give money back. Refunds through a payment provider
can also be limited *at the provider*: a Stripe restricted key decides what the shop itself may do there.
Store credit and gift cards always record a reason.

## Steps

1. **Users › Add New User** for each person, with the role of their work. Their own email, their own
   password.
2. Turn on two-factor login for everyone who works in the shop, with a plugin for it. The shop's rights
   are only as good as the login.
3. Check **Customers › Accounts and groups › Who is a customer**: staff roles are never customers, so nothing
   that acts on customers touches a staff account.
4. When someone leaves: delete or demote their account the same day, and under **Settings › Integrations**
   revoke the keys they made and the apps they connected.

## What to do if you need more

If your business truly needs a role that can ship and not refund, say so: it is a reasonable thing to want,
and it is not in the shop today. Until then, the honest answer is the one above: separate accounts, the
manager role for the shop, administrators for the site, and a record of who did what.

## Good practice

- **One person, one account.**
- **The fewest administrators you can manage with.**
- **Review the user list every quarter.**
- **Read an order's history when something looks wrong**, before asking anyone.
