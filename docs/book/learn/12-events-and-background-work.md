# Lesson 12. Events and background work

**You will:** make the extension act by itself: when an order is paid, at a time you choose, and every day. You
will learn why this work runs in the background, and how to write it so that running twice does no harm.

**You need:** the `post` extension with the `parcel` records from Lesson 11.

## Three ways to start without being asked

| Declaration | Runs |
| --- | --- |
| `on <event> fn(event)` | after something happened in the shop |
| `job "<name>" fn(payload)` | when your own code asked for it, now or at a later time |
| `every "<period>" fn()` | on a schedule: `hourly`, `twicedaily`, `daily` or `weekly` |

All three run **in the background**: not while a shopper or the owner waits for a page, but a little later, by a
*worker*, a process of the shop that takes waiting work and does it.

That is the point of them. A shopper who has just paid must see the receipt at once. Booking the parcel, telling
a courier, sending a message to another service: none of that may make the receipt slow, and none of it may break
the payment if it fails.

## When an order is paid

<!-- the examples below use this -->
```
object "parcel" {
  fields: {
    number:  text { longest: 40, required: true },
    state:   choice { of: ["booked", "on_the_way", "delivered"], default: "booked" },
    cost:    money,
    sent_on: date,
    notes:   list,
    order:   order,
  }
  index: [number, state, sent_on]
}
```

(The record from Lesson 11, repeated so that the examples are whole.) Now the event:

```
on order_paid fn(event) {
  jobs.push("book", { order: event.order }, { key: "order-" ~ event.order })
}

job "book" fn(payload) {
  book_order(payload.order)
}

fn book_order(number) {
  let order = shop.orders.find(number)
  if order == null or order.shipping == null { return null }
  if objects.parcel.count({ where: { order: number } }) > 0 { return null }
  return objects.parcel.create({ number: "P-" ~ number, order: number, sent_on: time.today(), cost: order.shipping_total })
}
```

Three pieces, each small:

- **`on order_paid`** runs after an order was paid. `event.order` is the order's number. It does one thing: it
  asks for a job.
- **`job "book"`** is that job. `payload` is the map that was pushed. It calls a function.
- **`book_order`** does the work, and, as always, is a top-level function, so that the Console and the tests can
  call it.

`shop.orders.find` reads an order, which is personal data, so the extension now asks for it:
`needs: { orders: read }` in the `extension` block (Lesson 8). Lesson 14 is about reading the shop; here it is
enough that the order has `shipping`, the name of how it ships or `null` when nothing ships, and
`shipping_total`.

Enable the new files, granting the permission. On our test shop we then placed a paid order that ships with the
Post. Under **Recent runs** two lines appeared:

| What | Outcome |
| --- | --- |
| `on order_paid` | ok |
| `job book` | ok |

and the parcel `P-390` was there, with the order's shipping cost of 4.90 and a reference to order 390.

### Why not do the work in the event?

The event could call `book_order` itself. Pushing a job is better for three reasons:

- **Each job has its own budget.** An event that does a lot runs out of steps or time (Lesson 3).
- **A job that fails can be tried again** without the event happening again.
- **A job can wait.** `jobs.push("book", payload, "30 minutes")` runs it half an hour from now.

So the habit is: an event decides *that* something must be done, and a job does it.

### The events

| Event | When | `event.arguments` |
| --- | --- | --- |
| `order_placed`, `order_paid`, `order_changed`, `order_deleted` | as named | `[order_number]` |
| `order_status_changed` | an order moved on | `[order_number, new_status, previous_status]` |
| `order_refunded` | money went back | `[order_number, amount, in_full]` |
| `order_ready_for_pickup` | the customer can come and collect it | `[order_number]` |
| `shipment_booked` | a parcel has its number | `[order_number, shipment_id, carrier, number]` |
| `shipment_delivered` | a parcel arrived | `[order_number, shipment_id]` |
| `return_status_changed` | a return was asked for, answered, came back or was paid back | `[order_number, return_id, status, items]` |
| `invoice_issued`, `credit_note_issued` | an order was paid, or money given back | `[order_number, document_number]` |
| `customer_registered`, `customer_deleted` | as named | `[customer_id]` |
| `newsletter_changed` | someone confirmed their sign-up, or left | `[sign_up_id, subscribed]` |
| `record_fields_changed` | a field an extension marked `shared: true` got another value | `["customer", id, extension, field_names]` |
| `product_changed` | a product was saved | `[product_id]` |
| `stock_changed` | pieces were sold, returned or counted | `[item, before, after]` |
| `cart_item_added`, `cart_item_changed`, `cart_item_removed` | a shopper changed their cart (needs `cart: read`) | the product, the quantity, the customer |
| `settings_changed` | the owner changed the shop's settings | `[settings_now, settings_before]` |

