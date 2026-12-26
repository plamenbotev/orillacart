# Solution 9. A loyalty programme

**The need:** to give customers a reason to come back.

## The ways

Before writing anything, see what the shop already does. Most of what a loyalty programme is for can be had
without one.

| Way | The customer gets | Effort | Limits |
| --- | --- | --- | --- |
| **A coupon for returning customers** | A code in the email after their order: 10 % off the next one | Minutes | The same for everyone; a code can be shared |
| **A group with its own prices** | Better prices once you put them in *Regulars* | Minutes, and your attention | You decide who, by hand |
| **Store credit** | Money in their account, spent at checkout | A minute per customer | You add it by hand |
| **Points, with an extension** | Points for every order, spent at checkout | An extension | It is a programme to run: rules, questions, a liability |

## What we recommend

**Start with the coupon.** Put a code in the *Order completed* email (Manual, Chapter 16) that gives a
percentage off the next order, with **Uses per customer: 1** and an end date. Look at **Reports › Customers**
after two months: has the share of returning customers moved?

If it has, you have learned that your customers respond to a reason to return, at the cost of an afternoon.
*Then* points are worth building, because points do the same thing with more pull: the customer has
something that is theirs and grows.

**Do not start with points.** A points programme that nobody uses still has to be explained, supported, and
carried in your books as money you owe.

## Points, as an extension

Here is a whole points programme in one file. It was run on a shop; its test passes.

What it does:

- A signed-in customer earns points on what they **paid for products**, when the order is **paid**.
- At checkout they may tick **Pay part of this order with my points**.
- Points pay for at most a share of the order (half, unless you say otherwise).
- The owner sets how many points a unit of money earns and what a point is worth.

### What it keeps

<!-- the examples below use this -->
```
extension "points" {
  name: "Points"
  version: "1.0.0"
  needs: { orders: read, customers: read, prices: change }
}

# The points are on the customer and on their orders, which the shop erases by itself.
on person_erased fn() { return "nothing" }

settings {
  per_unit: number { label: "Points for each whole unit spent on products", help: "Empty: 1." }
  point_worth: text { label: "What one point takes off", help: "Such as 0.01. Empty: 0.01." }
  most_percent: number { label: "The most of an order points may pay, in percent", help: "Empty: 50." }
}

fields on customer {
  points: number { label: "Points", default: 0 }
}

fields on order {
  points_earned: number { label: "Points earned", readonly: true }
  points_spent: number { label: "Points spent", readonly: true }
}
```

- **`needs`**: it reads orders and customers, and nothing else. It calls no outside service.
- **`settings`**: the three numbers that are the owner's policy, not the author's (Part III, Lesson 5).
- **`fields on customer`** keeps each customer's balance on the customer, where staff can see and correct it
  (Lesson 11). **`fields on order`** records what each order earned and spent, read-only.

### How it decides

<!-- the examples below use this -->
```
fn balance(customer_id) {
  if customer_id == null { return 0 }
  return num(fields.get("customer", customer_id, "points") ?? 0)
}

fn worth() {
  return money(settings.get("point_worth") ?? "0.01")
}

# How many points this order uses and what they take off: nothing unless the box is ticked.
fn spend_plan(query) {
  if query.customer_id == null { return { points: 0 } }
  if ((query.fields ?? {}).use_points ?? "") != "1" { return { points: 0 } }
  let net = money("0")
  for line in query.lines { net = net + money(str(line.net)) }
  let share = num(settings.get("most_percent") ?? 50) / 100
  let most = (num(net) * share / num(worth())) // 1
  let points = min(balance(query.customer_id), most)
  if points <= 0 { return { points: 0 } }
  return { points: points, amount: (worth() * points)|round(2) }
}

# What the products came to after every discount, points included: points spent earn no points.
fn paid_for_products(order) {
  let total = money("0")
  for line in order.lines {
    total = total + line.unit_price * line.quantity
    for change in line.adjustments ?? [] { total = total + change.amount }
  }
  return total
}

# The points the discount was given for leave with the order: null, or why it cannot be placed.
fn take_spent(order) {
  let spent = 0
  for change in order.adjustments {
    if str(change.reason ?? "") starts with "points:" { spent = spent + num((change.reason|split(":"))[1]) }
  }
  if spent == 0 { return null }
  let left = fields.increment("customer", order.customer_id, "points", spent * -1)
  if left < 0 { return __("Your points were used in another order. Look at the total again.") }
  fields.set("order", order.number, "points_spent", spent)
  return null
}

# Once per order: the order remembers that it was done.

fn give_earned(order) {
  if order.customer_id == null { return 0 }
  if fields.get("order", order.number, "points_earned") != null { return 0 }
  let earned = (num(paid_for_products(order)) * num(settings.get("per_unit") ?? 1)) // 1
  fields.set("order", order.number, "points_earned", earned)
  fields.increment("customer", order.customer_id, "points", earned)
  return earned
}
```

Three things in it are the difference between a toy and something you can run:

1. **Points spent earn no points.** `paid_for_products` adds up each line *after* its adjustments, the
   points' own included.
2. **Everything happens once.** Events can arrive twice (Lesson 12). The order remembers what it earned, in
   `points_earned`, and a second arrival finds the field set and does nothing. And `fields.increment` adds for
   one at a time: two orders placed in the same second cannot both spend the last points.
