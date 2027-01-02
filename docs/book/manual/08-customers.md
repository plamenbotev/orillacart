# 8. Customers

**This chapter:** who counts as a customer, accounts and guests, groups, store credit, tax exemptions, the
newsletter, and a person's rights over their data.

## The list and one customer

**Shop › Customers** lists customers with their email, number of orders and the day they first came. Search
by email or name. **View options** chooses the columns; extensions can add their own.

Opening a customer shows:

| Section | Holds |
| --- | --- |
| **Customer** | What they are worth to the shop: spent, paid orders, average order, first and last order, newsletter |
| **Orders** | What they ordered, newest first; an order's number opens it |
| **Notes** | Notes for the shop. The customer does not see them. |
| **Addresses** | The addresses checkout fills in for them; **Add an address** |
| **Store credit** | Their balance, and every change to it |
| **Tax exemptions** | Certificates that free them from tax |
| **Extensions** | What installed extensions keep about them |

The figures count paid orders. Test orders are left out, and a **Test customer** is marked as one.

## Accounts and guests

**Shop › Customers › Accounts and groups** decides how people order:

| Choice | Means |
| --- | --- |
| **Customers may make an account when they order** | Checkout offers an account and does not insist |
| **Customers must log in or make an account to order** | No guest orders |
| **Everyone orders as a guest** | No accounts at all |

The first is right for most shops: an account is a convenience for a returning customer and an obstacle for a
new one.

**A new account takes the orders placed with its email before.** A guest who ordered twice and then makes an
account finds both orders in it, once they have proved the address by following the link emailed to them.
Switched off, an account takes only the order placed while asking for it.

### Who is a customer

A WordPress site has users of many kinds. The shop treats a user as a customer **when every role they have is
ticked** under *Who is a customer*. Whoever has another role is not listed, read or changed as a customer.
Only a role that can do nothing but read is offered there: *Shop customer*, *Subscriber*, or a membership
plugin's role that only reads. *Author*, *Editor*, *Contributor* and the shop's staff roles are never offered. A
user who was given any other right personally is not a customer either, whatever their role.

This matters for safety: your staff's accounts are not part of the customer list, and nothing that acts on
customers can touch them.

## Groups

A group is a name you give to some customers: *Wholesale*, *VIP*, *Staff*. Make one under **Customer groups**
with **Add the group**, and put customers into groups from their details.

By themselves groups do nothing. **Price rules** (Chapter 9) give a group its own prices, and extensions can
read a customer's groups.

## Store credit

Store credit is money the customer has with the shop. They pay with it at checkout when logged in, and a
refund can go to it (Chapter 6).

On the customer's screen, **Add or take off** changes the balance: an amount, with a minus to take off, and a
**Why** that is kept. Below is
the list of every change. Use it for a goodwill gesture, a prize, or a correction.

Store credit is a debt of the shop to the customer. Give it deliberately, and always with a reason.

## Tax exemptions

Some customers do not pay tax on some purchases: a reseller, a charity, a public body. Record the proof on the
customer with **Add an exemption**:

| Field | Says |
| --- | --- |
| **Reason** | Resale, nonprofit, government, other |
| **Certificate number** | As on the document they gave you |
| **Where it holds** | Countries and states, such as `US-TX, US-CA` or `DE`. Empty for everywhere. |
| **Expires after** | Its last day. Empty when it does not expire. |
| **Note** | Anything you want to remember |

From then on, their orders to those places are not taxed while the certificate runs. Chapter 14 covers tax.

## The newsletter

On the same screen as the accounts:

- **Offer the newsletter at checkout and in the account.**
- **Confirm new subscribers by email.** Each sign-up gets a link and counts only once it is followed. Nobody
  can sign up an address that is not theirs, and you can show that each subscriber agreed, as the GDPR
  expects.
- **What customers agree to**: the words beside the box they tick. The box starts unticked, and each sign-up
  keeps the words it agreed to. A sign-up still waiting for its link keeps what was agreed to, where and when,
  however often the box is ticked again; ticking it again elsewhere sends the link once more. In the account,
  the box shows ticked while the sign-up waits, and saving the form leaves it as it is.

Without an add-on for a mailing service, the shop keeps the sign-ups, and **Download them (CSV)** gives you
the list. A mailing list you turn on (again) hears of everyone subscribed and of everyone who unsubscribed,
also while it was off, so nobody who left is mailed by it.

## A person's data

People have a right to know what you hold about them and, within what the law lets you, to have it removed.
The shop takes part in the tools WordPress already has:

- **Tools › Export Personal Data** gives out a person's orders, invoices, addresses, store credit, groups and
  linked assistants, with the rest of what the site holds about them. Notes your staff wrote on an order for
  themselves are not in it.
- **Tools › Erase Personal Data** anonymises their orders and forgets the rest.

Both also ask the plugins and extensions that keep something of people. For an erasure they go first, and the shop erases
its own part only once every one of them says that it is done. When one fails, the request stays open, and the message and
**Shop › Status › Problems** name it. The shop then goes on trying an erasure by itself for several days; press **Erase
Personal Data** again afterwards to close the request. Tell its makers if it keeps failing.

**One that is switched off cannot forget anybody**, so the shop stops and says which: *"Callers" keeps data of people and is
not running*. Switch it on and make the request again. If you no longer need it, delete it together with its data; then
nothing holds the request up. The same happens when you delete a customer's account under **Users**: the account stays until
whoever keeps something of the person can forget it. On a network of sites, a plugin that is on for one site only is asked
once you switch it on for the whole network.

An erasure also empties the extensions' run log, recordings and caches, whomever they were about: nobody can tell which of
their words name the person.

Orders are anonymised, not deleted. The shop must keep its books, so the order stays with its amounts and its
invoice number, and the person disappears from it. Whatever anybody wrote on it goes too: your staff's notes, and the
reasons typed for a refund or a price change. The history still says what the shop did, such as *Refunded 10 EUR*.

For a single order, **More › Erase the customer's details** on the order's screen does the same for that one.

What the shop holds under an email address (a sign-up, a gift card, an add-on's records) goes only when that address is
the one asked for. An order may have another: its buyer typed it, and it may be somebody else's. When someone shows that
a second address is theirs too, make a request for it as well.

WordPress's privacy policy guide (under its **Settings › Privacy**) also receives a suggested section saying
what the shop keeps, for you to put into your policy.

## Good practice

- **Let people order as guests** unless your business truly needs accounts.
- **Keep "Confirm new subscribers by email" on.** It is the difference between a list you may use and one you
  may not.
- **Write a note on the customer** when you agree something special with them by phone.
- **Record exemptions with their expiry.** An exemption that silently outlives its certificate is your tax
  bill.
- **Answer data requests through the Tools screens,** not by editing records by hand. They reach everything,
  including what extensions hold.

Next: Chapter 9, *Coupons, discounts and price rules*.
