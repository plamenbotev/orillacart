# Lesson 4. Lists, maps and filters

**You will:** hold many values in lists and maps, and reshape them with filters, which do in one line what a loop
does in five. Almost everything the shop hands a script (an order, its lines, a customer) is made of these two.

## Lists

A list holds values in order. Places are counted from 0, and `-1` is the last:

```
fn list_basics() {
  let colours = ["red", "green", "blue"]
  colours[len(colours)] = "black"
  return [colours[0], colours[-1], len(colours), "green" in colours, colours[9]]
}
```

→ `["red", "black", 4, true, null]`

Reading a place that is not there gives `null`, as every missing thing does.

## Maps

A map holds values under names. Read one with a dot, or with square brackets when the name is in a variable:

```
fn map_basics() {
  let mug = { name: "Mug", price: money("8") }
  mug.colour = "blue"
  mug["stock"] = 12
  return [mug.name, mug.weight, mug is has("colour"), mug|keys, len(mug)]
}
```

→ `["Mug", null, true, ["name", "price", "colour", "stock"], 4]`

`mug.weight` was never set, so it is `null`. To tell "not there" from "there, and empty", ask `mug is has("weight")`.

Maps and lists nest. An order is a map; its `lines` are a list of maps; each line has a `price`. You read down
through them with dots: `order.lines[0].price`.

### Values are copied

```
fn copies() {
  let a = [1, 2]
  let b = a
  b[0] = 99
  return [a, b]
}
```

→ `[[1, 2], [99, 2]]`

`b` is a copy. Changing it leaves `a` alone, and a function that changes what it was given changes nothing
outside itself. You never have to wonder who else holds "the same" list.

## Filters

The rest of this lesson uses one basket:

<!-- the examples below use this -->
```
fn basket() {
  return [
    { name: "Mug", price: money("8"), quantity: 2, kind: "kitchen" },
    { name: "Lamp", price: money("35"), quantity: 1, kind: "light" },
    { name: "Candle", price: money("4.50"), quantity: 4, kind: "light" },
  ]
}
```

A filter stands after a `|` and gives back a new value. Several in a row read left to right, like a sentence.

**One value from each item: `map`.** It takes a small function without a name, `fn(line) { … }`, and calls it for
every item:

```
fn names() {
  return basket()|map(fn(line) { return line.name })|join(", ")
}
```

→ `"Mug, Lamp, Candle"`

When all you want is one field, `column` is shorter: `basket()|column("name")`.

**Adding up: `sum`.**

```
fn total() {
  return basket()|map(fn(line) { return line.price * line.quantity })|sum
}

fn pieces() {
  return basket()|sum("quantity")
}
```

→ `"69.0000"` and `7`

Money stays money through `sum`.

**Keeping some: `filter`, and the first that fits: `find`.**

```
fn cheap() {
  return basket()|filter(fn(line) { return line.price < 10 })|column("name")
}

fn lamp() {
  return basket()|find(fn(line) { return line.name == "Lamp" })
}
```

→ `["Mug", "Candle"]`, and the Lamp's whole line. `find` gives `null` when nothing fits.

**Ordering: `sort_by`.**

```
fn dearest() {
  return basket()|sort_by("price", "desc")|first
}
```

→ the Lamp's line. Leave out `"desc"` for cheapest first.

**Grouping: `group_by`.**

```
fn by_kind() {
  return basket()|group_by("kind")|map(fn(lines) { return lines|column("name") })
}
```

→ `{ "kitchen": ["Mug"], "light": ["Lamp", "Candle"] }`

`group_by` makes a map of lists, and `map` then works on each list in it.

### The ones you will use most

| Filter | Gives |
| --- | --- |
| `map(fn)` | each item changed |
| `filter(fn)` | the items for which the function says true |
| `find(fn)` | the first such item, or `null` |
| `column("field")` | that field of each item |
| `sum`, `sum("field")` | everything added up |
| `sort`, `sort_by("field")` | in order |
| `group_by("field")` | a map of lists |
| `first`, `last`, `length` | what they say |
| `join(", ")` | a list as one text |
| `unique`, `reverse`, `slice(start, length)` | what they say |
| `keys`, `values` | a map's names, or its values, as a list |

The full list is in the [reference](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md), section 5.

## Loop or filter?

Both work. Reach for a filter when you are *turning one collection into another* or into one value: it says what
you want, and there is no counter to get wrong. Reach for a loop when each step depends on the one before, or
when you need to stop early for a reason a filter cannot express.

## What you have learned

- A list is values in order, from place 0; a map is values under names. Missing gives `null`.
- Values are copied when assigned or passed: nothing changes behind your back.
- `fn(x) { … }` without a name is a function you hand to a filter.
- `map`, `filter`, `find`, `column`, `sum`, `sort_by`, `group_by` and `join` cover most of what a script does
  with an order's lines.

## Exercises

Use `basket()` for all of them.

1. Give the list of names in capitals, in alphabetical order.
2. Give the total of the lines of kind `"light"` only.
3. Give a map from each name to its line total, such as `{ "Mug": "16.0000", … }`. (Start with `let out = {}` and
   a `for` loop; a map takes a name in brackets, `out[line.name] = …`.)
4. Give the name of the line with the most pieces.
5. Write `fn has_kind(kind)` that answers true or false: is there any line of that kind? Write it once with
   `find` and once with a loop and `break`. Which reads better?

Next: Lesson 5, *Settings and secrets*.