3. **The cap.** Without `most_percent`, a customer could pay a whole order in points, and an order of zero
   raises questions with tax and with your payment provider that you do not want.

### Where the shop calls it

<!-- the examples below use this -->
```
checkout_field "use_points" {
  label: "Pay part of this order with my points"
  kind: checkbox
  section: order
  required: false
}

order_adjuster "points" {
  fn adjust(query) {
    let plan = spend_plan(query)
    if plan.points == 0 { return [] }
    return [price.adjustment(__("Points"), plan.amount * -1, null, "points:" ~ plan.points)]
  }
  fn take(order) { return take_spent(order) }
}

on order_paid fn(event) {
  let order = shop.orders.find(event.order)
  if order != null { give_earned(order) }
}
```

- **`checkout_field`** is the tick box, and **`order_adjuster`** takes the amount off when it is ticked
  (Lesson 8). The reason it gives, `points:2000`, is how the order later knows what was spent.
- **Spent points leave with the order.** The shop calls `take` while the order is being placed. What it writes
  is saved with the order or not at all, and when too few points are left, its answer is what the customer
  reads and the order is not placed. An event such as `order_placed` comes later, when the order already has its
  discount: too late to say no.
- **Earned points arrive when the order is paid.** An order that is never paid earns nothing.

### Its test

<!-- the examples below use this -->
```
test "points are earned once, spent only when asked for, and pay at most half" fn() {
  # A customer with an order, made here and gone with the test, so the test passes on any shop.
  let who = { first_name: "Ada", last_name: "Tester", street: "1 Navy Way", city: "Sofia", postcode: "1000", country: "BG", phone: "555" }
  let customer = shop.customers.create({ email: "points-test@example.com", first_name: "Ada", last_name: "Tester", billing: who })
  let product = shop.products.create({ name: "Points test mug", price: "12.60", type: "virtual", stock_mode: "always_available" })
  shop.products.publish(product.id)
  let made = shop.orders.create({ email: customer.email, customer_id: customer.id, billing: who, items: [{ product_id: product.id, quantity: 2 }] })
  let buyer = made.customer_id

  fields.set("customer", buyer, "points", 5000)
  let query = { customer_id: buyer, lines: [{ net: "30.00" }, { net: "10.00" }], fields: {} }
  assert spend_plan(query).points == 0, "the box is not ticked"
  query.fields = { use_points: "1" }
  let plan = spend_plan(query)
  assert plan.points == 2000, "half of 40.00 at 0.01 a point"
  assert plan.amount == money("20.00")
  fields.set("customer", buyer, "points", 300)
  assert spend_plan(query).amount == money("3.00"), "no more than the customer has"
  query.customer_id = null
  assert spend_plan(query).points == 0, "a guest has none"

  fields.set("customer", buyer, "points", 1000)
  assert take_spent({ number: made.number, customer_id: buyer, adjustments: [{ reason: "points:520", amount: money("-5.20") }] }) == null
  assert balance(buyer) == 480
  let order = { number: made.number, customer_id: buyer, lines: [{ unit_price: money("12.60"), quantity: 2, adjustments: [{ amount: money("-5.20"), reason: "points:520" }] }] }
  assert give_earned(order) == 20, "25.20 less 5.20 is 20 points"
  assert give_earned(order) == 0, "a second payment event gives nothing"
  assert balance(buyer) == 500
  assert take_spent({ number: made.number, customer_id: buyer, adjustments: [{ reason: "points:501", amount: money("-5.01") }] }) != null, "more than there is: the order is not placed"
}
```

The test makes its own customer, product and order, and they are gone when it ends, so it passes on any shop
and leaves nothing behind (Lesson 16).

## Putting it into the shop

1. **Settings › Extensions › New extension**, id `points`. Paste the four parts into `main.ocs`, in order.
2. **Run tests.** One test, passing.
3. **Enable.** It asks to read orders and customers, and to change prices. That is what it needs: an order to count, a customer to
   credit.
4. Fill in its settings, or leave them empty for 1 point per unit, 0.01 per point, at most half an order.
5. Place a test order as a test customer (Solution 2), mark it paid, and look at the customer: **Points**
   has grown. Place a second with the box ticked.

## What this small version leaves out

It is complete enough to run and short enough to read. A programme you rely on needs four more things, each a
few lines with what Part III teaches:

| Missing | Why it matters | How |
| --- | --- | --- |
| **Refunds** | A refunded order should take back what it earned and give back what it spent | `on order_refunded`, and `on order_status_changed` for cancelled orders |
| **Showing the balance** | Customers must see their points: in their account, at checkout, on the receipt | Slots with a template (Lesson 10) |
| **A history** | "Why do I have 240 points?" needs an answer | A record kind, one record per change (Lesson 11) |
| **Expiry** | Points that never expire are a debt that never ends | A daily schedule (Lesson 12) |

## Before you launch a programme

- **Write the rules down**, publicly: how points are earned, what they are worth, when they expire, what
  happens on a return. A points programme is a promise.
- **Ask your accountant** how to carry unspent points. They are owed to customers.
- **Keep it simple.** One rate, one value. Tiers and multipliers are easy to add and hard to remove.
- **Watch it.** If returning customers do not rise, the programme is a discount with paperwork.
