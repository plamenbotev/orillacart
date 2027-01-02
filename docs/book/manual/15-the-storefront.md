# 15. The storefront

**This chapter:** what shoppers see, and how you shape it: the shop's pages, its blocks, filters and search,
reviews, wishlists, the store notice, and what the shop tells search engines.

## Pages and blocks

The storefront is made of ordinary WordPress pages that hold the shop's **blocks**. You arrange them in the
editor you use for any page, and your theme decides how they look.

The setup made four pages. **Settings › Pages and legal › Shop pages** says which page each part is on:

| Page | Holds | Without it |
| --- | --- | --- |
| **Shop** | The **Products** block: the catalogue | Nothing is listed |
| **Cart** | The **Cart** block, whose parts you arrange (below) | Products cannot be bought |
| **Checkout** | The **Checkout** block. Receipts are shown there too. | Nobody can order |
| **Account** | The **Customer account** block | Customers cannot log in |

To move a part of the shop to another page, put its block there and choose that page here.

## The blocks

You do not need most of these on the first day: the setup's pages already hold the right ones. They are what
you reach for when you want a page to be different.

**The catalogue**

| Block | Shows |
| --- | --- |
| **Products** | The shop: products with their prices, with the blocks below arranged in and around it |
| **Product filters** | Brands, the shop's filters, price and stock, with how many products each choice leaves |
| **Active filters** | The choices narrowing the list, each removable |
| **Products sort**, **Products count**, **Products pagination** | Sorting, "Showing 13–24 of 57", and the page links |
| **Category links**, **Grid or list switch** | The categories in a row; the choice between cards and rows |
| **Product search** | A search box: in the Products block it searches those products, elsewhere it leads to the shop page |
| **Product categories**, **Product brands** | The categories as pictures, the brands as tiles or a list |
| **Breadcrumbs** | The way to the page: Home › Shop › category › product |

**One product**

| Block | Shows |
| --- | --- |
| **Product card**, **Product row** | What each product shows in a grid, and in a list; the blocks inside are yours to arrange |
| **Single product** | One product anywhere, such as on a landing page |
| **Product title**, **image**, **gallery**, **price**, **short description**, **SKU**, **stock**, **rating** | Each one thing about the product |
| **Add to cart** | The way to buy: stock, choices, quantity, button and wishlist, whose parts you arrange (below) |
| **Product button** | In a list: add to cart, choose options, or details |
| **In the box**, **Back in stock email**, **Wishlist button** | What a bundle holds; the form to hear when a sold-out product is back; the button that saves it for later |
| **Product specifications** | A table of its attributes, weight and size |
| **Product safety** | Who made it, who answers for it in the EU, its part number, barcode, warnings and instructions (Chapter 3). A bundle shows its parts' |
| **Product reviews**, **Product downloads**, **Product share** | Reviews and the form to write one; the files a buyer gets; links to share |
| **Delivery estimate** | By when it arrives, ordered now |
| **Related products** | Products like this one, or its upsells |
| **Recently viewed products** | What this shopper looked at lately |

**Selling more**

| Block | Shows |
| --- | --- |
| **Product promotions** | The promotions that apply to the product, in words: "Buy 2, get 1 free" |
| **Promotion progress** | What the cart still needs for the shop's promotions, nearest first |
| **Free shipping progress** | How much more the cart needs to ship free |
| **Store notice** | A line over the shop's pages |
| **Wishlist** | The products the shopper saved for later |

**Buying, and the rest**

| Block | Shows |
| --- | --- |
| **Mini cart** | The number of items in the cart, for the site's header |
| **Cart**, **Checkout**, **Customer account** | The three pages above |
| **Currency switcher** | Prices in another currency the shop offers (Chapter 18) |
| **Shipping and payment**, **Legal notice**, **Withdraw from contract** | Pages the law asks for, kept up to date from your settings (Chapter 17) |
| **Extension page** | A page that an extension brings (Chapter 21) |

### Arranging the product list

Edit the shop page and click the Products block. Its settings say which products it lists, how many to a page, how
many columns, and whether they start as a grid or a list. Everything you see is a block inside it: the category
links, the search, the sorting, the filters, how many there are, the grid or list switch and the page links. The
filters fold behind a button, so that the products come first; on a wide screen, a column at the side shows them open.
Move the blocks, put them in columns, or delete the ones you do not want.

1. **Products found** holds the **Product card**, for the grid, and the **Product row**, for the list. Its toolbar
   chooses which one you arrange. Every product is shown the same way: change one, and all change.
2. **Nothing found** is what shoppers see when nothing matches. Put any blocks in it, such as your best sellers or a
   way to reach you.
3. For filters in a column at the side, add the pattern *Shop with filters at the side*, in the category *Shop*.

The sorting, the filters and the other choices also work outside the Products block, in a sidebar of your theme for
example. They then follow the first Products block of the page. The pages of categories, brands and tags show their
products as your shop page does.

