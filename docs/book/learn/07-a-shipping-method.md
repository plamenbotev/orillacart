# Lesson 7. A shipping method

**You will:** write a way of delivering that the shop offers at checkout, give it a setting of its own, test its
prices, enable the extension, and see the rates as a shopper sees them.

**You need:** Lessons 1 to 6. From here on the course builds one extension, *The Post*, a lesson at a time.

## Functions the shop calls

Until now you called your functions yourself, from the Console. The point of an extension is the other
direction: **the shop calls you**. When a shopper reaches checkout, the shop asks every way of delivering "what
would this parcel cost?", and yours can be one of them.

You tell the shop so with a *declaration*: a block that names what you add and holds the functions the shop will
call. Those functions are called *handlers*. A shipping method is the declaration `shipping_method`, and its one
required handler is `quote`.

## The method

Create a new extension with the id `post` and the name `The Post` (Lesson 1 showed how), and put this in
`main.ocs`:

```
extension "post" {
  name: "The Post"
  version: "0.1.0"
}

on person_erased fn() { return "nothing" }

shipping_method "post" {
  name: "The Post"

  fn quote(shipment, settings) {
    if shipment.country != "BG" { return [] }
    let price = price_for(num(shipment.weight))
    return [
      shipping.rate("standard", "Standard post", price, 3),
      shipping.rate("express", "Express", price + money("5"), 1),
    ]
  }
}

fn price_for(weight) {
  return weight > 2 ? money("8.90") : money("4.90")
}
```

Read it from the top:

- `shipping_method "post"` adds a way of delivering, with the id `post` and the name the owner will see.
- `quote(shipment, settings)` is the handler. The shop calls it with the parcel and answers the shopper with what
  it returns.
- The answer is **a list of rates**. Each is made with `shipping.rate(code, name, price, days)`: a code of your
  own to tell the rates apart, the name the shopper reads, the price as money, and how many days it takes.
- **An empty list means "I do not deliver there."** That is not a failure: the shop simply does not offer the
  method for this address.

### What is in a shipment

| Key | Holds |
| --- | --- |
| `country`, `state`, `postcode` | where the parcel goes: `"BG"`, `null`, `"1000"` |
| `subtotal` | what the goods are worth, as money |
| `currency` | the shop's currency, `"EUR"` |
| `weight` | the weight of everything, as text: `"3.5"` |
| `weight_unit`, `dimension_unit` | the shop's units: `"kg"`, `"cm"` |
| `items` | a list, one per product: `quantity`, `name`, `weight`, `length`, `width`, `height` |

**Weights and sizes come as text**, and are `null` for a product that has none. That is why the handler says
`num(shipment.weight)`: comparing the text `"3.5"` with the number `2` is an error (Lesson 2), and an error in
`quote` takes your method out of the checkout.

## Keep the arithmetic where you can test it

Notice that the price is worked out in `price_for`, a function of its own at the top of the file, and that
`quote` only calls it. This is the most useful habit of the whole course:

> **A handler should be short. What it decides belongs in ordinary functions.**

The Console and your tests can call a top-level function. They cannot call a handler, because only the shop
does. So everything worth testing lives outside the handler:

```
fn price_for(weight) {
  return weight > 2 ? money("8.90") : money("4.90")
}

test "a light parcel" fn() {
  assert price_for(1) == money("4.90")
}

test "a heavy parcel" fn() {
  assert price_for(5) == money("8.90")
}
```

Press **Run tests**: both pass. In the **Console**, run `price_for` with `[1]` → `"4.9000"`.

## A setting of the method's own

The owner wants delivery to be free from a certain amount. That is a choice of the shop, so it is a setting
(Lesson 5). A shipping method has **its own** `settings` block, inside the declaration:

```
shipping_method "post" {
  name: "The Post"
  settings {
    free_from: text { label: "Free delivery from", help: "An order of this much or more ships free. Empty for never." }
  }

  fn quote(shipment, settings) {
    if shipment.country != "BG" { return [] }
    let price = price_for(num(shipment.weight), shipment.subtotal, settings.free_from)
    return [
      shipping.rate("standard", "Standard post", price, 3),
      shipping.rate("express", "Express", price + money("5"), 1),
    ]
  }
}

fn price_for(weight, subtotal, free_from) {
  if free_from != null and subtotal >= money(free_from) { return money("0") }
  return weight > 2 ? money("8.90") : money("4.90")
}

test "a light parcel" fn() {
  assert price_for(1, money("20"), null) == money("4.90")
}

test "a heavy parcel" fn() {
  assert price_for(5, money("20"), null) == money("8.90")
}

test "free from the owner's amount" fn() {
  assert price_for(5, money("60"), "50") == money("0")
  assert price_for(5, money("49.99"), "50") == money("8.90")
}
```

