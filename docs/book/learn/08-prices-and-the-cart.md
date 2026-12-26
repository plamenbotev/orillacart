# Lesson 8. Prices and the cart

**You will:** refuse a cart the shop should not accept, lower a price for a large quantity, add a fee for a way of
paying, ask a question at checkout and change the total by the answer. You will also ask for your first
permissions, and write a test that places a real order.

**You need:** Lesson 7. This lesson builds a second extension, *House rules*, with the id `house`.

## Five small declarations

Each of these is a declaration with one handler, like the shipping method. The shop calls the handler at the
moment named in the table:

| Declaration | The shop asks | When |
| --- | --- | --- |
| `cart_rule` | "May this cart be ordered?" | whenever the cart changes, and at checkout |
| `price_adjuster` | "What does this product cost this shopper?" | whenever a price is shown or charged |
| `order_fee` | "Is there a fee on this order?" | when the totals are worked out |
| `checkout_field` | (it adds a question to the checkout) | at checkout |
| `order_adjuster` | "Is anything added to or taken off this order?" | when the totals are worked out |

Start the extension:

```
extension "house" {
  name: "House rules"
  version: "0.1.0"
  needs: { cart: read, customers: read, prices: change }
}

on person_erased fn() { return "nothing" }

settings {
  most_of_one: number { label: "Most pieces of one product in an order" }
  bulk_from:   number { label: "Bulk price from this many pieces" }
}
```

The line that starts with `needs` is new. We come to it with the last declaration.

## Refusing a cart

A `cart_rule` looks at the cart and answers a list of refusals. An empty list means the cart is fine.

```
settings {
  most_of_one: number { label: "Most pieces of one product in an order" }
}

cart_rule "most_of_one" {
  fn check(basket) {
    let most = settings.get("most_of_one") ?? 10
    let refusals = []
    for line in basket.lines {
      if line.quantity > most {
        refusals = refusals|merge([cart.refuse_line(line.id, "At most " ~ most ~ " of " ~ line.name ~ " in one order.")])
      }
    }
    return refusals
  }
}
```

- The cart has `customer_id`, `currency` and `lines`; a line has `id`, `product_id`, `variation_id`, `sku`,
  `name`, `quantity` and `unit_price`.
- `cart.refuse_line(line_id, message)` refuses one line. `cart.refuse(message)` refuses the whole cart, for a rule
  about the combination: "Frozen goods ship on their own; order them separately."
- The message is shown to the shopper. Write what they can do about it.

On our test shop, with the extension enabled, putting eleven mugs in the cart is answered with *At most 10 of
Ceramic Mug in one order.* and the cart stays as it was.

**Why is the parameter called `basket`?** Because `cart` is the name of the shop's functions (`cart.refuse`). A
parameter named `cart` would hide them inside the handler, and the check would tell you so. The same goes for
`fee`, `price` and `settings`: name your parameter something else when you need the functions.

## A price for a quantity

A `price_adjuster` is asked for the price of one product for one shopper. It answers the new price, or `null` to
leave the price alone.

```
settings {
  bulk_from: number { label: "Bulk price from this many pieces" }
}

price_adjuster "bulk" {
  fn adjust(query) {
    return bulk_price(query.price, query.quantity, settings.get("bulk_from") ?? 10)
  }
}

fn bulk_price(price, quantity, from) {
  if quantity < from { return null }
  return (price * 0.9)|round(2)
}

test "nine pieces pay the full price" fn() {
  assert bulk_price(money("10"), 9, 10) == null
}

test "ten pieces pay a tenth less" fn() {
  assert bulk_price(money("10"), 10, 10) == money("9")
  assert bulk_price(money("3.33"), 10, 10) == money("3")
}
```

The `query` holds `product_id`, `variation_id`, `quantity`, `customer_id` (`null` for a guest), `price`,
`regular_price` and `currency`. As in Lesson 7, the handler is one line and the rule is a function with tests.

