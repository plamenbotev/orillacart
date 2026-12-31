# 86. The storefront laid out in blocks

Status: agreed with the owner (2026-12-23), built. PLAN 1341–1348.

The owner asked that no page of the storefront rely on Twig for its layout, so that the block editor has its full
power over all of them.

## Today

A product's page is made of blocks (design 50), and so are the pages of a category, a brand and a tag. The other
pages are one block each, and a Twig template inside it decides everything: what shows, in which order, in which
columns. The editor can put something above or below the cart, and nothing inside it.

| Page | Laid out by |
| --- | --- |
| Cart | `cart.html.twig` |
| Checkout | `checkout.html.twig`, `_checkout_summary.html.twig` |
| The order, after buying and in the account | `receipt.html.twig` |
| Account | `account.html.twig` |
| Product list | `products.html.twig`, with on/off settings for its parts; the cards of the grid may be blocks |
| Buying box | `_product_form.html.twig`, inside the Add to cart block |
| Product, in a classic theme | `product.html.twig` |

## The rule

**Blocks say what is where; Twig writes one part's HTML.** A template draws a single part (the table of items, the
address fields, a price) and never places one part beside another. Emails and invoices are not pages of the site:
they stay in Twig as they are.

## How a page is made

**A container and its parts.** The page's block (`orillacart/cart`) holds the others. It reads the data once, and
its parts draw from what it read. A part outside its container draws nothing on the site and says so in the editor.
Between the parts the owner puts whatever they like: columns, text, pictures, an extension's block.

**States.** A page that shows different things at different times has a block for each, and the editor switches
between them: the cart with items and the empty cart; the checkout, the order placed, and a link that expired; the
account's log-in and each of its sections. Only the state that is shown is rendered
(`skip_inner_blocks`): the others cost no query, and their contents are not in the page.

**One owner for each default layout.** It is written once, as blocks, in the plugin (`HoldsBlocks::layout()`). A
page whose block holds nothing shows it, and a new shop's pages are made so; the editor starts from it, and its
"Start again" puts it back; a classic theme's product page is drawn from it. So a page nobody changed follows the
plugin's later versions. A state the page does not hold, as an import may leave it, is drawn from it too.

## The parts

| Page | Blocks inside |
| --- | --- |
| Cart | Items · totals · coupon · notices (least order, free shipping, refusals) · to the checkout · products to add. Empty: any blocks |
| Checkout | Contact · billing address · shipping address · business details · further fields · note · account · way of shipping · way of paying · items · totals · coupon and gift card · terms · order button |
| Order | Facts · pay now · downloads · items and totals · addresses · shipments and delivery · messages · invoices · returns · order again |
| Account | Log in · make an account · find an order; menu; orders, order, downloads, addresses, emails, wishlist, assistants, tax exemption |
| Product list | Category links, search, sorting, filters, chosen filters, count, pages (most are blocks already) · grid or list switch · the products, whose card and row are both blocks · nothing found: any blocks |
| Buying box | Stock · choices · personalisation · quantity · button · wishlist; beside it on the page: in the box, SKU, back in stock email, files |

The Products block's on/off settings go: a part is there when its block is.

## What a layout cannot break

- **A checkout that takes orders.** The contact, the addresses, the ways of shipping and paying, the items, the
  totals, the terms and the order button can be moved and styled, not removed. The editor locks them; the server
  holds the rule, as a layout may come from an import or a script, and a part may go with its column or be hidden: a
  missing part is put back just above the order button, and the editor says which. (Its default place cannot be
  found among an owner's own blocks. Site Health was to say it too; the editor, where it is put right, is enough.) A part the shop's settings switch off still shows nothing.
- **The law's order button.** Its words come from the shop's legal settings, and the block has no setting for them.
- **What a request may do.** The form, its protections and the prices belong to the container and the server. A
  layout is never asked what an order costs or which fields it must have.
- **Private pages stay private.** The container marks the page as not to be cached, as the blocks do today.
- **Labels and errors.** Each part keeps the labels, the messages and the focus of its fields, whatever is around it.
  When a shipping or payment choice is refused, focus goes to the chosen option, or to the first available one
  when none is chosen, with the error as part of its description. If none is available, the message itself receives focus. Changing the choice clears that
  error and keeps the help text and any separate error on the delivery date. Hidden groups leave their message
  to the form's alert.

## The script

It replaced a region of the page, such as `checkout-summary`, after each change. Each part of a page in blocks is
marked (`PartOfPage`); one request brings the page, and each part is replaced by its new copy, while what is between
them stays. When the page shows another state now, or other parts, all of the region is replaced. What the shopper typed is
in parts that are not replaced. The page announces a new total once, not each part. An extension's part on
the checkout ([design 87](87-extensions-on-the-checkout.md)) is built on this.

## Add-ons and extensions

- **Their blocks** go anywhere in a page, the cart and the checkout included, and one may ask to be placed beside a
  part of the shop's by itself (WordPress's block hooks); the owner can move or remove it.
- **The slots** (`cart_before`, `checkout_after_billing`, …) stay, each drawn by the container or the part it
  belongs to.
- **Overrides are of a part.** A theme or an extension may replace the template of a part, not of a page. No shop is
  live yet, so nothing is kept or reported for overrides of the old pages.
- **The assistant** can arrange the product list and the buying box with the tools it has. The cart, the checkout
  and the account came later, with a copy to look at first
  ([design 92](92-the-assistant-arranges-the-cart-and-checkout.md)).

## Built in this order

Each step is whole by itself: blocks, editor, default layout, script, tests, the page of the book, and the old
template deleted.

1. **The base and the cart** (1341, done): containers, states, default layouts, regions. The cart is the smallest page
   that needs all four.
2. **The order** (1342, done), which the checkout and the account both show. It is arranged in each by
   itself.
3. **The checkout** (1343, done), with the parts that cannot be removed and the server's check of them.
4. **The account** (1344, done): a block for visitors and one for customers, which holds a block for each section.
5. **The product list** (1345, done): its card and its row as blocks, the settings gone. A choice, such as the
   sorting, may stand in the Products block or elsewhere on the page.
6. **The buying box and classic themes** (1346, done): the Add to cart block is the form. What nobody can buy without is
   locked, and put back where a layout lost it, as in the checkout. A classic theme's page is drawn from the blocks
   of the plugin's own product template (`ProductPageLayout`).
7. **Add-ons** (1347, done): a block names the shop's blocks it stands beside, and WordPress's block hooks put it
   there, also into the default layouts (`HookedLayout`). Never inside one of the shop's: a block put into an empty
   one would take the place of its layout.
8. **The rule is checked** (1348, done): `TemplatesDrawOnePartTest` reads every storefront template. One that puts in
   another that is not a named piece (the stars of a rating, a card of a row), or prints a slot that is not its own,
   fails.

Held to on each step: the page looks as before when nobody changed it (browser tests and pictures of it, before and
after), and asks the database no more than before (the query counts the tests hold).

## Not chosen

- **A block for every field**: an owner moves an address, not its postcode. Which fields there are is a setting.
- **Pages drawn by the browser**, as WooCommerce's cart and checkout blocks are: a second copy of every price and
  rule in the script, and an empty page until it runs.
- **Both ways side by side**, a Twig page or a block page as the shop likes: two layouts of each page to keep right.