The first argument also has a name of its own: `event.order` for the events of orders, parcels, returns and
invoices, `event.customer` for the customers', `event.product` for the
product and stock events, `event.cart` for the cart's. The whole list is in the
[reference guide](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#12-background-work).

A plugin on your shop, such as one for bookings, may have events of its own. They begin with `addon_`:
`on addon_bookings_appointment_made fn(event)`. Its values have the names the plugin gave them, such as
`event.appointment`. Ask the assistant which there are: it reads them in the shop's reference, under `addon_events`.

## Asking for a job

`jobs.push(name, payload, options)` puts a job in the queue and answers its id.

| Option | Does |
| --- | --- |
| `at: "30 minutes"` | runs it that long from now; also `"2 hours"`, `"3 days"` |
| `at: "2026-12-24 09:00"` | runs it at that moment, in the shop's timezone, up to 90 days ahead |
| `key: "order-390"` | makes it one of a kind: a second push with the same name and key, while the first still waits, is the first |

Three rules about the payload:

- **Keep it small: ids, not records.** Push `{ order: 390 }` and let the job look the order up. By the time the
  job runs, the order may have changed, and the job should see it as it is then.
- **Never put an email or a name in a payload.** Push the customer's id. If the person has been erased in the
  meantime, the job finds no customer and stops, which is exactly right (Lesson 11).
- It is kept as JSON, at most 64 KB.

A run may push 100 jobs, and an extension 10 000 in an hour.

## Do it twice, harmlessly

Here is the most important idea of the lesson:

> **Background work may run more than once. Write it so that the second time changes nothing.**

A worker may stop halfway and the job be tried again. An event may arrive twice. The owner may press a button
twice. Work that is safe to repeat has a name, *idempotent*, and `book_order` is written that way:

```
fn book_order(number) {
  let order = shop.orders.find(number)
  if order == null or order.shipping == null { return null }
  if objects.parcel.count({ where: { order: number } }) > 0 { return null }
  return objects.parcel.create({ number: "P-" ~ number, order: number, sent_on: time.today(), cost: order.shipping_total })
}
```

The third line is the one that matters: *if this order already has a parcel, there is nothing to do.* Without it,
a job that ran twice would book two parcels, and somebody would pay the Post twice.

Two tools help:

- The **`key`** on `jobs.push` stops the same work from being queued twice while it waits.
- **Looking before acting**, as above, stops it from being done twice after it ran.

Use both. The key saves work; the look makes it safe.

## When a job fails

| The job | The shop |
| --- | --- |
| ends normally | is done with it |
| `fail unavailable("…")` | tries it again later: the world was not ready |
| fails with an error | counts it against the extension (Lesson 6) and keeps it among the failed jobs |

This is where the three kinds of failure from Lesson 6 earn their keep. A courier's server that does not answer
is `unavailable`, and the shop simply tries again. A fault in your code is an error, and trying again would only
fail again.

The owner sees the queue under **System › Background jobs**: what is **Waiting**, what **Failed**, and the
**Workers** doing the work.

## Every day

```
every "daily" fn() {
  chase_late()
}

fn chase_late() {
  let found = late(3)
  for parcel in found {
    jobs.push("chase", { parcel: parcel.id }, { key: "parcel-" ~ parcel.id })
  }
  return len(found)
}

fn late(days) {
  return objects.parcel.query({ where: { state: "booked", "sent_on <": time.add(time.today(), "-" ~ days ~ " days") }, limit: 200 })
}

job "chase" fn(payload) {
  let parcel = objects.parcel.find(payload.parcel)
  if parcel == null or parcel.state != "booked" { return }
  objects.parcel.update(parcel.id, { notes: (parcel.notes ?? [])|merge(["Asked the Post on " ~ time.today()]) })
}
```

`every "daily"` runs once a day. Notice what it does **not** do: it does not handle the late parcels. It finds
them and pushes one job for each.

> **A schedule that pushes one job per record beats one handler that walks them all.**

With three late parcels the difference is nothing. With three thousand, one handler runs out of budget somewhere
in the middle and the rest are never reached, every day. Three thousand small jobs each have a budget of their
own, a failure of one leaves the others alone, and several workers share them.

And again, `chase` looks before it acts: the parcel may have been delivered, or deleted, between the push and the
run.

## Testing background work

A test cannot wait for a worker. It does not have to. **In a test, `jobs.push` records the job instead of
queuing it**, so you test the two halves separately: that the right jobs are asked for, and that the work is
right.

```
fn chase_late() {
  let found = late(3)
  for parcel in found {
    jobs.push("chase", { parcel: parcel.id }, { key: "parcel-" ~ parcel.id })
  }
  return len(found)
}

fn late(days) {
  return objects.parcel.query({ where: { state: "booked", "sent_on <": time.add(time.today(), "-" ~ days ~ " days") }, limit: 200 })
}

job "chase" fn(payload) {
}

test "only parcels booked more than three days ago are late" {
  now: "2026-12-10 09:00:00"
} fn() {
  objects.parcel.create({ number: "OLD", sent_on: "2026-12-01" })
  objects.parcel.create({ number: "NEW", sent_on: "2026-12-09" })
  objects.parcel.create({ number: "DONE", sent_on: "2026-12-01", state: "delivered" })
  let found = late(3)
  assert len(found) == 1
  assert found[0].number == "OLD"
}

test "each late parcel gets a job of its own" {
  now: "2026-12-10 09:00:00"
} fn() {
  objects.parcel.create({ number: "OLD-1", sent_on: "2026-12-01" })
  objects.parcel.create({ number: "OLD-2", sent_on: "2026-12-02" })
  objects.parcel.create({ number: "NEW", sent_on: "2026-12-09" })
  assert chase_late() == 2
}
```

Press **Run tests**. The second test's result lists the two `chase` jobs it would have queued, each with its
payload and its key. Nothing was queued.

For `book_order` the test needs an order that ships, which takes a product, a carrier and an address to make. It
is simpler to let the test answer the one read itself. A test's `shop` map does that:

```
fn book_order(number) {
  let order = shop.orders.find(number)
  if order == null or order.shipping == null { return null }
  if objects.parcel.count({ where: { order: number } }) > 0 { return null }
  return objects.parcel.create({ number: "P-" ~ number, order: number, sent_on: time.today(), cost: order.shipping_total })
}

test "an order that ships gets one parcel, however often it is asked" {
  shop: { "shop.orders.find": { shipping: "Standard post", shipping_total: money("4.90") } }
} fn() {
  let guide = shop.products.create({ name: "Guide", price: "9.00", type: "virtual", stock_mode: "always_available" })
  shop.products.publish(guide.id)
  let who = { first_name: "Ada", last_name: "Lovelace", street: "1 Navy Way", city: "Sofia", postcode: "1000", country: "BG", phone: "555" }
  let order = shop.orders.create({ email: "ada@example.com", billing: who, items: [{ product_id: guide.id, quantity: 1 }] })

  let parcel = book_order(order.number)
  assert parcel.number == "P-" ~ order.number
  assert parcel.cost == money("4.90")
  assert book_order(order.number) == null, "a second parcel was booked"
  assert objects.parcel.count({ where: { order: order.number } }) == 1
}

test "an order that does not ship gets none" {
  shop: { "shop.orders.find": { shipping: null } }
} fn() {
  assert book_order(1) == null
}
```

- `shop: { "shop.orders.find": { … } }` says: *whenever this test calls `shop.orders.find`, answer this.* Only
  reads can be answered so. Writes stay real, inside the test's undo.
- The order itself is real, because the parcel refers to it and a reference must exist (Lesson 11). It is an
  order of a `virtual` product, which is quick to make; the map then says that it ships.
- The line `assert book_order(order.number) == null` **is the test of "twice, harmlessly"**. Write one like it for
  every piece of background work.

## What you have learned

- `on <event>`, `job "<name>"` and `every "<period>"` run in the background, by a worker.
- An event decides that something must be done and pushes a job; the job does it.
- `jobs.push(name, payload, { at, key })`: small payloads of ids, a key to queue it once.
- Background work may run twice: look before you act.
- `fail unavailable` has a job tried again; an error counts against the extension.
- A schedule pushes one job per record.
- In a test, `jobs.push` records, and `jobs.cancel` and `jobs.forget` take from what it recorded. A test's `shop` map answers reads.

## Exercises

1. Add `on order_status_changed` that sets the order's parcel to `delivered` when the order becomes `completed`.
   The new status is `event.arguments[1]`. Put the work in a function and test it.
2. Have `chase` give up after three notes: set the parcel's state to a new choice, `lost`. What else must change
   in the declaration, and in `late`?
3. Push the `book` job to run ten minutes after the payment instead of at once. Why might a shop want that?
4. Remove the "already has a parcel" line from `book_order` and run the tests. Which one fails, and with what
   message? Put the line back.
5. Write a test for `chase`'s work. You will need to move it into a function first. Then call it twice in the
   test: is it safe to repeat? If not, repair it.
6. In your own words: the owner complains that parcels are booked "minutes late". Where on the admin would you
   look, and what are the two most likely explanations?

Next: Lesson 13, *Calling other services*.