### Arranging the product page

A theme made of blocks shows a product by the template *Product*, which you edit in Appearance > Editor > Templates.
Each thing on the page is a block: the pictures, the price, the SKU, the delivery estimate, the reviews. Move or
delete them as you like, or add others.

The **Add to cart** block holds the form that buys the product: the stock, the choices, what you ask for a
personalised product, the quantity, the button and the wishlist. Arrange those inside it, and put your own words
between them, such as "Ships today". Up to eight options of a choice show as buttons, those that cannot be had struck
through; more are a list. The choices, the personalisation and the button cannot be deleted, as nobody
could buy without them. Without the quantity, shoppers buy one at a time.

An older theme, not made of blocks, shows the product's name, large picture and description itself; the shop puts
the same blocks under them. To arrange those pages, use a theme made of blocks.

### Arranging the cart

The Cart block holds two arrangements: the **Cart with items** and the **Empty cart**. Edit the cart page, click the
cart, and choose in its toolbar which of the two you see. Shoppers see the one that fits their cart.

1. In **Cart with items** you find the shop's parts: *Cart items*, with their pictures, and *Cart coupons* on the
   left; on the right, on a quiet ground, *Cart totals*, *Cart notices* and *Cart buttons*; *Products to add* below.
   On a phone they stand under each other. Move them, change the columns, remove the ones you do not want, and put
   any other block between them: a picture, your delivery times, an extension's block. The editor draws them from an
   example, not from a real cart.
2. **Empty cart** holds ordinary blocks. Write your own words, or put a **Products** block there.
3. **Start again**, in the sidebar of each of the two, puts back the shop's own arrangement.

An extension may bring a block that takes its place by itself, on the cart, the checkout, the order's page or a
product's page. In the editor it is a block like the others: move it or remove it. A removed one does not come back.

Keep *Cart items* and *Cart buttons*: without them a shopper cannot change the cart or go on to the checkout. A cart
page you never arranged stays as the shop has it, and gets the improvements of later versions.

### Arranging the checkout

Edit the checkout page and click the Checkout block. Its toolbar chooses between **Checkout**, the form, and **Order
placed**, what a customer sees after buying.

The form starts as two columns. On the left are *Checkout contact*, *Billing address*, *Business details*, *Shipping
address*, *Shipping choice*, *Order note*, *Further questions*, *Payment choice* and *Account at checkout*; on the
right, on a quiet ground that stays in sight, *Checkout items*, *Checkout coupon code*, *Checkout gift card*,
*Checkout totals*, *Terms of sale* and the *Order button*. Move them, change the columns, and put your own blocks between them: how you pack, a line on safe
payment, an extension's block.

- You can remove *Business details*, *Order note*, *Checkout coupon code* and *Checkout gift card*. **An order needs
  all the others**, so the editor keeps you from removing them.
- If one is missing all the same, because you removed the column it was in or hid it, the editor says which, and
  shoppers still see it just above the order button. Your shop keeps taking orders.
- What each part asks is decided in your settings, not here: whether terms are accepted, whether accounts are made,
  which words the order button has (Chapter 17), your own questions.

### Arranging the page of an order

After buying, a customer sees their order on the checkout page, and comes back to it from the links in your emails.
Edit the checkout page, click the Checkout block, and choose **Order placed** in its toolbar.

You find the parts of an order: *Thank you*, *Order facts*, *Order notices*, *Pay now*, *Order downloads*, *Order
items*, *Order totals*, *Order messages*, *Order addresses*, *Order delivery*, *Order returns*, *Order answers* and
*Order again*. Move or remove them, and put your own blocks between them: how you pack, when it arrives, a question
to answer. A part with nothing to say for an order, such as *Order downloads* for one without files, shows nothing.

*Order items* and *Order totals* stand together, looking as they did at the checkout.

Keep *Pay now* and *Order notices*: they are how a customer pays an order that still waits for its money.

In their account, customers see the same parts. They are arranged there, on the account page.

### Arranging the account

Edit the account page and click the Customer account block. Its toolbar chooses between **Logged out**, what a
visitor sees, and **Logged in**, what a customer does.

1. **Logged out** has *Log in*, *Make an account*, *Find an order* and the wishlist, where visitors keep one.
2. **Logged in** has the *Account menu* and the *Account sections*. Put them in two columns if you want the menu at
   the side.
3. Click *Account sections* and choose a section in its toolbar: **Orders**, **One order**, **Downloads**,
   **Addresses**, **Emails**, **Wishlist**, **Assistants** or **Tax exemption**. Each has its own blocks, and a
   customer sees the section they pick in the menu.

A part works in any section: put the *Address book* under the *Order list*, if you like. **One order** holds the
parts of an order that the checkout page has too, arranged by themselves: a line on returns here, a thank-you there.

