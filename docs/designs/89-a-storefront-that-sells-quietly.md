# 89. A storefront that sells quietly

Status: agreed with the owner (2026-12-23), built the same day. PLAN 1364–1368.

The owner asked for a design pass over what shoppers see, as [design 88](88-an-admin-that-reads-first.md) was for the
admin. The storefront stands inside a theme the owner chose, so it brings no typeface and no colour of its own: the
goods and the theme speak, the shop's parts keep order.

## What is wrong today

Seen in a browser, at 1440 and 390 pixels, in Twenty Twenty-Five:

1. **The shop hides its products.** On a phone six boxes of filters stand before the first product, which begins some
   1200 pixels down; then one product fills the screen. On a desktop every filter is a box with a border.
2. **Every card shouts.** A full black button under each product, some as wide as the card and some not, is louder than
   the goods and says the same twelve times.
3. **A product's choices are hidden in lists.** Four sizes take two presses and show nothing until then. "Save to
   wishlist" touches the button above it.
4. **A heading over nothing.** "Recently viewed" shows with no product under it.
5. **The cart and the checkout show no pictures.** A shopper checks an order by looking at it.
6. **The way on is at the far end.** The cart is one wide table, its button under everything else.
7. **Delivery and payment are squeezed into the summary**, where addresses break over three lines. "Ground shipping:
   Ground shipping" says one thing twice, and its price there has the tax in it while the total beside it has not.
8. **The account asks four things at once**, in four narrow columns.

## The idea: one slip

What is being bought is one thing, from the cart to the finished order, and it looks like one: **the slip**. The items
with their pictures, then the amounts, the total the largest line, on a quiet ground of the theme's own ink. In the cart
it stands beside the items and leads to the checkout; at the checkout it stays in sight beside the form and ends in the
order button; the finished order is the same slip. All the emphasis of the storefront is spent here.

Everything else gets quieter:

- **Colour:** the theme's. A line is 18 % of the ink, quiet words 65 %, the slip's ground 4 %. Red and green only for
  what is wrong and what went well.
- **Type:** the theme's, in three sizes: the page's own, 1.25 for a part's heading, 0.875 for what may be skipped.
- **Shape:** one radius (`--orillacart-radius`), one gap (`--orillacart-gap`); a theme sets both.
- **A filled button is the page's next step**, and there is one: add to cart, check out, place the order. All others
  have an outline.

```
Shop                                    Cart
[Filters]  Clothing  Home     Sort v    [img] Pendant lamp      +--slip---------+
+----+ +----+ +----+ +----+                   $69.00            | Subtotal   69 |
| .. | | .. | | .. | | .. |                   [- 1 +]  Remove   | Shipping    8 |
+----+ +----+ +----+ +----+             [img] Desk lamp         | Total      83 |
Name                                          ...               | [ Check out ] |
$19.90                                  Coupon code             +---------------+
[ Add to cart ]
                                        Checkout
Product                                 Contact                 +--slip---------+
+-----------+  Name                     Address                 | [img] Lamp 69 |
|           |  $19.90                   Delivery                | Total      83 |
|  picture  |  Size  [S] [M] [L]        Payment                 | [Place order] |
|           |  [1] [Add to cart] (heart)                        +---------------+
+-----------+
```

On a phone each is one column: what is bought, then what it comes to, then the button.

## The steps

| PLAN | What |
|---|---|
| 1364 | The shop: filters fold away on a phone and lose their boxes, two products beside each other, quiet buttons, one row for search and sorting |
| 1365 | A product: few choices as buttons, the wishlist beside the buy button, no heading over nothing |
| 1366 | The cart: pictures, the slip beside the items with the way on in it |
| 1367 | The checkout: delivery and payment beside the form's other questions, the slip with pictures and the order button, a delivery's price as the total counts it |
| 1368 | The finished order as the slip; the account asks one thing first |

## What stays

- **The rule of design 86:** where a part stands is the layout's, in blocks. What moves here moves in the default
  layouts, so an owner who arranged a page keeps their own.
- **The law's order:** the items, the total and the terms stand directly above the order button, on a phone too.
- **Without scripts** all of it works: filters open at a press, choices are radio buttons, the cart's forms post.
- **A theme decides.** The shop's rules on looks are weak enough that a theme's own win.

## Not chosen

- **A look of its own** with a typeface and colours: it would fight every theme but one.
- **The button on the picture** when the pointer is over it: a phone has no pointer.
- **A cart that slides in from the side:** a second copy of the cart page to keep right.
