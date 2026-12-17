# Solution 11. Staff with limited rights

**The need:** several people work in the shop, and not all of them should be able to do everything.

## What the shop has

The shop adds one role to WordPress: **Shop manager**. Know exactly what it is before planning around it.

| | Administrator | Shop manager | Customer |
| --- | --- | --- | --- |
| Everything under **Shop** and **Products** | yes | yes | no |
| Pages, posts and media | yes | yes | no |
| Plugins, themes, users, WordPress's settings | yes | **no** | no |
| Raw HTML and scripts in pages | yes | **no** | no |
| Their own account and orders | yes | yes | yes |

So the line the shop draws is between **running the shop** and **running the site**. A shop manager can
refund an order and change a price. They cannot install a plugin, make another administrator, or put a
script on a page.

**Within the shop, the role is not divided.** There is no built-in role that may see orders and not refund
them, or edit products and not see customers. Whoever is a shop manager can do all of the shop's work.

## The ways

| Way | Gives | Limits |
| --- | --- | --- |
| **Shop manager for staff, Administrator for one or two people** | The site is safe from a staff account | No finer division within the shop |
| **A read-only API key** for a tool or a person who only needs figures | Reading without any way to change | Through a tool or the API, not the admin screens |
| **An assistant with a limited key** | A person works through an assistant that may use only some areas, and asks before what matters | Suits routine tasks, not browsing the admin |
| **A general role-editing plugin** | Roles of your own | The shop's screens ask for one right, *manage the shop*. A role has it or not; such a plugin cannot split it. |

## What we recommend

**Give every person their own account, as Shop manager. Keep Administrator for the one or two people who
maintain the site.** That is the division the shop enforces fully, and it removes the most dangerous
mistakes: a staff account that can install code or create users.

Then, for the finer lines the shop does not draw, use what it does have.

### Accountability in place of restriction

With an account for each person, what the shop records carries a name or a reason:

- **Stock › History** says who changed each count;
- an order's **History** says what happened to it and when, and a note is its author's;
- a change to store credit asks **why**, and keeps the answer;
- the change log records what was changed through an assistant or a key, and by whose.

Shared logins destroy this. Never share one.

### For people who only need to know

An accountant, an investor, a marketing agency: they need numbers, not the admin.

- Send them the **Reports** as files, and the orders **Export** for the period (Manual, Chapters 5 and 11).
- Or give their tool a **Read only** API key (Chapter 21).

Neither can change anything.

### For routine work

A person who only answers "where is my order?" and books shipments can work through an assistant whose key
may use only the *orders* area, with every box under *Ask me first* ticked (Chapter 19, Solution 12). They
cannot reach prices, settings or customers' data beyond the order in front of them.

### For money

Refunds through a payment provider can also be limited *at the provider*: a Stripe restricted key decides
what the shop itself may do there. And store credit and gift cards always record a reason.

## Steps

1. **Users › Add New User** for each person, role **Shop manager**. Their own email, their own password.
2. Turn on two-factor login for administrators and shop managers, with a plugin for it. The shop's rights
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