Two cautions:

- **This handler runs very often**: for every product on a page of the catalogue. Keep it to arithmetic. Do not
  call another service from it.
- **Round what you compute.** `money("3.33") * 0.9` is 2.997, and a shop charges 3.00. `|round(2)` rounds as the
  shop does.

## A fee

An `order_fee` answers one fee, or `null` for none:

```
order_fee "cod" {
  fn fee(query) {
    if query.payment_method != "cash_on_delivery" { return null }
    return fee.of("Cash on delivery", money("2.50"), true)
  }
}
```

`fee.of(label, amount, taxable)` makes it: the label the shopper reads among the totals, the amount, and whether
tax is charged on it. The `query` holds `items`, `subtotal`, `shipping`, `shipping_option`, `payment_method`,
`country`, `customer_id` and `currency`.

`payment_method` is the id of the way of paying the shopper chose. The shop's own are `bank_transfer`,
`cash_on_delivery`, `cheque`, `stripe` and `paypal`. The owner switches each on under **Settings › Payments**, so
this fee appears only in a shop that offers cash on delivery.

## A question at checkout

A `checkout_field` adds a field to the checkout. With no handler at all, it is only a declaration:

```
checkout_field "plain_pack" {
  label: "Plain packaging, 1.00 off"
  kind: checkbox
  section: order
  help: "No gift paper and no printed leaflets."
}
```

| Property | Takes |
| --- | --- |
| `kind` | `text`, `textarea`, `checkbox`, or `choice` with a list of `choices` |
| `section` | `billing`, `shipping` or `order`: where on the checkout it stands |
| `required` | `true` when the shopper must answer |
| `longest` | the most characters of a text |

The answer is kept on the order, under `fields.plain_pack`. **Every answer is text**: a ticked box is `"1"`, and
one left unticked is not there at all.

A field may check its answer with a handler, `fn check(answer, context)`, which returns `true` to accept or the
message to show:

```
checkout_field "vat_number" {
  label: "VAT number"
  kind: text
  section: billing
  longest: 20
  fn check(answer, context) {
    if answer != "" and not (answer starts with "BG") { return "A Bulgarian VAT number starts with BG." }
    return true
  }
}
```

## Changing the total by the answer

An `order_adjuster` answers a list of amounts to add or take off. A negative amount is a discount:

```
order_adjuster "plain_pack" {
  fn adjust(query) {
    if (query.fields.plain_pack ?? "") != "1" { return [] }
    return [price.adjustment("Plain packaging", money("-1"), null, "asked for at checkout")]
  }
}
```

- `query.fields` are the answers given so far at checkout, by the field's id. `?? ""` covers the unticked box,
  which is absent.
- `price.adjustment(label, amount, line, reason)`: the label the shopper reads, the amount, the line it belongs to
  (`null` for the whole order), and a reason kept with the order for the staff.
- The checkout works the totals out again whenever a box is ticked or a choice is made, so the shopper sees the
  1.00 come off at once.

## Your first permissions

This extension sets what customers pay, down to nothing. A manager must agree to that, so it asks for
`prices: change`. Every `price_adjuster`, `order_adjuster` and `order_fee` needs it.

The `cart_rule` is given every shopper's cart, so it asks for `cart: read`.

The adjuster's `query` also carries who is ordering: `customer_id` and `email`. That is personal data, and an
extension gets personal data only when a manager has agreed to it.

So the extension says what it needs, in its `extension` block:

```
extension "house" {
  name: "House rules"
  needs: { cart: read, customers: read, prices: change }
}
```

Leave one out, and the check tells you which permission to ask for, and the extension cannot be enabled
until you do:

> order_adjuster plain_pack is given the customer's id and email: ask for it with needs: { customers: read } in
> the extension

Put it in, and the **Enable the extension** dialog shows the manager that this extension sees carts, reads
customers and changes what they pay.
Only when they grant it does the extension run.

