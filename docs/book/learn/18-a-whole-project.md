# Lesson 18. A whole project

**You will:** build a courier integration from an empty file to rates at checkout and labels on the order
screen, in the order an experienced author would: the risky part first, each piece tested before the next.

**You need:** the whole course. This lesson teaches nothing new. It shows how the pieces go together.

## The task

The shop has signed a contract with a courier, *Swift Parcel*. Swift delivers in Bulgaria, to the door or to a
locker, and has an API. The owner wants:

- Swift's real prices at checkout, plus a small markup of the shop's;
- the shopper to pick a locker;
- the staff to book a parcel, print its label, follow it and cancel it from the order's screen.

Swift's API, as its documentation describes it (the service is made up for this lesson):

| Call | Sends | Answers |
| --- | --- | --- |
| `POST /v2/prices` | `postcode`, `weight` | `prices`: a list of `service`, `amount`, `days` |
| `POST /v2/lockers` | `postcode` | `lockers`: a list of `id`, `name`, `address`, `hours` |
| `POST /v2/shipments` | the recipient, the address or locker, the weight | `number` |
| `POST /v2/labels` | `number`, `paper` | `pdf`, the label in base64 |
| `POST /v2/status` | `number` | `code` and `text` |
| `POST /v2/cancel` | `number` | nothing of interest |

Every call carries the client number, and the key in a header. Errors come as a status with a `message`.

## Plan before you type

Three questions, answered on paper:

**What does the shop call?** One declaration, a `shipping_method`, with six handlers: `quote`, `pickup_points`,
`create_shipment`, `label`, `track`, `cancel_shipment` (Lesson 7).

**What does the owner decide?** The client number, the key, the markup. Those are the method's settings
(Lessons 5 and 7). Nothing else: which services exist is a fact about Swift, so it is a constant.

**What can go wrong?** Swift is down. Swift says no. The key is wrong. A locker rate is chosen without a
locker. Each needs an answer before the first handler is written (Lessons 6 and 13).

And one decision about shape: every handler will be a line or two, and everything worth testing will be a
top-level function (Lesson 7). That gives four functions:

| Function | Does | Risk |
| --- | --- | --- |
| `api(path, body, settings)` | one call to Swift, sorted into the three kinds of failure | high: everything depends on it |
| `offers(prices, markup)` | Swift's prices as the shop will offer them | medium: money |
| `shipment_body(request)` | what Swift wants to know about a parcel | medium: a wrong address is a lost parcel |
| `state_of(code)` | Swift's status codes as the shop's four states | low |

Build them in that order: **the riskiest first.** If the call to Swift cannot be made to behave, nothing else
matters, and it is better to learn that in the first hour.

## Step 1. The frame

Create an extension with the id `swift`. Start `main.ocs` with what it is and what it needs:

<!-- the examples below use this -->
```
extension "swift" {
  name: "Swift Parcel"
  version: "1.0.0"
  needs: { http: ["api.swift.example"] }
}

on person_erased fn() { return "nothing" }

let SERVICES = { door: "Swift to the door", locker: "Swift to a locker" }
```

`on person_erased` says it keeps nothing of people (Lesson 11): what Swift needs to know goes out with the parcel, and the
extension writes none of it down.

## Step 2. The call, and all the ways it can end

<!-- the examples below use this -->
```
# One call to Swift: the address, the credentials, and what each kind of answer means.
fn api(path, body, settings) {
  let answer = http.post("https://api.swift.example/v2/" ~ path, {
    json: body|merge({ client: settings.client }),
    headers: { Authorization: "Bearer " ~ settings.api_key },
    timeout: 4,
  })
  if answer.status >= 500 or answer.status == 429 { fail unavailable(__("Swift is not answering right now.")) }
  if answer.status == 401 or answer.status == 403 { fail error("Swift did not accept the client number and key") }
  if answer.status != 200 { fail refused(answer.json.message ?? __("Swift refused the request.")) }
  return answer.json
}
```

This is Lesson 13's `ask`, with two differences. The settings arrive as an argument, because a shipping method's
settings are the handler's (Lesson 7). And 429, "too many requests", is sorted with the 500s: it is not a fault
of ours, and trying later is the right answer.

Its messages for people are marked for translation (Lesson 15). The one about the key is not: it is for the
owner's log.

Before going on, test every ending. A constant holds the pretend account for all the tests:

<!-- the examples below use this -->
```
let ACCOUNT = { client: "C-1", api_key: "test-key" }

test "Swift is asked with the client number" {
  http: { "POST https://api.swift.example/v2/prices": { json: { prices: [{ service: "door", amount: 5.2, days: 1 }] } } }
} fn() {
  let answer = api("prices", { postcode: "1000", weight: 2 }, ACCOUNT)
  assert answer.prices[0].service == "door"
}

test "Swift is down" {
  http: { "https://api.swift.example/*": { status: 503 } }
} fn() {
  try {
    api("prices", {}, ACCOUNT)
    assert false, "it answered"
  } catch e {
    assert e.kind == "unavailable"
  }
}

test "too many requests is not our fault" {
  http: { "https://api.swift.example/*": { status: 429 } }
} fn() {
  try {
    api("prices", {}, ACCOUNT)
    assert false, "it answered"
  } catch e {
    assert e.kind == "unavailable"
  }
}

test "a wrong key is an error" {
  http: { "https://api.swift.example/*": { status: 401 } }
} fn() {
  try {
    api("prices", {}, ACCOUNT)
    assert false, "it answered"
  } catch e {
    assert e.kind == "error"
  }
}

test "Swift's no is passed on in its words" {
  http: { "https://api.swift.example/*": { status: 422, json: { message: "The parcel is too heavy" } } }
} fn() {
  try {
    api("shipments", {}, ACCOUNT)
    assert false, "it answered"
  } catch e {
    assert e.kind == "refused"
    assert e.message == "The parcel is too heavy"
  }
}
```

**Run tests.** Five pass, and nothing left the shop. The risky part is done, and it took one function.

## Step 3. Prices

<!-- the examples below use this -->
```
# Swift's prices as the shop will offer them; a service we do not know is left out.
fn offers(prices, markup) {
  let extra = money(markup ?? "0")
  let known = prices|filter(fn(p) { return SERVICES[p.service] != null })
  return known|map(fn(p) { return { service: p.service, name: SERVICES[p.service], price: money(str(p.amount)) + extra, days: p.days } })
}

test "prices become offers, with the markup" fn() {
  let found = offers([{ service: "door", amount: 5.2, days: 1 }, { service: "locker", amount: 3.9, days: 2 }, { service: "drone", amount: 99, days: 0 }], "0.50")
  assert len(found) == 2, "a service we do not know is left out"
  assert found[0].name == "Swift to the door"
  assert found[0].price == money("5.70")
  assert found[1].price == money("4.40")
}

test "no markup adds nothing" fn() {
  assert offers([{ service: "door", amount: 5.2, days: 1 }], null)[0].price == money("5.20")
}
```

`offers` answers plain maps, not the shop's rate values, so that a test can look inside them (the price is money
and compares as money). The handler will turn each into a `shipping.rate`. The service called `drone` in the
first test is there on purpose: the day Swift adds a service, the shop must not offer something it cannot book.

## Step 4. A parcel

<!-- the examples below use this -->
```
# What Swift wants to know about a parcel, from what the shop knows about the order.
fn shipment_body(request) {
  let to_locker = request.service == "locker"
  if to_locker and request.pickup_point_id == null { fail refused(__("Choose a locker for this parcel.")) }
  return {
    reference: request.reference,
    service: request.service,
    recipient: { name: request.recipient_name, phone: request.phone, email: request.email },
    locker: to_locker ? request.pickup_point_id : null,
    address: to_locker ? null : { street: request.street, city: request.city, postcode: request.postcode },
    weight: num(request.contents.weight),
    cash: request.cash_on_delivery == null ? null : str(request.cash_on_delivery),
  }
}

fn state_of(code) {
  let states = { NEW: "booked", MOVING: "on_the_way", DONE: "delivered", BACK: "returned" }
  return states[code] ?? "on_the_way"
}

test "a parcel to the door has an address and no locker" fn() {
  let body = shipment_body({ reference: "390", service: "door", recipient_name: "Ada Lovelace", phone: "555", email: "ada@example.com", street: "1 Navy Way", city: "Sofia", postcode: "1000", pickup_point_id: null, contents: { weight: "2.5" }, cash_on_delivery: null })
  assert body.address.city == "Sofia"
  assert body.locker == null
  assert body.weight == 2.5
  assert body.cash == null
}

test "a parcel to a locker needs the locker" fn() {
  try {
    shipment_body({ reference: "390", service: "locker", pickup_point_id: null, contents: { weight: "1" }, cash_on_delivery: null })
    assert false, "booked without a locker"
  } catch e {
    assert e.kind == "refused"
  }
}

test "a state we do not know is on the way" fn() {
  assert state_of("DONE") == "delivered"
  assert state_of("???") == "on_the_way"
}
```

Three decisions are in `shipment_body`, each from an earlier lesson:

- A locker rate without a locker is **refused**, with a message the staff can act on. It is their choice to
  repair, not a fault (Lesson 6).
- The weight is converted with `num()`, because the shop hands weights over as text (Lesson 7).
- A state Swift may invent tomorrow reads as "on the way" rather than failing: a tracking page should not break
  because a courier added a code.

## Step 5. The method

Only now the declaration. Every handler is a line or two, because everything it needs exists and is tested:

<!-- the examples below use this -->
```
shipping_method "swift" {
  name: "Swift Parcel"
  settings {
    client:  text   { label: "Client number", required: true, help: "From your Swift contract" }
    api_key: secret { label: "API key", required: true, goes_with: ["client"] }
    markup:  text   { label: "Added to every price", help: "For example 0.50. Empty for nothing." }
  }

  fn quote(shipment, settings) {
    if shipment.country != "BG" { return [] }
    let answer = api("prices", { postcode: shipment.postcode, weight: num(shipment.weight) }, settings)
    return offers(answer.prices, settings.markup)|map(fn(o) { return shipping.rate(o.service, o.name, o.price, o.days, o.service == "locker") })
  }

  fn pickup_points(query, settings) {
    let answer = api("lockers", { postcode: query.postcode }, settings)
    return answer.lockers|map(fn(l) { return shipping.pickup_point(str(l.id), l.name, l.address, l.hours) })
  }

  fn create_shipment(request, settings) {
    let answer = api("shipments", shipment_body(request), settings)
    return shipping.booked(answer.number, "https://swift.example/track/" ~ answer.number)
  }

  fn label(number, settings) {
    let answer = api("labels", { number: number, paper: "A6" }, settings)
    return shipping.label(base64.decode(answer.pdf), "application/pdf")
  }

  fn track(number, settings) {
    let answer = api("status", { number: number }, settings)
    return shipping.tracking(state_of(answer.code), answer.text)
  }

  fn cancel_shipment(number, settings) {
    api("cancel", { number: number }, settings)
    return true
  }
}
```

Read `quote` once more. It answers `[]` outside Bulgaria. It asks Swift. It turns the offers into rates, and the
fifth argument of `shipping.rate` marks the locker rate as one that needs a pickup point, which is what makes the
checkout ask for one and call `pickup_points`.

There is no `try` anywhere in the method. That is right: when Swift is down, `api` fails as `unavailable`, and
the shop already knows what to do with that in each place. At checkout it leaves Swift out. On the order screen
it shows the staff the message. A handler that caught the failure would only hide it.

**Run tests** once more: ten pass.

## Step 6. Into the shop

1. **Enable.** The dialog shows one request: to reach `api.swift.example`. Grant it.
2. **Settings › Shipping › Add a carrier.** Name it *Swift*, choose **Prices from: Swift Parcel**, fill in the
   client number, the key and the markup, and switch it **Active**.
3. **Look at checkout** with a Bulgarian address.

On our test shop there is no Swift to answer, which shows the last piece working. Checkout simply does not list
Swift, the other carriers are offered as usual, and **Recent runs** says why:

| What ran | Outcome | Message |
| --- | --- | --- |
| `shipping_method swift: quote` | unavailable | api.swift.example did not answer: api.swift.example has no address. |

Nobody wrote a line for that case. It follows from having said `unavailable` in one place.

With a real courier, this is the moment to **record the next real runs** of `shipping_method swift`
(Lesson 16), load the checkout once, and compare what Swift really answers with what your tests pretend. They
will differ somewhere. Correct the tests first, then the code.

Then, on a paid order that ships with Swift, the order's screen offers **Book**, **Label**, **Track** and
**Cancel**: one button for each handler you wrote.

## Step 7. Release

Go through Lesson 17's list. For this extension:

- `needs` holds one host, and nothing about orders or customers: a courier is handed the address of a parcel as
  what it is for, and reads nothing else of the shop.
- The key is a `secret` with `goes_with: ["client"]`.
- A `readme.md` says: you need a Swift contract; where to find the client number and the key; add a carrier
  under **Settings › Shipping**; the extension talks to `api.swift.example` and to nothing else.

Export it. It is 175 lines, ten tests, and one permission.

## What made this go well

Look back at the order of work, because it is the real lesson:

1. **Plan the declarations, the settings and the failures first.**
2. **Build the riskiest piece first**, and test every way it can end.
3. **Keep handlers thin** and put decisions in functions that tests can call.
4. **Say `unavailable`, `refused` and `error` in one place**, and let the shop do the rest.
5. **Trust nothing from outside**: a service you do not know, a state you have not seen, a weight that is text.
6. **Enable last**, look at **Recent runs**, and record a real run before you believe your tests.

## Where to go from here

You can now read every example in the [reference guide](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md), and the
[catalogue](../../extension-scripts.md) of everything a script can call will make sense line by line. Part II of
this book takes up whole needs, a loyalty programme among them, and shows more than one way to meet each.

## Exercises

1. Add the fallback from Lesson 13 to `quote`: when Swift is down, offer the door service at a fixed price from
   a new setting. Should the locker service be offered then too? Decide, and test your decision.
2. Keep the lockers for a postcode in the cache for a day (Lesson 13). What is the key, and how many values can
   that become?
3. Keep a record of every booked parcel (Lesson 11) with a reference to its order, and set its state from
   `track`.
4. Add a daily schedule that asks Swift about every parcel still on its way, one job per parcel (Lesson 12), and
   make each job safe to run twice.
5. Swift announces a third service, `express`. List every place that must change, then make the change. Was it
   as few places as it should be?
6. Write this project's `readme.md`, and its translations into a second language you know.

Next: Lesson 19, *A frame of its own*.
