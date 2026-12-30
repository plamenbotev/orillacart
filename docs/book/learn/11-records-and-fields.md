# Lesson 11. Records and fields

**You will:** give the extension a memory. You will keep records of your own, find them again, add a field of
your own to every product, and learn how to keep a person's data so that the shop can forget it when asked.

**You need:** the `post` extension from Lessons 7 to 10.

## Why records

Everything so far was worked out afresh each time and then forgotten. A real extension has to remember: which
parcels were booked, which tickets are open, how many points a customer has.

An extension cannot touch the shop's database. Instead it *declares* the kinds of record it keeps, and the shop
stores them, checks them, shows them, exports them and deletes them with the extension.

## Declare a kind of record

<!-- the examples below use this -->
```
object "parcel" {
  fields: {
    number:  text { longest: 40, required: true },
    state:   choice { of: ["booked", "on_the_way", "delivered"], default: "booked" },
    weight:  number { default: 1 },
    cost:    money,
    sent_on: date,
    notes:   list,
    order:   order,
  }
  index: [number, state, sent_on]
}

fn price_for(weight, subtotal, free_from) {
  if free_from != null and subtotal >= money(free_from) { return money("0") }
  return weight > 2 ? money("8.90") : money("4.90")
}
```

(`price_for` is the one from Lesson 7, repeated so that the examples are whole.)

`object "parcel"` declares the kind. Each field has a name and a kind of value:

| Kind | Holds | Note |
| --- | --- | --- |
| `text` | text | `longest` characters, 2 000 unless you say |
| `number` | a number | |
| `money` | money, with its currency | |
| `boolean` | true or false | |
| `date`, `datetime` | `"2026-12-01"`, or a moment | |
| `choice` | one of the values in `of` | anything else is refused |
| `list`, `map` | a list or a map | up to 64 KB |
| `product`, `order`, `customer` | a reference: the id of one of the shop's | must exist in the shop |

Every kind takes `required: true` and `default: …`. Every record also gets three fields you do not declare:
`id`, `created_at` and `updated_at`.

`index` names the fields you will **search by**. More on that below; it is the one decision of this declaration
that needs thought.

## Create, find, change, delete

The shop gives each kind its own functions, under `objects.<kind>`:

```
fn book(number, weight) {
  return objects.parcel.create({ number: number, weight: weight, cost: price_for(weight, money("0"), null), sent_on: time.today() })
}

fn delivered(id) {
  return objects.parcel.update(id, { state: "delivered" })
}

fn forget(id) {
  return objects.parcel.delete(id)
}
```

Enable the new files. In the **Console**, run `book` with `["BG1", 1]`:

```json
{
  "number": "BG1", "weight": 1, "cost": "4.9000", "sent_on": "2026-12-17",
  "state": "booked", "notes": null, "order": null,
  "id": 2128, "type": "parcel",
  "created_at": "2026-12-17T06:58:29+00:00", "updated_at": "2026-12-17T06:58:29+00:00"
}
```

Look at what came back that you did not send: the `state` took its default, the fields you left out are `null`,
and the record has an `id`. Keep the id: `objects.parcel.find(2128)` gives the record again, `update(2128, { … })`
changes the fields you name and leaves the others, and `delete(2128)` removes it.

**A Console run is real.** The parcel you just booked is in the shop until you run `forget` with its id. Tests
are different, as you will see.

What does not fit the declaration is refused, with a message that says what:

| You write | The shop answers |
| --- | --- |
| `create({ weight: 1 })` | `The field "number" is required.` |
| `create({ number: "A", state: "lost" })` | `The field "state" takes one of booked, on_the_way, delivered.` |
| `create({ number: "A", order: 999999 })` | `There is no order 999999 in this shop: the record's "order" is one of the shop's orders.` |

These are failures of the kind `error`, because a script that sends a wrong record has a fault. Check what
comes from outside *before* you create, and refuse it yourself with a message for the person (Lesson 6).

## Asking for many

```
fn waiting() {
  return objects.parcel.query({ where: { state: "booked" }, order_by: "sent_on", limit: 50 })
}

fn count_delivered() {
  return objects.parcel.count({ where: { state: "delivered" } })
}
```

`query` answers a list of records. Its map takes:

| Key | Means |
| --- | --- |
| `where` | which records: a map of field and value, all of which must hold |
| `order_by` | the field to sort by; `"-sent_on"` for newest first |
| `limit` | how many, 1 to 200; 50 when left out |