You cannot get more than you declared, and the owner always sees what they are agreeing to. Ask for as little as
the work needs: an owner is right to hesitate over an extension that asks for everything.

## A test that places an order

Testing `bulk_price` proves the arithmetic. It does not prove that the shop really charges that price. For that,
a test can make a product and place an order with it:

```
test "the rules on real orders" fn() {
  let mug = shop.products.create({ name: "Mug", price: "10.00", type: "virtual", stock_mode: "always_available" })
  shop.products.publish(mug.id)
  let who = { first_name: "Ada", last_name: "Lovelace", street: "1 Navy Way", city: "Sofia", postcode: "1000", country: "BG", phone: "555" }
  let order_of = fn(quantity, extra) {
    return shop.orders.create({ email: "ada@example.com", billing: who, items: [{ product_id: mug.id, quantity: quantity }] }|merge(extra))
  }

  let bulk = order_of(10, {})
  assert bulk.lines[0].unit_price == money("9"), "the price is " ~ bulk.lines[0].unit_price
  assert bulk.total == money("90"), "the total is " ~ bulk.total

  let plain = order_of(2, { fields: { plain_pack: "1" } })
  assert plain.total == money("19"), "the total is " ~ plain.total
}
```

Enable the extension, then press **Run tests**. On our shop the test passes: ten mugs cost 9.00 each, and two with
plain packaging come to 19.00.

What makes this safe:

- **Everything the test makes is undone.** The product, the orders and the stock they took are gone when the test
  ends. Nothing is emailed and nothing is invoiced.
- **In a test's own body these three functions need no permission.** `shop.products.create`,
  `shop.products.publish` and `shop.orders.create` normally need `products: write`, `products: publish` and
  `orders: create`. That is why `order_of` is written *inside* the test, as a function kept in a variable. Moved
  to the top of the file, it would be an ordinary function and the check would ask for the permissions.
- **Use an `@example.com` address** for a test's customers. They are never mailed.

Three things to know about such a test:

- It runs the shop's rules **as the enabled extension has them**, with the settings the owner saved. A test's own
  `settings: { … }` (Lesson 5) reach only the functions the test calls itself, not the handlers the shop calls
  while placing the order. Before you enable, the test fails with *the price is 10.0000*: there is no adjuster yet.
- `type: "virtual"` makes a product that does not ship, so the order needs no delivery.
- An order placed this way is placed as the staff place one by hand. **Cart rules are not asked**: they guard the
  shopper's cart. Try those in the storefront.

## What you have learned

- `cart_rule` refuses with `cart.refuse(message)` and `cart.refuse_line(line_id, message)`; `[]` accepts. If your
  rule breaks, the cart is not ordered until it answers again.
- `price_adjuster` answers a new price or `null`; it runs often, so keep it light and round the result.
- `order_fee` answers `fee.of(label, amount, taxable)` or `null`.
- `checkout_field` asks a question; the answer is text under the order's `fields`, and a ticked box is `"1"`.
- `order_adjuster` answers a list of `price.adjustment(label, amount, line, reason)`, negative to take off.
- Do not name a parameter `cart`, `fee`, `price` or `settings` when you need those functions.
- `needs: { … }` declares permissions; the check demands them and the manager grants them when enabling.
- A test may create a product and place orders; all of it is undone.

## Exercises

1. Add a rule that refuses the whole cart when it holds more than 30 pieces altogether. Use `sum` from Lesson 4.
2. Give `bulk_price` two steps: 5% off from 10 pieces and 10% off from 50. Test 9, 10, 49 and 50 pieces.
3. Make the cash on delivery fee a setting, and charge none when the order's `subtotal` is above another setting.
4. Add a `choice` field "How did you hear about us?" with three choices, and require an answer.
5. Add to the test an order of two mugs *without* plain packaging and assert its total. Then break the adjuster
   (take 2 off instead of 1), enable, and watch which assertion fails and what its message says.

Next: Lesson 9, *Routes and pages*.
