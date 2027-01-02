# 16. Emails and forms

**This chapter:** the emails the shop sends, when, and how to change them; and forms, the questions you ask
shoppers on a product or at checkout.

## Who the emails come from

**Settings › Emails › Sender**:

| Field | Says |
| --- | --- |
| **From name** | Whom the customer sees as the sender |
| **From address** | The address the emails come from |
| **The shop's own emails go to** | Where news for you goes, such as a new order |

Use a **From address** on your site's own domain. Mail servers distrust a shop at `example.com` that sends
from an address somewhere else, and such emails land in spam. The **Open** step of the setup warns you about
this, and **Send a test email** there shows whether mail leaves the site at all (Chapter 1).

## The emails

**Emails sent** lists them. The switch says whether an email is sent, and **Edit** opens what it says (below);
one you wrote yourself is marked **The shop's own**. The switches are saved with **Save**.

**To the customer, about an order**

| Email | Sent when |
| --- | --- |
| **Order received (awaiting payment)** | An order is placed and waits for its money |
| **Order confirmed** | It is paid |
| **Items on backorder** | Part of it will come later |
| **Shipment booked, with its tracking** | A parcel is booked with a carrier |
| **Order shipped** | It is on its way |
| **Ready to collect** | A pickup order is waiting |
| **Order completed** | It is done |
| **Reminder to pay** | An order on hold is still unpaid after the days you set |
| **Order cancelled**, **Payment failed**, **Order refunded** | Each as it happens |
| **Note to the customer** | You add a note to an order and tick *Email it to the customer* |
| **New link to the order** | A guest's link to their order has expired and they ask for a new one |

**To shoppers who asked**

| Email | Sent when |
| --- | --- |
| **Cart reminder** | A cart was left at checkout, to those who ticked the box there |
| **Back in stock** | An item they asked about is available again |
| **Welcome to a new account** | An account is made |
| **A gift card, to whom it is for** | A gift card is made or bought |

**To the shop**

| Email | Sent when |
| --- | --- |
| **New order** | An order is placed |
| **An order needs attention** | Something about an order needs a person, such as a disputed payment |
| **Payment failed**, **Refund made** | Each as it happens |
| **Stock runs low** | Daily, listing the items |
| **Tax exemption certificate to check** | A customer sent one |

And to customers about their tax exemption certificate: approved or refused, and a month before it runs out.

No email goes out about a test order, or to a test customer.

### Two timings

- **Remind to pay after (days)**: for orders on hold for a bank transfer or cheque. Not cash on delivery.
- **Remind of a cart left at checkout after (hours)**: sent once, to customers who ticked the box at
  checkout. From then the cart counts as abandoned, for the report (Chapter 11). A test customer's cart is not
  counted, and a test order wins no cart back.

The reminder's link asks before it brings the cart back, so a mail scanner that opens it changes nothing, and only
the customer's own click on the shop's page counts: another site cannot bring a cart into their browser.

**Coupon in the cart reminder** puts a code into that email, and its link puts the code into the cart. Used
with care, it brings people back. Used always, it teaches them to leave the checkout and wait.

## Sending an email again

On an order, **Emails › Send again** sends any of its emails once more (Chapter 6). Use it after correcting an
address, or when a customer says nothing arrived. When an email does not go, the screen says why: the order no
longer has a reason for it (a reminder to pay for an order that is paid, tracking without a shipment, an order made anonymous), it is a test order, its template
failed, or the mail system did not take it.

## Changing what an email says

**Edit** beside an email opens it as it looks, and you write in it. **Emails always sent**, below the table,
holds those you cannot turn off, such as the link to confirm an address; their words are yours to change too.

An email is a subject and a list of **pieces**. Click one to change it, press **Enter** for the next, and use
**Add** to put in another kind:

| Piece | Is |
| --- | --- |
| **Heading**, **Text**, **List** | Words, with their size, colours and place |
| **Picture** | An image of your media library, which may link somewhere |
| **Button** | A place to go: the shop, the order, a page of yours |
| **Columns** | Two or three pieces beside each other |
| **Line**, **Space** | What keeps pieces apart |
| **From the shop** | What the shop fills in: the items ordered, the addresses, the tracking, the invoice's details and such |

- **Insert a value** puts something the shop knows into a text or the subject: the customer's first name, the order's
  number. It shows as a name while you write and as the real thing when the email goes. A text whose values are all
  empty is left out, so "Your note: …" is not sent to someone who wrote none.
