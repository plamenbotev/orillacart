# Lesson 14. Reading the shop

**You will:** read products, orders and customers from a script, walk through many of them a page at a time, ask
only for what you need, and test code that reads the shop.

**You need:** Lessons 8, 11 and 12.

## Asking, and being allowed to

The shop's own records are read with functions under `shop.`. Each belongs to a permission, which the extension
declares and the manager grants:

| To read | Declare | Functions |
| --- | --- | --- |
| products, drafts included | `products: read` | `shop.products.find(id)`, `shop.products.search({ … })` |
| orders | `orders: read` | `shop.orders.find(number)`, `shop.orders.search({ … })` |
| customers | `customers: read` | `shop.customers.find(id)`, `shop.customers.search({ … })` |
| customer groups | `customers: read` | `shop.customers.groups()` |
| coupons | `coupons: make` | `shop.coupons.create({ … })`, `shop.coupons.withdraw(id)` |
| the newsletter | `newsletter: read` | `shop.newsletter.is_subscribed(email)`, `shop.newsletter.find(id)` |
| what any shopper can see | nothing | `shop.catalog.list({ … })` |

<!-- the examples below use this -->
```
extension "post" {
  name: "The Post"
  version: "0.5.0"
  needs: { products: read, orders: read, customers: read }
}
```

Run a function without its permission and it fails, naming what is missing:

> "shop.products.find" needs the permission "products:read", which the extension was not granted

You will see this in the Console of a draft, where nothing is granted (Lesson 5). **Enable the extension to try
the functions of this lesson.**

Ask for what you use and no more. An extension that only shows a product's name needs `products: read`; if it
also asks for customers, a careful owner will want to know why.

## One product

```
fn summary(id) {
  let p = shop.products.find(id) ?? fail refused("There is no product " ~ id)
  return { name: p.name, price: p.price, on_sale: p.regular_price != null, can_buy: p.for_sale, variations: len(p.variations) }
}
```

`find` gives the product, or `null` when there is none. Never assume it found something: `?? fail refused(…)`
(Lesson 6) turns "none" into an answer a person can read. On our test shop, `summary` with `[137]` gives

```json
{ "name": "Ceramic Mug", "price": "12.5000", "on_sale": false, "can_buy": true, "variations": 0 }
```

and with `[999999]` it is refused: *There is no product 999999*.

What a product holds:

| Key | Holds |
| --- | --- |
| `id`, `name`, `sku`, `type` | what it is; `type` is `physical`, `virtual`… |
| `price` | today's price, as money, before tax; the lowest for a product with variations |
| `regular_price` | the price before a sale, while one runs; otherwise `null` |
| `for_sale` | whether it can be bought now |
| `available` | how many can be sold; `null` when stock does not limit it |
| `published` | whether shoppers see it |
| `variations` | a list: `id`, `label`, `sku`, `price`, `for_sale`, `available` |
| `attributes` | what it offers to choose: `name`, `required`, `options` |
| `category_ids`, `brand_ids` | the categories and brands it is in, with those above them |

## One order, one customer

`shop.orders.find(number)` gives an order by its number, as you used in Lesson 12. Its most used keys:

| Key | Holds |
| --- | --- |
| `number`, `status`, `placed_at`, `paid_at` | which, where it stands, and when |
| `email`, `customer_id` | whose; `customer_id` is `null` for a guest |
| `billing`, `shipping_address` | addresses: `first_name`, `last_name`, `street`, `city`, `postcode`, `country`, `phone` |
| `lines` | a list: `product_id`, `sku`, `name`, `quantity`, `unit_price`, `total` |
| `subtotal`, `discount`, `shipping_total`, `tax`, `total` | the amounts, as money |
| `currency`, `language` | what it was priced in, and the language it was placed in, such as `de_DE` |
| `shipping`, `payment` | how it ships and how it was paid, as the customer read them |
| `fields` | the answers to checkout's questions (Lesson 8), and your own fields (Lesson 11) |
| `test` | `true` for a test order |