A `where` key is a field's name, or a name, a space and a comparison:

```
fn late(days) {
  return objects.parcel.query({ where: { state: "booked", "sent_on <": time.add(time.today(), "-" ~ days ~ " days") }, limit: 200 })
}

fn some() {
  return objects.parcel.query({ where: { "state in": ["booked", "on_the_way"], "weight >=": 0, sent_on: null } })
}
```

The comparisons are `=`, `!=`, `<`, `<=`, `>`, `>=`, `in` and `not in`. `{ sent_on: null }` finds the records with
no date.

### Only what is indexed can be searched

The second function above does not work. Run it, and the shop answers:

> "weight" is not indexed: a query filters on the fields the declaration indexes (number, state, sent_on, order),
> the references, id, created_at or updated_at.

This is deliberate, and it is the reason for `index`. To find the parcels of a given weight among a million, the
shop would have to read all million. An index is a list the shop keeps sorted so that it can go straight to the
right ones. The shop refuses to search without one, so that an extension which is fast with ten records is still
fast with ten million.

So decide when you declare: **which fields will I search or sort by?** Those go in `index`. References are
always indexed. Do not index everything: each index makes every write a little slower.

### More than one page

`query` gives at most 200 records. For more, ask page by page:

```
fn all_booked() {
  let found = []
  let page = objects.parcel.page({ where: { state: "booked" }, limit: 100 })
  found = found|merge(page.records)
  while page.has_more {
    page = objects.parcel.page({ where: { state: "booked" }, limit: 100, after: page.next })
    found = found|merge(page.records)
  }
  return found
}
```

`page` takes what `query` takes and answers `{ records, next, has_more }`; hand `next` back as `after` for the
following page. Mind the budget, though: a run may make 50 queries (Lesson 3). Work on thousands of records
belongs in the background, a page at a time. That is Lesson 12.

## Two changes that must not collide

Two shoppers may do something in the same second. Two functions are made for that:

- `objects.parcel.increment(id, "weight", 2)` adds to a number under a lock. Two runs adding at once both count.
  Reading the number, adding, and writing it back with `update` loses one of them.
- `objects.parcel.upsert("number", { number: "BG1", state: "delivered" })` updates the record whose indexed field
  has that value, or creates it. Two runs at once make one record, not two. This is how you keep one record per thing
  you learned from outside.

## Test with records

A test starts with **no records at all**, whatever your extension keeps in the shop. It creates what it needs in the
real database, and all of it is **undone when the test ends**:

```
fn book(number, weight) {
  return objects.parcel.create({ number: number, weight: weight, cost: price_for(weight, money("0"), null), sent_on: time.today() })
}

fn waiting() {
  return objects.parcel.query({ where: { state: "booked" }, order_by: "sent_on", limit: 50 })
}

fn delivered(id) {
  return objects.parcel.update(id, { state: "delivered" })
}

test "a parcel is booked and delivered" {
  now: "2026-12-01 10:00:00"
} fn() {
  let parcel = book("BG123", 3)
  assert parcel.id > 0
  assert parcel.state == "booked"
  assert parcel.cost == money("8.90")
  assert parcel.sent_on == "2026-12-01"
  assert len(waiting()) == 1

  delivered(parcel.id)
  assert waiting() == []
  assert objects.parcel.find(parcel.id).state == "delivered"
}

test "a parcel needs a number" fn() {
  try {
    objects.parcel.create({ weight: 1 })
    assert false, "a parcel without a number was kept"
  } catch e {
    assert e.message == "The field \"number\" is required."
  }
}
```

`now: "2026-12-01 10:00:00"` is new. It sets the clock for the test, so `time.today()` answers the same date
every day the test runs. Without it, a test about dates passes today and fails tomorrow.

Note `assert len(waiting()) == 1`. It holds although the Console's parcel `BG1` may still be in the shop: did you
run `forget`? The test does not see it. So a test passes or fails the same in every shop.

## A field on the shop's own records

Sometimes you do not need a kind of your own, only one more fact about a product, an order or a customer:

```
fields on product {
  lead_time: number { label: "Days to prepare", help: "Working days before the parcel can leave" }
}

fn lead_time(product_id) {
  return fields.get("product", product_id, "lead_time") ?? 0
}

test "a product's lead time" fn() {
  let mug = shop.products.create({ name: "Mug", price: "10.00" })
  assert lead_time(mug.id) == 0
  fields.set("product", mug.id, "lead_time", 4)
  assert lead_time(mug.id) == 4
}
```

