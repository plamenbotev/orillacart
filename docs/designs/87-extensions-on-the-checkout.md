# 87. An extension's interactive part on the checkout

Status: approved 2026-12-23, built 2026-12-23 (PLAN 1332).

An extension could print HTML on the checkout, and show a frame of its own (design 83) anywhere but there. Now a frame
shows on the checkout too, an extension's script can change the shopper's cart, and the page draws itself anew when it
did: a gift wrap ticked in a frame is in the summary a moment later.

## Changing the cart

- **`shop.cart`** in a script: `show()`, `add({ product_id, quantity, option_ids, bundle_choices })`,
  `change(line_id, quantity)` and `remove(line_id)`. Each answers the cart. PHP plugins have the same as
  `Registry::shopperCart()`.
- **The shop's own rules decide.** The call goes through what the shop's buttons go through: the price of the catalog,
  the stock, the add-ons' cart rules. A script names a product and a number, never a price. What the shop refuses is a
  refusal with the words the shopper would have read.
- **Only the cart of the browser that asks, and only when the site's page asks.** It works in a route other than a GET
  that was called with the site's nonce, which is what `orillacart.api()` in a frame does. In a GET (whose answer may be
  kept for everyone), a job, an event, an assistant's tool or a call with an API key there is no shopper: the call is an
  error. The check of the nonce says so to the route (`CsrfMiddleware::FROM_PAGE`), so nothing is asked twice.
- **`needs: { cart: change }`**, which the manager grants when enabling the extension.
- **In a script's tests** `shop.cart` is a cart of the test's own, undone with it.

A product with questions of its own (personalisation) is refused here as on a product card: its answers are given on
its page.

## The page draws itself anew

- **The server says so.** The answer to a call that changed the cart carries `X-OrillaCart-Cart: changed`, an error's
  too, as the cart may have changed before it. The shop's client in the page reads it and sends
  `orillacart:cart-changed` on the document, as after the shop's own changes. No script of an extension's has to
  remember to.
- **The cart page** draws its parts anew, **the checkout** its summary, any other page the mini cart. The shopper's
  typing, their choices and the keyboard's place stay, as after any change (design 86).
- **A change while the order is being placed** waits for the answer. If the total is no longer the one the shopper saw,
  the order is not placed: they see the new total first. The server checks it too, so no order costs more than was shown.
- **A frame is not started again** because the part around it was drawn anew. An element marked
  `data-orillacart-stays`, whose copy in the new page has the same mark, stays where it is and the rest is drawn
  around it. The mark is of what the frame was given: one that would show something else now is replaced and started.
- **Frames hear of it**: `orillacart:cart-changed` on their window, to read their own numbers again.
- What a page draws anew is said on the document as `orillacart:drawn`, for scripts that bind to parts of the page.

## A frame on the checkout

- **It is the frame of design 83**, no weaker: an origin of its own, no network, no reach into the page. It cannot read
  the address, the email or the payment fields, and cannot take the keyboard from them: while the shopper is not in the
  frame, whatever its worker asks is done with the frame's page `inert`, where the browser can focus nothing, and a modal
  dialog shows as any other.
- **`needs: { checkout: show }`**, granted by the manager. Without it the server prints no frame there.
- **It says whose it is.** The shop writes the extension's name above every frame on the checkout, outside the frame, so
  a form in it is not taken for the shop's. So it does above every other frame of the shop's pages, since no list of
  fields tells one drawn as a password's from another.
- **Never beside the payment.** The check refuses `assets` in the slot before the order button, and `beside` a block
  next to the payment, the terms or the order button. The owner may move blocks, so the page's script looks too: a frame
  whose nearest part of the shop's, before or after it, is the payment or the order button is taken out, and the console
  says why.
- **Nothing of other sites.** The sites granted with `embed` show in no frame on the checkout: neither their pages nor
  their pictures.
- **`orillacart.cart.add()`** in a frame on the checkout needs `cart: change` as well. Elsewhere it is as it was: after
  a click in the frame.
- **Only the checkout.** The account, a receipt, the page that pays an order later and the withdrawal form still show no
  frame. Those show what is private or ask for a password, and an extension has nothing to change there.