`shop.customers.find(id)` gives a customer: `id`, `email`, `first_name`, `last_name`, `registered_at`,
`billing`, `shipping_address`, `group_ids`, `orders` (the number of orders they placed) and `test`, `true` for one
made to try the shop out. Nothing about their password or login is ever given.

The reference guide lists every key of [the order](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#checkout-fields-order-actions-columns-and-filters)
and of [the product and the customer](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#14-reading-the-shop).

## Searching

```
fn waiting_orders() {
  let found = shop.orders.search({ status: ["processing", "on_hold"], limit: 5 })
  return found.orders|map(fn(o) { return { number: o.number, total: o.total, ships: o.shipping } })
}

fn who(email) {
  let found = shop.customers.search({ email: email })
  return found.customers|first
}
```

Every search answers **a map with what it found and `next`**: `{ orders, next }`, `{ products, next }`,
`{ customers, next }`. Orders come newest first.

| Search | Takes |
| --- | --- |
| `shop.orders.search` | `status` (one or a list), `text`, `customer_id`, `placed_from`, `placed_before`, `paid`, `test`, `limit` |
| `shop.products.search` | `sku`, `words`, `category_id`, `limit` |
| `shop.customers.search` | `email` (the whole address), `words`, `limit` |

`limit` is 20 when you say nothing and at most 100. `placed_from` takes a date, or words such as `"yesterday"`
and `"-7 days"`.

A key the search does not know is an error, not a key quietly ignored. Write `statuses` for `status` and the shop
tells you which keys it takes, instead of handing you every order of the shop. Test orders are left out unless
you ask for them with `test: true`.

## Many pages

A search gives one page. `next` is what to hand back to get the page after it, and `null` after the last:

```
fn spent_by(customer_id) {
  let total = null
  let before = null
  let pages = 0
  while pages < 10 {
    let found = shop.orders.search({ customer_id: customer_id, paid: "paid", limit: 100 }|merge(before == null ? {} : { before: before }))
    for order in found.orders { total = total == null ? order.total : total + order.total }
    pages = pages + 1
    if found.next == null { break }
    before = found.next
  }
  return total
}
```

Orders take the next page as `before: found.next`; products and customers as `page: found.next`.

Three things in this function are worth copying:

- **It goes by `next`, not by how many came back.** A page may hold fewer than the limit and still not be the
  last.
- **It stops after ten pages whatever happens.** A loop over someone else's data should always have an end of its
  own.
- **It starts the total at `null`**, not at a number: money can be added only to money (Lesson 2), and the script
  does not know the currency until the first order.

### What reading costs

Reading is not free. A run may make 50 queries (Lesson 3), and a search counts one for itself and **one more for
every five records it found**. A page of 100 orders is 21 queries, so one run reads about two such pages.

That is the shop protecting itself, and it tells you how to design:

- **Ask narrowly.** `customer_id`, `status`, `placed_from`: let the shop do the filtering, not your loop.
- **Do big walks in the background**, a page per job (Lesson 12), each job pushing the next with the `next` it
  got.
- **Keep the result**, in a record (Lesson 11), instead of working it out again on every page view. A customer's
  total is a number you update when an order is paid, not one you add up each time.

## What a shopper sees

`shop.catalog.list` is different from the others. It is the shop's own product listing: only what is on sale and
visible, in the shopper's language and currency, at the prices the shop shows them. So it needs no permission.

```
fn shelf(words) {
  let found = shop.catalog.list({ words: words, per_page: 3 })
  return { total: found.total, names: found.products|map(fn(p) { return p.name }) }
}
```

On our test shop, `shelf` with `["mug"]` gives a total of 5 and the first three names. Use it for anything shown
to shoppers: a landing page, a "you may also like", a search of your own. It takes the shop's filters, sorting
and pages; the reference guide has
[the whole list](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#a-landing-page-that-lists-products).

The rule of thumb: **for a page shoppers see, `shop.catalog.list`; for the staff's work, `shop.products.search`**,
which also finds drafts and shows prices before tax.

## The product in a slot

Lesson 10 left the product-page slot with only an id. Now it can become the product:

```
slot "product_after_details" { template: "note.html" } fn(context) {
  let product = shop.products.find(context.arguments[0])
  return { delivers: __("The Post delivers %s.")|replace({ "%s": product.name }), heavy: product.price > money("50") }
}
```

with `templates/note.html`:

```html
<p id="x-post-note">{{ delivers }}{{#heavy}} {{ "Insured." }}{{/heavy}}</p>
```

On the mug's page this prints *The Post delivers Ceramic Mug.* Notice once more who does what: the handler
decides `heavy`, and the template only prints.

## Testing code that reads

A test starts in an empty shop: `shop.products.find(137)` is `null` there, though your shop has a product 137. So a
test passes or fails the same in every shop, and shows nobody your customers. (`shop.catalog.list` is the one that
is not empty: it lists eight made-up products, the *product mockups*.) There are two ways to give reading code
something to read, and you have met both:

**Make what you need** (Lesson 8). The test creates a product, reads it back, and all of it is undone:

```
fn summary(id) {
  let p = shop.products.find(id) ?? fail refused("There is no product " ~ id)
  return { name: p.name, price: p.price, on_sale: p.regular_price != null }
}

test "a product on sale says so" fn() {
  let lamp = shop.products.create({ name: "Lamp", price: "40.00", sale_price: "30.00" })
  let seen = summary(lamp.id)
  assert seen.name == "Lamp"
  assert seen.on_sale
}
```

**Answer the read yourself** (Lesson 12), with the test's `shop` map. This is the way for what is tedious to
make, such as a customer with forty orders:

```
fn tier(customer_id) {
  let customer = shop.customers.find(customer_id)
  if customer == null { return "none" }
  return customer.orders >= 20 ? "gold" : "standard"
}

test "a customer of forty orders is gold" {
  shop: {
    'shop.customers.find(2)': { id: 2, email: "big@example.com", orders: 40 },
    "shop.customers.find": null,
  }
} fn() {
  assert tier(2) == "gold"
  assert tier(3) == "none"
}
```

A key of the map is a function's name, which answers every call of it, or the name with its arguments written as
JSON, which is tried first. So here customer 2 is the big one and everyone else is `null`: nobody.

Which to choose? Make the records when the test is about *whether the shop and your code agree*. Answer the read
yourself when the test is about *your own logic*, given an answer.

## What you have learned

- `shop.products`, `shop.orders` and `shop.customers` have `find` and `search`; each needs its `read` permission.
- `find` gives `null` when there is none: handle it.
- A search gives `{ …, next }`; follow `next` until it is `null`, with an end of your own.
- Reading counts against the run's 50 queries: ask narrowly, walk in the background, keep results.
- `shop.catalog.list` is what shoppers see, and needs no permission.
- Test reading code by making the records, or by answering the read with the test's `shop` map.

## Exercises

1. Write `fn cheapest_variation(id)` that gives the label and price of a product's cheapest variation that is
   for sale, and refuses when the product has none.
2. Write `fn orders_since(days)` that counts the paid orders placed in the last so many days. Mind the pages.
3. `spent_by` adds up orders in any currency. What happens on a shop that sells in two? Make it answer a map of
   currency to total instead.
4. Estimate, before you run it: how many queries does `waiting_orders` use with `limit: 5`? With `limit: 50`? Run
   both and read **Recent runs**.
5. Change the slot so that it says how many pieces are left when `available` is below five, and nothing about
   stock otherwise. Remember the `null`.
6. Write the test for `tier` twice: once making a customer with `shop.customers.create`, once with the `shop`
   map. What can each of them catch that the other cannot?

Next: Lesson 15, *Other languages*.
