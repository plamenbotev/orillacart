# 1. A shop in an afternoon

**This chapter:** from an empty WordPress site to a shop that has taken its first order. Every later chapter
goes deeper into one of the things you will touch here.

## What you need

- A WordPress site, version 6.7 or newer, on PHP 8.5.
- The OrillaCart plugin, installed and activated like any other plugin (**Plugins › Add Plugin › Upload
  Plugin**).
- About the business: its legal name and address, its tax number if it has one, and how it wants to be paid.

After activation the WordPress menu has two new entries: **Shop**, where you run the business, and
**Products**, where the catalogue is. The shop has also made the pages shoppers need: *Shop*, *Cart*,
*Checkout* and *My account*.

## The setup steps

Open **Shop › Setup**. The screen is called **Set up the shop**, and it asks its questions in ten steps. Each
step ends with **Save and go on**; **Back** returns to the one before. A step you have answered is marked
*answered*, and you can return to any of them later: nothing here is final.

| Step | Asks | Good to know |
| --- | --- | --- |
| **Your business** | Legal name, address, country, currency, an email and phone for customers, VAT or tax number, company registration | Asked once: invoices and the legal notice both use it. An EU VAT number is checked with the EU. |
| **Customers** | Who buys (consumers, businesses, both) and where the shop sells (its own country, Europe, everywhere, or countries you name) | Checkout takes addresses only where you sell. |
| **Tax** | What the law of your country needs to know | The questions depend on the country. A shop in the United States is asked in which states it collects sales tax. |
| **Shipping** | What checkout calls the delivery, and its price: one price, a price that is free from an amount, by weight, or no shipping | You can also let customers collect their orders, with a place, address and opening hours. |
| **Payments** | Bank transfer, cash on delivery, cheque, cards through Stripe, PayPal | Card payments can be switched on in *test mode* first; see below. |
| **Legal** | Whether to draft the legal pages the shop lacks, whether checkout asks customers to accept the terms, and what the order button says | The drafts are a starting point, not legal advice. |
| **Emails** | Who the shop's emails come from, and where news of new orders goes | Use an address on the site's own domain, or the emails may land in spam. |
| **Products** | Add a first product, import a file of products, or try eight sample products | The samples go again with one click. |
| **Review** | Shows what the answers changed, and one switch: *Visitors see "Opening soon" until I open the shop* | Leave it on while you build. |
| **Open** | What still stops the shop from selling, and what is only advised | Each item has **Put it right**, which takes you to the place. |

The answers are ordinary settings. Everything you say here can be changed later on the screens under
**Shop › Settings**, where **Set up the shop** brings you back to these steps.

The settings are a list at the side, grouped by what they are about: your shop, selling, messages and forms,
connections and tools. Not sure where something is? Type a word of it in **Find a setting** above the list, such as
“stock” or “invoice”: a result opens the right screen at that setting. **Save** appears at the bottom of the window
once you change something. Everything about your products, from stock to price rules, filters and imports, is under
**Products**.

## While you build: "Opening soon"

With the switch on the **Review** step on, visitors see an *Opening soon* notice instead of the shop. You,
signed in as its manager, see the shop as it will be. Build, look, correct; open when it is right.

## Your first product

Go to **Products › Add new product**.

1. Type the name where the editor says to add a title, and a description below it.
2. In the **Product data** box under the editor, open **Price and tax** and enter a **Price**.
3. Open **Stock** and choose **Always available**, unless you want the shop to count pieces (Chapter 4).
4. In the sidebar, set a **Featured image** and tick a category.
5. Press **Save product details** in the box, then publish with the button at the top right.

Open **View product** to see it as a shopper will. Chapter 3 covers everything else a product can have.

## Your first order

Place an order the way a customer would: open the *Shop* page, add the product to the cart, go to checkout,
fill in an address and choose how to pay.

- **Paying offline** (bank transfer, cheque, cash on delivery) needs nothing else. The order is placed and
  waits *On hold* for the money.
- **Paying by card without real money**: in the Payments step, enter your Stripe *test* key and tick **Test
  mode**. Stripe then accepts its test card numbers and moves no money. PayPal has the same under **Sandbox**.

Then open **Shop › Orders**. Your order is at the top. Open it and follow it through: mark it paid, ship it,
complete it (Chapter 6). Look at the emails that arrived on the way (Chapter 16).

> **An order you place at checkout to try the shop is a real order.** It is counted in the reports like any
> other, and once paid it takes an invoice number. To try things without that, make a **test order**: in
> **Shop › Orders › Add order**, tick **A test order**. It sends no email, takes no invoice number and is left
> out of the reports. When you are done, **Shop › System › Status › Test data** removes every test order in
> one step. Use the checkout for the one real order that proves the whole path, and test orders for the rest.

## Opening

Go back to **Shop › Setup › Open**. When it says *Nothing stops the shop from selling*, switch off "Opening
soon" on the **Review** step. The **Open** step then says *The shop is open*.

Read the *Advised* list first. These are the things most often forgotten:

- emails that come from an address on another domain;
- terms of sale that are still a draft;
- no published privacy policy (WordPress keeps that under WordPress's **Settings › Privacy**).

**Send a test email** on the same step tells you whether the site can send mail at all. Do this before the
first customer does it for you.

## Before real customers arrive

- **Turn off test mode** for cards and enter the live key and the webhook signing secret (Chapter 12). While
  test mode is on, customers cannot pay for real.
- **Place one real order** with a real card for a small amount, and refund it. It proves the whole path.
- **Read your legal pages** or have a lawyer read them (Chapter 17).
- **Look at Shop › System.** It checks what the shop needs from the server and says in plain words what is
  worth a look (Chapter 22).

Next: Chapter 2, *Home*.