Two things differ from Lesson 5:

- These settings arrive as the handler's second argument, a map: `settings.free_from`, not `settings.get(…)`.
- The owner does not fill them on the Extensions screen but on the *carrier* that uses the method (next section).
  A shop may have two carriers priced by your one method, each with its own amount.

Because `price_for` takes the amount as an argument, its tests need no settings at all: the third test simply
passes `"50"`. **Run tests** → three pass.

## Enable the extension

A draft does nothing in the shop. Press **Enable**. The dialog **Enable the extension** lists the permissions the
extension asks for; this one asks for none, so there is nothing to grant. Its state becomes **Enabled**.

From now on the shop runs the files **as they were when you enabled it**. You may go on editing and saving; the
shop keeps using the enabled version until you press **Enable the new files**. An edit never reaches shoppers by
accident.

## Offer it at checkout

Your method can price a parcel, but the owner decides whether the shop uses it. Open **Settings › Shipping**
and press **Add a carrier**:

| Field | Fill in |
| --- | --- |
| **Name** | `The Post`: what the shopper reads above the rates |
| **Prices from** | `The Post`: your method, in place of **Its own rates** |
| **Free delivery from** | `50`: the method's setting appears once it is chosen |
| **Active** | on |

Save it. Now put something in the cart and go to checkout with an address in Bulgaria. On our test shop, a parcel
of 1 kg worth 20 is offered:

| Carrier | Rate | Price |
| --- | --- | --- |
| The Post | Standard post | 4.90 |
| The Post | Express | 9.90 |

The same parcel at 5 kg costs 8.90 and 13.90. Worth 60, it ships for 0 and 5.00. With an address in Germany the
Post is not listed at all, because `quote` answered `[]`.

## When a quote fails

Suppose you had written `shipment.weight > 2` without `num()`. The checkout would not show an error to the
shopper. The shop:

1. leaves the Post out of the options, so the shopper chooses another way;
2. writes the failure under the extension's **Recent runs**, with the place:
   `Cannot compare a string with a number (at main.ocs:25 in price_for, from main.ocs:15 in shipping_method post: quote)`;
3. does not ask your method again for that parcel for a minute, so a broken method does not slow every keystroke
   of the checkout;
4. tells the owner which function failed (Lesson 6).

So when your method is missing from checkout, look at **Recent runs** first.

If the reason is not a fault but the world, say so. A method that asks a courier's server and gets no answer
writes `fail unavailable("The Post did not answer")`: the option is left out just the same, and nothing is
counted against you.

## What a method can also do

`quote` alone makes a *plain* method. More handlers make it more:

| Handler | Adds |
| --- | --- |
| `is_ready(settings)` | says whether the method may be offered at all, for example when a key is missing |
| `pickup_points(query, settings)` | offices or lockers the shopper picks from, for a rate made with `shipping.rate(code, name, price, days, true)` |
| `create_shipment(request, settings)` | makes the method a *courier*: the order screen gets a **Book** button |
| `label`, `track`, `cancel_shipment` | **Label**, **Track** and **Cancel** on the order, each offered only when its handler exists |

They are listed in full in the [reference guide](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#shipping-methods-and-couriers),
and Part II builds a whole courier in *A courier the shop does not know*.

## What you have learned

- A declaration adds something to the shop; its handlers are the functions the shop calls.
- `shipping_method "id" { name, settings { … }, fn quote(shipment, settings) }`.
- `quote` answers a list of `shipping.rate(code, name, price, days)`, or `[]` where it does not deliver.
- Weights and sizes are text: `num(shipment.weight)`.
- Keep handlers short and put what they decide in top-level functions, which the Console and tests can call.
- A method's settings are filled on the carrier, and arrive as the handler's `settings` map.
- **Enable** makes the extension run; the shop keeps the enabled version until you press **Enable the new files**.
- The owner offers the method under **Settings › Shipping › Add a carrier › Prices from**.
- A failing quote hides the method and is written under **Recent runs**.

## Exercises

1. Add a third rate, `"economy"`, two less than standard and taking 7 days, but never below zero.
2. Deliver to Romania and Greece too, at double the price. Keep the countries and their multipliers in a constant
   map (`let ZONES = { BG: 1, RO: 2, GR: 2 }`), and test a country of each kind and one that is not served.
3. Charge by the piece instead of by weight: 1.50 for each item after the first. You will need
   `shipment.items` and a filter from Lesson 4. Mind that a line has a `quantity`.
4. Add a setting `express: boolean { label: "Offer express" }` and leave the express rate out when it is off.
   What does the handler see when the owner has never touched the checkbox?
5. Break the method on purpose (remove `num`), enable it, load the checkout, and find the failure under **Recent
   runs**. Then repair it. How long did the shop wait before asking your method again?

Next: Lesson 8, *Prices and the cart*.