- **Your extensions' fields** are among those values. An extension that keeps a courier's note on an order lets you
  write that note into the order's emails.
- **Your extensions' own parts** stand under **Add** too, each with its extension's name, such as the points an order
  earned. They link only to your site and to sites you granted the extension. One that fails is left out, and the email
  still goes.
- **Some things an email cannot go without**: the link that confirms an address, the code of a gift card, what the law
  asks for when an order is confirmed. Leave one out, and the editor says so under **Added when it is sent**, and the shop
  puts it at the end. If you delete a linked picture from the media library or a button has no words for a particular
  customer, the shop adds the original button unless another link in the email still leads there.
- **Preview and test** shows the email as a computer or a phone would, with a real order. **Send me a test** sends it to
  your own address. An order's email shows its customer's address and what they bought, so its preview is for staff who
  may look at orders.
- **Reset** brings the original back.

### The look of them all

**Look › Change the look** sets what every email shares: the logo, the colours, the font, the corners, and the words
at the foot, such as your company's address. The preview beside it shows an email in the new look before you save.

### Under each item of an order

When an extension keeps something about your products, such as how to wash them, **Under each item of an order** lists
it. Tick what customers should see in the emails that show an order's items; a product with nothing there shows nothing.

### In other languages

An email has one layout, and its words in each language. Choose the **Language** at the top of the editor and write over
the words where they stand. What you leave keeps the plugin's own translation, or your words where there is none. The words of another language,
and of the foot in another language, are cleaned exactly as the main language's are, when they are saved and again
when they are read, whoever wrote them.

## Forms

A form is a set of questions for shoppers. **Settings › Forms** lists them; **Add form** makes one.

There are two places a form can be asked, and they mean different things:

| Asked on | The answers | For example |
| --- | --- | --- |
| **The product page** | go with the item bought, and can add to its price | An engraving, a name to print, a logo |
| **Checkout** | go with the order | A purchase order number, a delivery note |

A form stays where it is asked; you cannot move one from the product page to checkout later.

### Setting up a form

- **Name**: for you. Shoppers see the questions.
- **For**: all products, some products, or products in some categories (their subcategories too). A checkout
  form is asked when the cart holds one of those products.
- For a checkout form, **where** it appears: with the billing address, with the shipping address (for orders
  that ship), or with the order note.
- **Order**: forms with lower numbers are asked first.

### Questions

**Add a question**, and choose its **Kind**:

| Kind | Takes |
| --- | --- |
| **Text**, **Long text** | Words, up to **Most characters** |
| **Number** | A number between **Lowest** and **Highest**; optionally whole numbers only |
| **Date** | A day |
| **Choice** | One of the **Choices**, shown as a drop-down list or as buttons |
| **Tick box** | Yes or no. *Has to be ticked* makes it a consent. |
| **File upload** | A file |

Every question has its **Question** text, optional **Help shown under it** and **Placeholder**, and
**Required**.

Two things make forms more than a list of fields:

- **Price added.** On a product form, a question, or a single choice of one, can add to the price of each
  item when answered: *Engraving, +5.00*.
- **Ask it** *always*, or **only when** another question is answered, optionally with certain answers. *Which
  text?* is asked only when *Engraving* is ticked.

### Files from shoppers

For a **File upload** you choose the **files it takes** and the **largest file** (up to 20 MB).

The shop treats what shoppers send with care, as the screen explains: pictures are written again as new
files, and PDFs that run anything are refused. Only shop managers can download what shoppers send, from the
order. **PDFs may hold links to web addresses** decides whether a PDF with a link is accepted; many CVs and
brochures have links, and a link opens only when clicked.

**Shop › System** checks that the shop can take the files its forms ask for.

### Where the answers go

Answers on a product appear with the item in the cart, on the order, in the emails and on the packing
information. Answers at checkout appear on the order under *Other details*. Both can be exported with the
orders (Chapter 5).

## Good practice

- **Send yourself every email once** before opening: place an order and walk it through.
- **Keep the shop's own emails going to a mailbox someone reads.** *An order needs attention* is not sent for
  fun.
- **Ask only what you will use.** Every question at checkout costs orders.
- **Prefer a choice to free text** where the answers are known. Choices can be counted, filtered and priced.
- **Look at a changed email on a phone**, with **Send me a test**, before customers get it.

Next: Chapter 17, *Pages and legal*.