`fields on product`, `fields on order` and `fields on customer` declare them, with the same kinds as a record's.
`fields.get(kind, id, field)` reads one, `fields.set(kind, id, field, value)` writes one (`null` clears it), and
`fields.of(kind, id)` gives them all as a map.

The declaration alone, without a line of script, already does this:

- **The product's screen** gets a section **Extensions** with a field *Days to prepare* and its help text. The
  staff fill it like any other field. `readonly: true` makes it one only your scripts write.
- **The export** of products gets a column for it, and the import reads it back.
- **Templates** can print it: on the product page as `ext.post.product.lead_time`.
- With `filter: true` it becomes **a filter of the catalogue**, beside size and colour.
- With `shared: true` **other add-ons may read it**: a marketing plugin can group customers by their skin type.

Declaring what you keep, instead of hiding it in a table of your own, is what lets the shop do all that for you.

## A person's data

A shop must be able to give a person everything it holds about them, and to erase it when they ask. Your
records are part of that, and the shop does it for you **if the record says whose it is**:

- A record with a `customer` reference, or an `order` reference, belongs to that person. When the customer is
  erased, or the order deleted for good, the record goes too. On our test shop, deleting an order removed the
  parcel that named it.
- The fields on a customer and on their orders go the same way.
- Everything else, an email, a phone number or a name in a text, is **yours to erase**. The shop does not look for it.

So the rule is simple: **when a record is about a person, give it a `customer` or an `order` field.** Then all your
extension has to say is the line you know from Lesson 1:

```
on person_erased nothing
```

It means *nothing beyond what names the customer or an order*. When you do keep more, such as the callers of a shop that
sells by phone, write a handler that forgets them. `event.person` is the person's email. A person may also ask what you keep, so
`personal_data` goes with it, and both need `needs: { customers: read }`:

```
extension "callers" {
  name: "Callers"
  needs: { customers: read }
}

object "caller" { fields: { email: text, phone: text }, index: [email] }

on person_erased fn(event) {
  for one in objects.caller.query({ where: { email: event.person } }) { objects.caller.delete(one.id) }
  return true
}

personal_data fn(person) {
  return objects.caller.query({ where: { email: person.email } })|map(fn(one) { return { phone: one.phone } })
}
```

The handler returns `true` when nothing of the person is left with it, also when there was nothing. `false`, or no answer at
all, means that it is not done. The shop asks
every extension before it erases anything of its own, and while one is not done the person stays: the shop tries again later.
So the handler may run twice for one person, and passes over what is gone. The shop refuses to enable an extension with no `on person_erased` at all. And while an extension that takes the
event is disabled, the shop erases nobody, because only that extension could forget its part.

Do not keep personal data in a setting, and do not pass emails around where an id would do.

## What you have learned

- `object "kind" { fields: { … }, index: [ … ] }` declares records; the shop stores and checks them.
- `objects.<kind>.create`, `find`, `update`, `delete`, `count`, `query` and `page`.
- `where` takes fields and comparisons (`"sent_on <"`, `"state in"`), but only on indexed fields.
- Choose `index` by what you will search and sort by.
- `increment` and `upsert` are safe when two runs act at once.
- A Console run is real; a test's records are undone. `now:` fixes the clock.
- `fields on product|order|customer` adds a field that the screens, exports and templates show by themselves.
- Tie a person's data to a `customer` or `order` reference, so that it is erased with them; what you keep in another way,
  forget in `on person_erased`.

## Exercises

1. Add a `recipient` text field and a function `for_recipient(name)` that finds a person's parcels. Run it. What
   does the shop say, and what must you change in the declaration?
2. Write `fn heaviest(n)` that gives the `n` heaviest booked parcels. Which field needs an index now?
3. Book three parcels in the first test and mark one delivered. How many does `waiting()` give now?
4. Write `fn weigh_again(id, extra)` with `increment`, and a test that calls it twice.
5. Add `fields on order { parcel_note: text { label: "Note for the Post" } }`, enable, and find the field on an
   order's screen. Then read it in the Console with `fields.get("order", <an order's number>, "parcel_note")`.
6. A colleague wants to keep customers' phone numbers in a `list` setting "for convenience". Explain, with this
   lesson's last section, what goes wrong when one of those customers asks to be erased.

Next: Lesson 12, *Events and background work*.