Keep *Log in* and the *Account menu*: without them customers get neither in nor from one section to another.

## Filters

**Products › Attributes and filters › Filters and search** decides what shoppers can narrow the shop by.

A **shop filter** covers one or more attributes: a filter *Size* that covers the attribute *Size* of every set
that has one. **Add filter**, name it, choose the attributes it covers, and give it its place in the order.

Three things the shop does by itself:

- Each choice shows **how many products it leaves**, so a shopper never clicks into an empty list.
- A filter shows only where the products in view have values for it. Lamps are not asked for a size.
- With **Leave out a shop filter with a single value** (under **Settings › Storefront › Shoppers**), a filter
  that would narrow nothing is not shown.

Every category offers the shop's filters in their order, unless it chooses its own on its edit screen under
**Products › Categories**.

## Search

On the same screen, **Search with** chooses what answers the search box:

| Choice | For |
| --- | --- |
| **The shop's database (no setup)** | Most shops |
| **OpenSearch (typos forgiven, for big catalogs)** | Large catalogues, with a search server of your own |

The site's administrator enters where OpenSearch is, and the shop tests the address before it switches. The shop
calls a public address only. A search server on the web server's own network (a private address, or the same
machine) is saved by whoever runs the server: on a single site that is its administrator, on a network of sites
the network's administrator. Once saved there, a site's administrator may switch between it and the database,
but a changed address is held to public ones again.

The screen says how many products are waiting to be indexed. **Rebuild the index** starts it afresh; you
should rarely need it.

## Reviews

**Settings › Storefront › Reviews**: who may review products.

| Choice | Means |
| --- | --- |
| **Anyone may review; reviews from buyers are marked** | Open, with a *verified buyer* mark |
| **Only customers who bought the product** | Verified buyers only |
| **No reviews** | None |

A verified buyer is a customer who bought the product, known by their account or by the link in their
order's emails. Bought means an order that was paid and not cancelled or failed; a test order never counts. An
order refunded in full still does: the customer had the product, and may say why it went back.

Reviews are WordPress comments. WordPress's **Settings › Discussion** decides whether they wait for your
approval, the **Comments** screen is where you approve and answer them, and a product's *Allow comments* box
turns its reviews on or off.

## What shoppers keep

**Settings › Storefront › Shoppers**:

- **Who may keep a wishlist**: everyone (a visitor's wishlist stays in their browser and joins their account
  when they log in), customers with an account, or nobody.
- **Show the products a shopper viewed lately**: under each product, and wherever the *Recently viewed
  products* block is. Their browser keeps the list; the shop does not.

## The store notice

**Settings › Storefront › Store notice** is a line over the shop's pages: *Free delivery this week.*

1. Tick **Show a notice over the shop's pages** and write the **Notice** (up to 300 characters).
2. Optionally give it a **Link** (an address starting with `https://`, or with `/` for a page of this site)
   and a **Link text**.
3. **Shoppers may close it**: their browser remembers, until the notice changes.

It appears wherever the **Store notice** block is. Add that block to the site's header once, in the Site
Editor; from then on you only change the words here.

## Search engines and sharing

**Settings › Storefront › Search engines and sharing**:

- **Describe products to search engines**: structured data with the price, stock, barcode, brand, stars and
  reviews, which is what earns the rich results in Google and others. Leave it on.
- **Link previews on social sites and in chat apps**: *Unless an SEO plugin adds them* (the safe choice),
  *Always*, or *Never*.
- **Send the shop's events to Google Tag Manager**: products viewed, added to the cart, checkouts begun and
  orders placed, as Google Analytics 4 ecommerce events. The Tag Manager container itself comes from its own
  plugin.

## Selling without a checkout

Under **Settings › General › Selling**:

- **Catalog only: show products, take no orders.**
- **Hide prices; shoppers ask for them.** A product can show its price anyway (Chapter 3).
- **Minimum order**: the least the items must come to. The cart says how much more is needed.

## The look

How the shop looks is your theme's work. The shop's pages are made of blocks, so a block theme's Site Editor
can rearrange the product page, the product card and the header as it does any other template.

Your AI assistant can rearrange the product, category, brand and tag pages too, and try a design on one draft
product first (Chapter 19).

Developers can go further: a theme may replace the shop's templates, and an extension may add to its pages, as
plain HTML or in a frame of its own (Part III, Lessons 10 and 19).

## Good practice

- **Put the Mini cart and the Product search in the header**, on every page.
- **Add "Free shipping progress" to the cart** when you offer free shipping from an amount.
- **Keep the filters few and in the order shoppers think**: size before material.
- **Answer reviews, the bad ones first.** The answer is read by everyone who comes after.
- **Look at your shop on a phone** after every change to a page. Most of your shoppers are on one.

Next: Chapter 16, *Emails and forms*.
