# Writing extension scripts

A guide to the shop's script language, for a person or an agent writing an extension. The companion
`docs/extension-scripts.md` is the catalogue, generated from the code: every declaration, host function, filter
and test in one line each. This guide explains how the pieces fit, what each handler receives and must answer,
and how a script fails. Where the two disagree, the catalogue is right, since a test keeps it current; tell us.

Every example here compiles: `tests/Unit/Platform/ScriptGuideTest.php` extracts and checks them.

## 1. What an extension is

An extension is a package of one or more `.ocs` files, plus templates, kept in the site's database and edited on
Settings › Extensions or through the assistant's `extensions_*` tools. Enabling it compiles the files together,
runs the static check and registers what the files declare on the same registry the shop's PHP add-ons use. From
then on the shop calls the extension's functions as it would call a PHP provider: at checkout for a quote, from an
order's screen for a label, on a REST request for a route.

An extension cannot reach PHP, files, the database or WordPress. Everything it does goes through host functions,
each of which names the permission it needs and counts against a budget. A manager grants the permissions when
enabling; the static check refuses a script that calls what its `needs` does not declare.

**The language is frozen.** This guide describes version 1 of it. A script written for a version reads the
same, means the same and is given the same by every later OrillaCart: the language changes only by adding (a
function of the shop, an optional argument or a key of a map it takes, a filter, a declaration or an option of
one, an event, a slot, a permission, a higher limit), and each addition raises the version. Nothing a script can
use goes or changes its meaning. An extension may say the version it was written for, `language: 1` in its
`extension` block: a shop that reads an older one refuses it and says to update, instead of failing on the first
function it does not know. The version a shop reads is `version` in the reference (`GET /addons/extensions/script-guide`, the
`extensions_guide` resource).

## 2. The shape of a file

```
# A comment runs to the end of the line.

extension "greeter" {
  name: "Greeter"
  version: "1.0.0"
  language: 1
  needs: { orders: read }
}

on person_erased nothing

settings {
  greeting: text { label: "Greeting", required: true, help: "Shown before the name" }
}

fn greet(name) {
  return settings.get("greeting") ~ ", " ~ name
}
```

Five kinds of thing stand at the top level:

- **The `extension` block**, once per package: its id, name, version and `needs`.
- **`on person_erased`**, once per package too: what the extension keeps of people, or that it keeps nothing. Without it the
  extension is not enabled (§11).
- **Declarations** such as `settings`, `payment_gateway "id" { … }`, `route GET "/x" { … } fn(request) { … }`,
  `object "ticket" { … }`, `on order_placed fn(event) { … }`. Each says what the extension adds. The catalogue
  lists them all with their functions.
- **Top-level functions** `fn name(args) { … }`: the extension's own helpers, callable from every handler and from
  the console on the Extensions screen.
- **Constants** `let NAME = value`: a value written out once and read by its name in every function
  (`let FREE_FROM = money("50")`, `let ZONES = { eu: ["BG", "DE"], rate: 0.2 }`). The value is a number, a string,
  `true`, `false`, `null`, `money("…")`, a list or a map of those, or an earlier constant; nothing is worked out
  and nothing changes it (assigning to one is a finding). What the owner should choose is a setting (§6), not a
  constant.

Inside a declaration's braces, values are **declarative**: a bare word is a kind or a choice, not a variable.
`kind: text`, `needs: { orders: read }`, `state: choice { of: ["open", "closed"] }`, `who: public`. A
declaration's own properties stand one per line without commas. In a map or list written as a value (`fields: { … }`,
`needs: { … }`, `of: [ … ]`) the end of a line separates entries as a comma does, so entries on their own lines
need no commas and entries on one line do. A `fn` inside a declaration is a handler the shop calls; its body is
ordinary code.

Identifiers are letters, digits and underscores, starting with a letter or underscore. The keywords `let fn if
elif else for in while return break continue try catch fail true false null and or not is` cannot name a
variable or parameter.

## 3. Statements

A statement ends at the end of its line. Blocks are braces. There are no semicolons.

```
fn statements(items, limit) {
  let total = money("0")               # declare; a name must be declared before it is assigned
  let count = 0
  for item in items {                  # over a list: the values
    if item.skip { continue }
    total = total + item.price
    count = count + 1
    if count >= limit { break }
  }
  for key, value in { a: 1, b: 2 } {   # over a map: key and value
    count = count + value
  }
  while count > 100 { count = count - 1 }
  if total > money("50") {
    return "big"
  } elif total > money("10") {
    return "medium"
  } else {
    return "small"
  }
}
```

- `let x = …` declares. A variable lives in the block that declares it: a branch of `if`, a loop's body, `try`
  or `catch`; after the block it is unknown, so declare it before the block (`let label = null`) when a branch
  sets it. Declaring a name that is already declared is a finding, and so is assigning an undeclared one. A loop
  variable is declared by its loop, a caught error by its `catch`.
- `x.y = …`, `x["k"] = …` and `x[0] = …` assign into a map or list a variable holds. Values are copied on
  assignment; a function that changes its parameter changes nothing outside. A list stays a list: `list[-1] = x`
  changes its last item, as `list[-1]` reads it, and `list[len(list)] = x` adds one at the end; a place further
  out is an error, since it would leave holes. For values under numbers of your own (ids, hours, days), start from
  a map, `{}`: a map takes any key, `counts[0] = 1` then `counts[3] = 1`, and stays a map whatever its keys are.
  A member that is not there yet is made: `m.rows[0] = x` starts a list, any other key (`m.byId[7] = x`,
  `m.totals.net = x`) a map.
  Adding in a loop with `list[len(list)] = x` costs the item; `list = list|merge([x])` works as well, and copies
  the list each time, which tells past some thousands of items.
- A line that only works a value out is a finding, since nothing keeps the value: `a == 2` where `a = 2` was meant,
  a name on its own, or a sum carried on with `+ b` at the start of the next line (end the line above with the
  operator instead). A call, a `fail` and a filter given a function (`items|map(fn(i) { … })`) do something and
  may stand alone.
- What other languages write and this one does not is refused by name, with what to write: `and`, `or`, `not`
  for `&&`, `||`, `!`; `==` for `===`; `x = x + 1` for `x += 1` and `x++`; `elif` for `else if`; `#` for `//`
  and `/* */`; `let` for `var` and `const`; `true`, `false`, `null` for `True`, `False`, `None`, `nil`.
- `return` with no value returns null. A function that runs off its end returns null.
- `break` and `continue` belong in a loop. `fail` is a statement and also a value: `x ?? fail refused("none")`
  (see §7).
- `assert test` and `assert test, "message"` fail with kind `assertion` when the test is false, naming the line.
  They are for an extension's own tests (§16) and for guarding what must hold.
- `fn(x) { … }` as an expression is a closure. It sees the variables around it as they are when it runs, and
  changes them, so a closure can add up; `let f = fn(…) { … }` may call `f` itself. Each pass of a loop has its
  own variables: closures made in a loop each keep the item and the `let`s of their own pass
  (`for i in [0, 1] { fs = fs|merge([fn() { return i }]) }` gives closures answering 0 and 1).
- Code nests at most 200 deep (blocks in blocks, brackets in brackets); deeper is a finding as the file is read:
  split it into functions. An expression puts at most 1000 operations on one another (`a.b.c…`, `a + b + c…`,
  `x|f|g…`), and a `#{…}` stands inside at most 8 others: give the parts names with `let`.
- Two top-level functions differ by more than capital letters (`total` and `Total` are one name to the shop).
- A file compiles to a bounded amount of code: a large constant used in very many places, or thousands of
  functions made as values among thousands of variables, is a finding. Keep large data in a function that returns it.
- The marks that make text show in another order than it is written (U+202A–202E, U+2066–2069) are refused in a
  file; where one is meant, write its escape (`"\u202e"`). So is a line break other than a line feed (a lone
  carriage return, U+2028, U+2029, U+0085): an editor starts a new line there and the script does not, so what
  follows a comment would look like code that runs. Windows line ends (`\r\n`) are line feeds.
- A function is called with as many arguments as it takes: a top-level function's calls are checked as the
  package compiles, a closure's when it is called. The shop gives a handler what it has; one may take fewer
  (`fn quote(shipment)` without the settings).
- A parameter may have a default, taken when the caller leaves it out: `fn label(order, short = false, sep = ", ")`.
  Those with a default come last, and the default is a value written out (a number not below zero, a string,
  `true`, `false` or `null`); for anything else take `null` and work it out (`rate = rate ?? money("5")`).

```
fn closures(base) {
  let add = fn(x) { return x + base }
  let twice = fn(f, x) { return f(f(x)) }
  let total = 0
  [1, 2, 3]|map(fn(n) { total = total + n })
  let countdown = fn(n) { return n <= 0 ? [] : [n]|merge(countdown(n - 1)) }
  return [add(1), twice(add, 1), [1, 2]|map(add), total, countdown(3)]
}
```

## 4. Expressions

The expression grammar follows Twig's, so it reads as the shop's own templates do.

| Form                                                        | Meaning                                                                         |
| ----------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `a.b`, `a["b"]`, `a[0]`, `a[-1]`                            | a member of a map, an item of a list (`-1` the last), a character of a string; null when absent |
| `a ~ b`                                                     | text concatenation; numbers and money become text first                         |
| `a + b`, `a - b`, `a * b`, `a / b`, `a // b`, `a % b`, `-a` | arithmetic; `//` is whole division, rounded down, and `%` what it leaves over, with the sign of `b` (`-7 // 2` is -4, `-7 % 2` is 1) |
| `a ** b`                                                    | `a` to the power of `b`; `-2 ** 2` is -4                                        |
| `a == b`, `a != b`, `a < b`, `<=`, `>`, `>=`                | comparison                                                                      |
| `a and b`, `a or b`, `not a`                                | logic, short-circuit                                                            |
| `a in b`, `a not in b`                                      | membership in a list or map (by value; a map's keys are asked with `is has`), or a substring of a string; null is in no string |
| `a starts with b`, `a ends with b`                          | text prefix and suffix                                                          |
| `a matches "/pattern/flags"`                                | whether the text matches the regular expression (see Matching below)            |
| `a ?? b`                                                    | `a` unless it is null                                                           |
| `a ? b : c`, `a ?: c`                                       | choice; the short form gives `a` when it is truthy                              |
| `a..b`                                                      | a list of whole numbers from `a` to `b`, at most 10 000                         |
| `a\|filter(args)`                                           | a filter (§5)                                                                   |
| `a is test`, `a is not test`                                | a test (§5)                                                                     |
| `f(args)`, `ns.function(args)`                              | a call: a closure or top-level function, or a host function                     |

Precedence, lowest first: `or`, `and`, comparisons and `in`/`starts with`/`ends with`/`matches`, `..`, `~`, `+ -`, `* / // %`,
`**`, then `??` (which binds tighter than anything, a sign in front too: `-a ?? b` is `-(a ?? b)`). A filter
or a test (`x|abs`, `x is odd`) takes what stands right before it, before any operator or sign: `-3|abs` is
`-(3|abs)`, and `2 ** 3 is odd` is `2 ** (3 is odd)`; put brackets round what is meant. So `"n=" ~ 1 + 2` is `"n=3"`, as in Twig 4. `not` binds
tighter than a comparison, as in Twig, so `not a == b` would be `(not a) == b`, which nobody means: it is refused
as the file is read. Write `a != b`, `a not in b`, or `not (a == b)`.

**What counts as true.** Everything but `null`, `false`, `0`, money of nothing, the empty text `""` and an empty
list or map. A text with anything in it is true, `"0"` too: it is a code or an answer, not a number.

### Values

| Kind    | Written                      | Notes                                                                     |
| ------- | ---------------------------- | ------------------------------------------------------------------------- |
| null    | `null`                       | also what a missing key or a function without `return` gives              |
| boolean | `true`, `false`              |                                                                           |
| number  | `3`, `2.5`, `1_000_000`, `1e3` | a text is no number, whatever it says: `"3" + 4` is an error, and `num("3") + 4` is 7 (`"100" > "20"` compares texts, so arithmetic does not count them either); neither is `true` or `false` (`true + 1` is an error); `_` separates digits; a number with an exponent is a decimal one; a whole number past 9 223 372 036 854 775 807 is a finding, and arithmetic that would pass it (`+`, `-`, `*`, `**`, `abs`) an error the script may catch, never a silent decimal; so is a string of a number too large to be one (`"99999999999999999999" + 0`, `num("1e999")`), and JSON holding one |
| money   | `money("19.90")`, `money(5, "USD")` | exact to four decimals; `.currency` is the one given, or the one the host gave it in (a session's, an order's) |
| string  | `"text"`, `'raw'`, `"""…"""` | double quotes know `\n \t \r \" \\ \# \uXXXX` and `#{expression}`; single quotes know no escapes and no `#{}`; triple quotes span lines (below) |
| list    | `[1, 2, 3]`                  | a trailing comma is allowed; over several lines, line ends separate items |
| map     | `{ a: 1, "b c": 2 }`         | keys are bare words, strings or whole numbers, `(expression)` one worked out; order is kept; `{}` is an empty map, `{}` in JSON |
| closure | `fn(x) { return x }`         |                                                                           |

**Text with values in it.** `"#{n} items to #{order.billing.city}"` writes each expression's value into the
text, as `~` would; `\#` writes a `#` itself. A string between `"""` and `"""` may span lines, for a message or a
piece of HTML: the line break after the opening quotes and the one before the closing quotes are dropped, and each
line loses the indentation of the closing quotes, so it can be indented with the code. It knows the escapes and
`#{}` of double quotes.

```
fn message(order) {
  return """
    Order #{order.number} is on its way.
    It goes to #{order.shipping_address.city ?? order.billing.city}.
    """
}
```

**Matching.** `text matches "/^[A-Z]{2}-\\d+$/"` tests a regular expression, written between slashes with any of
the flags `i` (any case), `m` (`^` and `$` at each line), `s` (`.` takes a line break) and `x` (spaces ignored);
it always reads text as UTF-8. `regex.find(text, pattern)` gives the first match as `{ text, at, groups, named }`
(`at` the character it starts at, `groups` the numbered groups, `named` a map of those written `(?<name>…)`, `{}` when there are none) or null;
`regex.find_all` every match (at most 1000); `regex.replace(text, pattern, with)` replaces every match with a text
(`$1` a group) or what `fn(match)` gives; `regex.split(text, pattern)` gives the pieces between matches. A pattern
is at most 1000 characters, and one that would take too long (`/^(a+)+$/` on a long text) is an error the script
may catch rather than the request's time. A pattern that is slow without backtracking, looking ahead over a long
run of letters from every place in the text (`/(?=(a*)[bc])/`), takes the square of the text's length, or its
cube: on a text over 512 bytes a pattern is first tried on the text's start, then on twice as much, and when the
next try would take longer than the run has left, the run stops there, as any budget used up does.

Money arithmetic is exact to four decimals: money plus or minus money or a number (`price + 1` adds one of the
currency), money times or divided by a number, each rounded half away from zero; money divided by money is a
number (`part / whole`), money times money an error, and an amount past 99 999 999 999.9999 an error the script
may catch. Money compares with money and with numbers: `total == 0`, `total > 100`. Amounts in two currencies are never
added, subtracted, compared or divided (an error), and `==` between them is false; an amount of no known currency
goes with any. `%`, `//` and `**` are of numbers: money in them is an error (it would come out a plain number);
`num(price.amount)` is an amount as a number. `payment.completed` and `payment.refunded` take an amount's currency when none is written. `str(amount)` writes it with
four decimals, `amount|round(2)` rounds, `amount|number(2)` formats it for a person. A string from a settings form
or an API becomes money with `money(text)`; a number with more than four decimals (`0.1 + 0.2`) is rounded.

A map is a map whatever its keys: one made as a map (`{}` filled key by key, `{ 0: "a" }`, what `group_by`
gives, a JSON object) stays one when its keys are 0, 1, 2…, so `is map` is true of it, JSON writes it
`{"0": …}`, `merge` replaces by key, `m[-1]` reads the key -1 and a filter leaves a map of it. It equals the list
of the same items (`{ 0: "a" } == ["a"]`, as `{} == []`), and a value kept with `cache.set`, a job's payload or an
object's field is read back the map or the list it was. A key written as a whole number (`"7"`) is the number 7.

**A decimal as text** is written by the fewest digits that read back as the same number, on every server:
`str(0.1)` is `"0.1"`, `str(5.0)` is `"5"`, and `str(0.1 + 0.2)` is `"0.30000000000000004"`, which is what the
sum is, and what `|json` writes. For a person, round it or format it: `|round(2)`, `|number(2)`; for amounts, use money.

**Truthiness.** null, false, zero, an empty string, an empty list or map and zero money are false; everything
else is true. `if x` and `x ?: y` use it. `x|default(y)` and `x is empty`, as in Twig, take only null, an empty
string, false and an empty list or map: `0|default(1)` is 0. `x ?? y` tests only for null.

**Equality.** `==` compares numbers by value, money by amount (with money or a number), lists and maps by what
they hold, and everything else exactly. `"1" == 1` is false.

**Member access.** `a.b` on a map is `a["b"]`; on a list, `a[0]`, and `a[-1]` counts from the end; on a string,
a character. A missing key gives
null, never an error, so `order.shipping_address.city` is null when there is no shipping address and
`order.shipping_address.city ?? order.billing.city` reads as intended.

## 5. Filters and tests

Filters take a value with `|` and sometimes arguments. The catalogue lists their names; this is what they do.

| Filter                                  | On              | Gives                                                           |
| --------------------------------------- | --------------- | --------------------------------------------------------------- |
| `abs`                                   | number, money   | without its sign                                                |
| `capitalize`, `lower`, `upper`, `title` | text            | the usual cases                                                 |
| `default(v)`                            | anything        | the value unless empty (null, "", false, [], {}), else `v`      |
| `column(key)`                           | list of maps    | each item's value under the key                                 |
| `filter(fn)`                            | list, map       | the items for which `fn(value)` or `fn(value, key)` is truthy; a list stays a list |
| `find(fn)`                              | list, map       | the first item for which the closure is truthy, or null         |
| `first`, `last`                         | list, text      | the first or last item or character; null for an empty list     |
| `group_by(key)`, `group_by(fn)`         | list            | a map of lists, by the items' value under the key or what the closure gives |
| `intersect(other)`                      | list, map       | the items that are also among `other`'s, in their order; equal as `unique` tells them, in one pass over each |
| `join(sep)`                             | list            | the items as text with the separator                            |
| `json`                                  | anything        | as JSON text                                                    |
| `keys`, `values`                        | map             | its keys or values as a list                                    |
| `length`                                | list, map, text | how many; same as `len(x)`                                      |
| `map(fn)`                               | list, map       | each item through the closure, `fn(value)` or `fn(value, key)`  |
| `merge(other)`                          | list, map       | the two together; two lists append, and where either is a map the other's keys replace its own (number keys kept) |
| `number(decimals, point, thousands)`    | number, money   | formatted, `1234.5\|number(2, ",", ".")` → `1.234,50`; 0 to 20 decimals |
| `replace({ from: to })`                 | text            | each `from` replaced by its `to`                                |
| `reduce(fn, initial)`                   | list, map       | `fn(carry, value)` or `fn(carry, value, key)` over the items, from `initial`; without one, from the first item (`[1, 2, 3]\|reduce(fn(a, b) { return a + b })` is 6; null for an empty list) |
| `reverse`                               | list, text      | backwards                                                       |
| `round(decimals, method)`               | number, money   | rounded `"common"` (half away from zero), `"ceil"` or `"floor"`; -20 to 20 decimals, money 0 to 4. `"ceil"` and `"floor"` leave what is already at the place as it is (`0.07\|round(2, "ceil")` is 0.07). A whole number stays whole (`10\|round(2)` is 10), and rounding to no decimals gives one (`2.5\|round` is 3) |
| `slice(start, length)`                  | list, text      | a part; `length` may be left out                                |
| `sort`, `sort(fn)`                      | list, map       | ascending, or by a closure returning a number or money: negative, zero or positive, however small (`a.price - b.price`); a boolean (`a < b`) is an error, and so is anything but a function (`sort("price")`: that is `sort_by`) |
| `sort_by(key)`, `sort_by(fn, "desc")`   | list            | by the items' value under the key or what the closure gives, `"asc"` or `"desc"`; equal ones keep their order, nulls go last either way |
| `split(sep)`                            | text            | a list; an empty separator splits into characters               |
| `sum`, `sum(key)`                       | list            | the numbers or money added, or the items' values under the key; money stays money |
| `trim`, `trim(chars)`                   | text            | without surrounding whitespace or the given characters          |
| `unique`                                | list            | each value once, the first kept (`1` and `1.0` are one; money by amount and currency) |
| `without(other)`                        | list, map       | the items that are not among `other`'s; `a\|merge(b)\|unique` is the two together |

`unique`, `intersect` and `without` tell items apart by kind as well as value, which is what lets them walk each
list once: money matches money of the same amount and currency, never a bare number. `money("5") in [5]` and
`money("5") == 5` are true, but `[money("5")]|intersect([5])` is empty, and money whose currency nobody said does
not match money in a named one. Numbers (`1` and `1.0`), text, lists and maps match as `==` has them. Bring both
sides to one kind first where they differ: `prices|map(fn(p) { return p|amount })`.

A filter that gives a list for a list gives a map for a map, an empty one too: `{ a: 1 }|filter(fn(v) { return v > 1 })`
is `{}`, and `{}` as JSON. A filter given what it does not take says so by its own name: `"abc"|join(",")` is
`"join" takes a list or a map, not a string`.

Tests: `x is defined` (not null), `empty` (null, "", false, an empty list or map), `null`, `number`, `string`,
`money`, `list`, `map` (`{}` too), `iterable` (list or map), `even`, `odd`, and `has("key")` (a map that has the
key, even with null under it). `is not` negates. A filter or test given more or fewer arguments than it takes is a
finding as the package compiles: `"a"|upper(1)` is `The filter "upper" takes 0 arguments, not 1`.

```
fn filters(order) {
  let names = order.lines|map(fn(l) { return l.name })|sort|join(", ")
  let big = order.lines|sort(fn(a, b) { return b.quantity - a.quantity })|first
  return {
    names: names,
    biggest: big.name ?? "none",
    total: order.total|number(2),
    paid: order.paid_at is defined,
    postcode: order.billing.postcode|trim|upper,
  }
}
```

**Money in text.** `|number(2)` formats money as it does a number (`"1,450.00"`), and `|amount` writes it as an
API or a form wants it (`"1450.00"`, two decimals unless given: `|amount(4)`, exact: `money("1.005")|amount` is
`"1.01"`). Templates format with `|money`, which adds the shop's currency.

**Text for a provider.** `url.query({ email: email, page: 2 })` writes a query (`email=a%2Bb%40example.com&page=2`)
and `http.get(url, { query: { … } })` adds one to the address (nested at most 64 levels, the keys of each level
counted as it is written); `url.encode(text)` makes one part safe.
`base64.encode(id ~ ":" ~ secret)` is HTTP Basic sign-in's `Authorization: Basic …`. `crypto.hash("md5", text)`
is a digest where a provider signs a payment's fields with one; `crypto.uuid()` an idempotency key.

## 6. Settings

```
settings {
  api_key: secret  { label: "API key", required: true, goes_with: ["mode"] }
  mode:    choice  { label: "Mode", of: { live: "Live", test: "Test" }, required: true }
  markup:  number  { label: "Markup %", help: "0 for none" }
  notify:  boolean { label: "Email the shop on every refund" }
  prefix:  text    { label: "Reference prefix" }
}
```

Kinds: `text`, `secret`, `boolean`, `number`, `choice` (with `of`, a list or a map of value → label). Each takes
`label`, `required` and `help`. A secret takes `goes_with`, the settings that say where it goes or whose it is
(an address, a user, live or test): when the manager changes one of them, the saved secret is forgotten unless
typed again. `goes_with: []` keeps it whatever changes, for a secret that goes to the one host the `needs` name;
a secret without `goes_with` goes with every other setting, so any change asks for it again: beside other settings the static check points such a secret out, and the extension is not enabled until it says. A secret has up to 8,000 characters, enough
for a key with its certificate; any other setting up to 2,000. A value saved as a
secret stays one until it is cleared, also where the files call the setting something else since. The manager fills them on the Extensions screen; a secret is sealed in the
database and shown as dots. A script reads them with `settings.get("api_key")`. Provider handlers also receive
the whole map as their last parameter (`fn quote(shipment, settings)`), and a provider's own `settings { … }`
block inside its declaration adds settings that only it sees. `settings.set("token", value)` saves one of the
declared settings as the manager would, checked the same way (a choice one of its values; null clears it), and
only it: another setting left empty or written before the rules changed does not stop it, and the others stay as
they are. It leaves the extension's secrets where they are (a manager's change to what a secret goes with forgets it): for
what the script learns and keeps, a token it renewed or the day it last synchronised. `settings.get` answers the
new value in the same run. A provider whose required settings are empty is
not offered at all, so a script need not check for them.

## 7. Failing, and what the shop does about it

`fail` ends the run with one of three outcomes. Which one you choose tells the shop how to react.

```
fn checked(answer) {
  if answer.status >= 500 { fail unavailable("The provider answered " ~ answer.status) }
  if answer.status == 422 { fail refused(answer.json.message, answer.json) }
  if answer.status != 200 { fail error("Unexpected answer", { status: answer.status }) }
  return answer.json
}
```

| Failure               | Meaning                                  | The shop                                                                   |
| --------------------- | ---------------------------------------- | -------------------------------------------------------------------------- |
| `unavailable(msg)`    | the provider cannot be reached right now | shows the method as unavailable or retries the job later; no failure       |
| `refused(msg, data?)` | a plain answer to whoever asked          | shows the message: a 400 on a route, a refusal in the console; no failure  |
| `error(msg, data?)`   | a problem of the extension's             | logs it under the extension and lists the function among those that failed  |
| `fail "text"`         | same as `error`                          |                                                                            |
| `assert test, msg?`   | an `assertion`: the test did not hold    | a failed test in the editor; an error in a handler                          |

`fail` is also a value, so a missing thing can fail where it is read:

```
fn rate_of(zone) { return settings.get("rates")[zone] ?? fail refused("No rate for " ~ zone) }
```

Anything else that goes wrong is also an error: dividing by zero, adding money to a list, calling an unknown
member of `shop`, a budget used up. The extension stays enabled and its other functions go on. Its page on the
Extensions screen names the functions that failed in the last week, **Recent runs** there says why (to whoever may
change extensions, as a message may quote a customer), Home says that it failed, and the shop writes to the site's
address, at most once a day for each extension, unless the owner switches that off on the Extensions screen.
Enabling it again clears the list.

An enabled extension that cannot start at all, because the shop no longer has a function it calls, is out of the shop
until its files are mended. Where it has a `cart_rule` or a `checkout_field` with a `check`, no order is taken
meanwhile: the shop cannot tell which carts it would have refused. Disable it to sell without it.

`try … catch e { … }` catches a failure or an error. `e` is a map `{ kind, message, data }`, with `kind` one of
`unavailable`, `refused`, `error` or `assertion`. An error's message quotes what the script gave as far as a line
shows it: a long value is its first 60 characters and how long it was, and no message is longer than 1,000
characters. A budget used up cannot be caught, nor a limit of the shop's
across runs (the hourly emails or HTTP calls, a route's limit for its caller): the run stops there, so nothing
after it writes or sends.

```
fn safely(number) {
  try {
    return shop.orders.find(number).total
  } catch e {
    return e.kind == "error" ? money("0") : null
  }
}
```

**Budgets.** One run has 100 000 steps (every loop iteration and call is a step), 2 seconds, 16 MB of values held
at once, 5 000 calls, 5 HTTP calls, 5 emails and 50 queries, five more for
each item when it is asked about a cart or an order (`cart_rule`, `order_fee`, `order_adjuster`), however many it
holds (a query is each `objects.*` query, find, count, create, update or
delete, and each `shop.*.find` or `shop.orders.create`). A call is a function that reaches the shop or past it
(`shop.orders.find()`, `cache.get()`, `http.get()`); what only works a value out of its arguments is a step:
the functions without a namespace (`len()`, `str()`, `money()`, `min()`), `json`, `time`, `regex`, `crypto`,
`url`, `base64`, `html`, `webhook`, the filters and the extension's own functions, so a loop may use them on
every pass. The 16 MB are what the run holds, not what it ever made: a text or a list built up piece by piece in
a loop costs what it is at the end, and a value no variable keeps costs nothing. What a function of the host
gives (a search's results, `json.parse`'s list) is held as what the run built itself, for as long as it keeps it,
and what one gives as an object (`respond.json`'s answer, a booked shipment) holds all the memory its call took;
the memory the shop takes for its own work is not the run's. Whatever the budget, a run stops before the server's
own memory ends (`The server has too little memory left for the script to go on`), and before it begins work on
large values the server has no room for: a script cannot end the request it runs in. The seconds hold inside one
operation too: comparing, copying or telling apart a value asks the clock as it goes, so a list built to hold
itself over and over (`l = [l, l]` in a loop) is stopped like any long loop. A search that could compare more
than about 500 million bytes at worst (the text's length times what it looks for, in `in`, `split` and `replace`,
which tries every length of its keys) stops the run before it starts, and `json.parse` or an HTTP answer with an
object of more than 10 000 members is not JSON a script can read. These are per handler call, not per
request, and they are ample for anything an extension should do inline. Work that needs more belongs in a job
(§12). The time counts what host calls wait for: no call starts once it is spent, and an HTTP call waits at most
what is left. A filter that would make more than the bytes left (`json` of a list holding itself, `split` of a
long text, `join` with a long separator) stops the run before it does; a value nests at most 64 levels for `json`,
for `unique`, `intersect` and `without`, and for the host. A function of the shop given something that is not
the whole number it takes (an id, a limit, a count of days: `"12abc"`, `1.9`, `"soon"`) is an error, never 12, 1 or 0. Across runs an extension sends at most 50 emails, makes 500 HTTP calls, places 500 orders and makes 500 coupons an hour; past that the
run stops as `unavailable`, with `retry_after` in seconds, and no `catch` sees it. It is no failure of the
extension's.

A route that ends as `unavailable` answers a visitor or a customer 503 with a sentence of the shop's, as the words
may name the server that did not answer; they are in *Recent runs*, and in the answer of a route for managers. To say
something of your own, answer it: `respond.error(503, "…")`.

Visitors and customers have shares of these: one of them a fifth of the hour at most, and all of them together four
fifths, so that no one uses it up for the others and jobs, shipments and staff always have some left. A payment
gateway's calls are held to half the hour for one caller instead, as a payment provider tells of every payment from
the same few addresses. A site changes each with the filter `orillacart_rate_limits`: `addon:extension_http` and
`addon:extension_http_visitor`, `_visitors` and `_payer`, and the same for `extension_emails`, `extension_jobs`,
`extension_events`, `extension_orders` and `extension_coupons`.

## 8. Providers

A provider declaration names the contract and holds the handlers the shop calls. Each handler receives maps with
snake_case keys and money as money; it answers with a constructor from the matching namespace, so the shop gets
well-formed values. A handler the contract does not require may be left out.

### Payment gateways

A gateway asks for `needs: { payments: take }`: the manager who enables it reads that it takes customers' payments.

```
payment_gateway "payfast" {
  name: "Pay with PayFast"
  headers: ["payfast-timestamp", "payfast-signature"]
  settings {
    merchant: text { label: "Merchant id", required: true }
    api_key: secret { label: "API key", required: true, goes_with: ["merchant"] }
    webhook_secret: secret { label: "Webhook signing secret", required: true, goes_with: ["merchant"] }
  }

  fn start(session, settings) {
    let answer = http.post("https://api.payfast.example/sessions", {
      json: { amount: str(session.amount), currency: session.currency, reference: session.order_number,
              return_url: session.return_url, cancel_url: session.cancel_url, notify_url: session.notification_url },
      headers: { Authorization: "Bearer " ~ settings.api_key },
    })
    if answer.status != 201 { fail unavailable("PayFast did not open a session") }
    return payment.redirect(answer.json.url, answer.json.id)
  }
  fn reference(back) { return back.query.session_id }
  fn returned(reference, back, settings) {
    if back.cancelled { return payment.cancelled(reference) }
    return payment.pending(reference)
  }
  fn notified(notification, settings) {
    # PayFast signs "timestamp.body" with the webhook secret: check it before reading anything.
    let signed = notification.headers["payfast-timestamp"] ~ "." ~ notification.body
    let expected = crypto.hmac("sha256", signed, settings.webhook_secret)
    if not crypto.equals(expected, notification.headers["payfast-signature"]) { fail refused("not signed by PayFast") }
    let event = notification.json
    if event == null or event.type != "payment.succeeded" { return null }
    return payment.completed(event.session, event.transaction, money(event.amount), event.currency)
  }
  fn check(reference, transaction_id, settings) {
    let answer = http.get("https://api.payfast.example/sessions/" ~ reference, { headers: { Authorization: "Bearer " ~ settings.api_key } })
    if answer.json.status == "paid" { return payment.completed(reference, answer.json.transaction, money(answer.json.amount), answer.json.currency) }
    if answer.json.status == "failed" { return payment.failed(reference) }
    return payment.pending(reference)
  }
  fn refund(request, settings) {
    # request.id is the same each time the shop tries this refund: with it the provider never pays it twice.
    let answer = http.post("https://api.payfast.example/refunds", {
      json: { transaction: request.transaction_id, amount: str(request.amount), currency: request.currency },
      headers: { Authorization: "Bearer " ~ settings.api_key, "Idempotency-Key": request.id },
    })
    if answer.status in [200, 201] { return payment.refund_done(answer.json.id) }
    # Refused only when the provider says so. After any other answer the money may have moved: the refund waits.
    if answer.status in [400, 404, 422] { fail refused("PayFast refused the refund: " ~ (answer.json.message ?? "no reason given")) }
    fail unavailable("PayFast did not say whether it made the refund")
  }
}
```

| Handler                                      | Receives                                                                                                                                                                                                                                                           | Answers                                                                        |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------ |
| `start(session, settings)`                   | `session`: payment_id, order_number, amount, currency, return_url, cancel_url, notification_url, items[{name, sku, quantity, unit_amount}], breakdown{item_total, tax, shipping, discount, handling}, included_tax (the tax inside the amount in the customer's words, to show and never to add; null for none), ship_to{name, street, city, postcode, country, state}, email | `payment.redirect(url, reference)`, `payment.post(url, fields, reference)` or `payment.offline()`                      |
| `not_ready(settings, currency, decimals)`    | the settings, the shop's currency and its decimals                                                                                                                                                                                                                 | a message when the gateway cannot be offered, else null                        |
| `reference(back)`                            | `back`: query (the return URL's parameters), cancelled                                                                                                                                                                                                             | the payment's reference, or null when the return is not this gateway's         |
| `returned(reference, back, settings)`        | as above                                                                                                                                                                                                                                                           | a `payment.*` outcome                                                          |
| `notified(notification, settings)`           | `notification`: headers (lower-case names; the usual ones a route gets, and those `headers` names), body, raw (the body as sent), json (when the body is JSON), form (when it is a form: its fields as sent, in their order; null when a field comes twice), query                                                                                                                                                                              | a `payment.*` outcome, or null to ignore it                                    |
| `check(reference, transaction_id, settings)` | what the shop knows                                                                                                                                                                                                                                                | a `payment.*` outcome                                                          |
| `refund(request, settings)`                  | `request`: id, order_number, reference, transaction_id, amount, currency, reason                                                                                                                                                                                   | `payment.refund_done(refund_id)`, or `payment.refund_pending(refund_id)` when the provider makes it later. `fail refused(…)` only when the provider says no; anything else is `fail unavailable(…)`, and the shop tries again with the same `id` |

A scripted gateway's notifications are not taken at their word. The `notification_url` the shop hands `start`
carries a key of the shop's for the gateway (`?key=…`); give the provider that address exactly, as the payment
method's screen shows it: a call without the key is refused before `notified` runs. `notified` then checks the
provider's signature itself, with `crypto.hmac` and `crypto.equals` (never `==`, whose time tells where two strings
differ). And when it answers `payment.completed`, the shop asks `check` about the payment, under its own reference,
before anything settles: only what `check` answers pays the order, so a gateway that takes notifications writes
`check`, asking the provider's API.

Outcomes: `payment.completed(reference, transaction_id, amount?, currency?)` (without the amount and the currency
the provider reported, the payment waits for the shop to look, as one of the wrong amount does), `pending`, `failed`, `cancelled`,
`held`, `disputed`. A gateway with a `refund` handler is a refunding gateway; without it, the order screen offers
no refund button. `fail unavailable` from `start` tells the shopper to try another method. `payment.redirect(url,
reference)` sends the shopper over https to a host the extension declares under `needs.http` (the provider's
payment page as well as its API: `http: ["api.payfast.example", "pay.payfast.example"]`); any other URL is an
error.

**A provider that wants a form.** Many banks take a customer only by a form posted from the customer's browser, signed
with a key: `payment.post(url, { field: value, … }, reference)`. The shop sends the customer to a page of its own that
posts the fields, in the order written, to a host under `needs.http`; the page works for an hour. A form has at most 300
fields and 64 KB. Leave line breaks out of the values: a browser sends them as another text than was signed. A customer
whom the provider sends back with a form comes to `returned` as any other, but the form's fields are not in
`back.query`: a customer can write them, and the shop's own address names the payment.

```
payment_gateway "oldbank" {
  name: "Old Bank"
  answers: "OK"
  settings {
    store: text { label: "Store number", required: true }
    private_key: secret { label: "Private key", required: true, goes_with: ["store"] }
    bank_key: text { label: "The bank's certificate", required: true }
  }

  fn start(session, settings) {
    let reference = session.order_number ~ "-" ~ session.payment_id
    let fields = { store: settings.store, amount: session.amount|amount, order: reference, back: session.return_url, notify: session.notification_url }
    let signature = crypto.sign("rsa-sha256", fields|values|join("-"), settings.private_key)
    return payment.post("https://api.payfast.example/pay", fields|merge({ signature: signature }), reference)
  }
  fn reference(back) { return null }
  fn notified(notification, settings) {
    let told = notification.form
    if told == null { return null }
    let signed = told|filter(fn(value, name) { return name != "signature" })|values|join("-")
    if not crypto.verify("rsa-sha256", signed, told.signature, settings.bank_key) { fail refused("not signed by the bank") }
    return payment.completed(told.order, told.transaction, money(told.amount), told.currency)
  }
}
```

- `answers: "OK"` is the text the provider wants for a notification it takes as received, sent as plain text: one line
  of up to 200 plain characters. Without it the shop answers with JSON. A notification `notified` refuses is answered
  with an error all the same.
- `reference` that gives null leaves it to the shop's signed address to say which payment the customer comes back from.
- `crypto.sign` and `crypto.verify` take an RSA key of 1024 to 4096 bits in PEM, with or without its line breaks, and a
  certificate where a public key is wanted. They look at the key alone, not at a certificate's dates or issuer. Take the
  provider's certificate from the provider's own site, and never from the message it signs.

### Shipping methods and couriers

```
shipping_method "post" {
  name: "The Post"
  fn quote(shipment, settings) {
    if shipment.country != "BG" { return [] }
    let price = num(shipment.weight) > 2 ? money("8.90") : money("4.90")
    return [
      shipping.rate("standard", "Standard post", price, 3),
      shipping.rate("office", "To a post office", price - money("1"), 3, true),
    ]
  }
  fn pickup_points(query, settings) {
    return [shipping.pickup_point("1000-1", "Sofia Central", "2 General Gurko St", "8–20")]
  }
  fn create_shipment(request, settings) {
    return shipping.booked("BG" ~ request.reference, "https://track.example/" ~ request.reference)
  }
  fn track(number, settings) { return shipping.tracking("on_the_way", "Left the sorting centre") }
}
```

| Handler                              | Receives                                                                                                                                                                                                          | Answers                                                                                                                             |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `quote(shipment, settings)`          | `shipment`: country, state, postcode, items[{quantity, weight, length, width, height, name}], subtotal, currency, weight_unit, dimension_unit, weight (the total). Weights and sizes are decimal text (`"3.5"`, null when a product has none): `num()` makes a number of one | a list of `shipping.rate(code, name, price, delivery_days?, to_pickup_point?)`; `[]` when the method does not serve the destination |
| `is_ready(settings)`                 | the settings                                                                                                                                                                                                      | whether the method may be offered; without it, filled required settings suffice                                                     |
| `pickup_points(query, settings)`     | `query`: service, country, postcode, city                                                                                                                                                                         | a list of `shipping.pickup_point(id, name, address, hours?)`                                                                        |
| `create_shipment(request, settings)` | `request`: reference, service (the rate's code), recipient_name, phone, email, street, city, postcode, country, state, pickup_point_id, contents (a shipment as above), cash_on_delivery, declared_value, parcels, customs (below) | `shipping.booked(number, tracking_url?, parcels?)`                                                                                  |
| `label(number, settings)`            | the booked number                                                                                                                                                                                                 | `shipping.label(content, mime_type?)`, the file's bytes                                                                             |
| `cancel_shipment(number, settings)`  | the booked number                                                                                                                                                                                                 | anything; a failure says why not                                                                                                    |
| `track(number, settings)`            | the booked number                                                                                                                                                                                                 | `shipping.tracking(status, description?)`, status `booked`, `on_the_way`, `delivered` or `returned`                                 |

A method with `create_shipment` is a courier: the order screen gets Book, Label, Track and Cancel buttons, each
offered only when its handler exists. When the courier answers that it will not book the shipment (an address it
does not serve, a parcel too heavy), say so with `fail refused("why")`: nothing was booked, and the shop lets the
items go to book again. Any other failure (`fail unavailable`, a timeout, an error) may have come after the courier
booked it, so the shop keeps the shipment as unanswered, its items held, until staff checked with the courier and
cancelled it or used its booking. A label that is a PDF, PNG, GIF or JPEG opens to print; any other type
(ZPL, HTML, SVG) is downloaded as a file. The tracking link customers follow is of the shop's site, or of a host under
`needs.http` or `needs.embed`: any other is left out, with a line in the run's log, and the shipment stands. A plain method has `quote` alone.

**Customs.** `request.customs` is null for a parcel that crosses no customs border. Otherwise it is `{ import_scheme,
import_number, currency, weight_unit, goods }`: the scheme the order was sold under (`"ioss"`) with the shop's number
there, or null for either, and the goods line by line, a bundle as the products in it: `{ product_id, variation_id,
name, quantity, description, customs_code, origin_country, unit_value, value, unit_weight, seller_number, part_number,
barcode, no_barcode }`. The values are money before tax; what the shop did not fill in is null. The scheme's number
belongs to the courier alone: do not log it or keep it.

```
fn customs_lines(customs) {
  if customs == null { return [] }
  return customs.goods|map(fn(one) {
    if one.customs_code == null { fail refused(__("Fill in the customs code of this product first: ") ~ one.name) }
    return { hs: one.customs_code|slice(0, 6), text: one.description, pieces: one.quantity, value: one.value, sku: one.seller_number }
  })
}
```

### Rules, fees and adjusters

A parameter named like a namespace (`cart`, `fee`, `price`, `settings`) hides it inside that function; the check
says so when the function then calls the namespace. Name the cart `basket` when you need `cart.refuse`.

```
cart_rule "no_mixing" {
  fn check(basket) {
    let frozen = basket.lines|map(fn(l) { return l.sku starts with "FRZ-" })
    if true in frozen and false in frozen { return [cart.refuse("Frozen goods ship on their own; order them separately.")] }
    return []
  }
}

order_fee "cod" {
  fn fee(query) {
    if query.payment_method != "cod" { return null }
    return fee.of("Cash on delivery", money("2.50"), true)
  }
}

price_adjuster "trade" {
  fn adjust(query) {
    if query.customer_id == null or query.quantity < 10 { return null }
    return query.price * 0.9
  }
}

order_adjuster "loyalty" {
  fn adjust(query) {
    if query.customer_id == null { return [] }
    return [price.adjustment("Loyalty", money("-3"), null, "returning customer")]
  }
}
```

**What a discount uses up is taken with the order.** An adjuster that takes something off for what the customer has
with it (points, a balance, a voucher of its own) says so in `take(order)`. The shop calls it while the order is being
placed, and only when the order holds adjustments of this adjuster:

```
fields on customer { credit: number { label: "Credit" } }

order_adjuster "credit" {
  fn adjust(query) {
    if query.customer_id == null { return [] }
    let credit = fields.get("customer", query.customer_id, "credit") ?? 0
    return credit > 0 ? [price.adjustment("Credit", money(credit * -1))] : []
  }
  fn take(order) {
    for change in order.adjustments {
      let left = fields.increment("customer", order.customer_id, "credit", num(change.amount))
      if left < 0 { return "Your credit was used in another order. Look at the total again." }
    }
    return null
  }
}
```

What `take` writes is saved with the order or not at all, so two orders placed at once cannot spend the same credit:
`fields.increment()` adds for one at a time, and the one that finds too little answers why, which the customer reads,
and is not placed. If `take` breaks, the order is not placed either. It cannot use `http`: the shop's own work waits for
it. Never take in `on order_placed` or `on order_paid`: those run later, when the order stands already.

`query.fields` are the answers given so far to checkout's questions (the extension's own `checkout_field`s and the
shop's forms), by field id, as text: a ticked box is `"1"`, one left unticked is absent. The checkout prices the
order again whenever a box is ticked or a choice made (not at every text answer: the totals would redraw at each
field), so a `checkout_field "use_points" { kind: checkbox }` switches a discount on: `if (query.fields.use_points ?? "") == "1" { … }`. An order the shop edits brings its own answers.
What the adjuster took off is on the placed order's lines, under `adjustments` (§8, "The order map"), with the
adjuster's id as `source`.

| Declaration             | Receives                                                                                                | Answers                                                                                           |
| ----------------------- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `cart_rule.check`       | the cart: customer_id, currency, lines[{id, product_id, variation_id, sku, name, quantity, unit_price}] | a list of `cart.refuse(message)` and `cart.refuse_line(line_id, message)`; empty or null for none |
| `order_fee.fee`         | `query`: items, subtotal, shipping, shipping_option, payment_method, country, customer_id, currency     | `fee.of(label, amount, taxable?, tax_group_id?, as_line?)` or null                                |
| `price_adjuster.adjust` | `query`: product_id, variation_id, quantity, customer_id, price, regular_price, currency                | the new price (money or text), or null to leave it                                                |
| `order_adjuster.take`   | `order`: number, customer_id, currency, test, adjustments[{label, amount, reason}]                      | null, or why the order cannot be placed                                                           |
| `order_adjuster.adjust` | `query`: lines, currency, customer_id, email, order_number, fields                                      | a list of `price.adjustment(label, amount, line?, reason?)`, negative to take off                 |

- `price_adjuster`, `order_adjuster` and `order_fee` set what customers pay, down to nothing: they ask for
  `needs: { prices: change }`, and the manager reads so when enabling.
- **When one fails.** A cart that a `cart_rule` could not check (it broke, ran out of its budget or said
  `unavailable`) cannot be ordered until it answers, and the owner is told: otherwise a cart it breaks on would be
  the way past it. A rule that would rather let the cart through catches the failure and answers `[]`; keep what it
  needs of a service in `cache.set` and `objects`, for a run makes at most 5 HTTP calls. A price, a fee or an
  adjustment that fails is left out, and the order says so.
- **An answer of another kind** than the function is asked for (a text from `check` of a `cart_rule`, a map with no
  end from a page's handler) is a failure as well: it is in the extension's runs, with what was expected, and what the
  shop does is what it does when the function breaks.
- **A payment gateway or a carrier that cannot say whether it is ready** (`not_ready`, `is_ready`) is not offered; the
  shop's others are, and the Payments screen says why.

### Names

What the shop registers by a name (a gateway, a carrier, a rule, a fee, an adjuster, a checkout field, an order action, a
column, a filter, Home, a block, a pattern, a part of the emails, a mailing list, a tool) has a name of lowercase letters,
digits and `_`, from a letter, up to 40 long and not beginning with `x_`; a tool's begins with the extension's id
(`helpdesk_open_ticket`) and may have 64. All add-ons share these names, and the shop keeps one of each: an extension is not
enabled while another add-on has a name of its, and the Extensions screen says which. Begin yours with the extension's id
where another could think of the same.

### Checkout fields, order actions, columns and filters

```
checkout_field "vat_number" {
  label: "VAT number"
  kind: text
  section: billing
  required: false
  help: "For an invoice to a company"
  longest: 20
  fn check(answer, context) {
    if answer != "" and not (answer starts with "BG") { return "A Bulgarian VAT number starts with BG." }
    return true
  }
}

order_action "resend_label" {
  label: "Send the label again"
  fn available(order) { return order.shipping != null and order.status == "processing" }
  fn run(order) {
    jobs.push("resend", { order: order.number })
    return "The label is on its way."
  }
}

job "resend" fn(payload) {
  let order = shop.orders.find(payload.order)
  # … ask the courier for the label again
}

order_column "vat" {
  label: "VAT number"
  fn value(order) { return order.fields.vat_number ?? "" }
}

order_filter "needs_invoice" {
  label: "Needs an invoice"
  fn find(text) { return [] }
}
```

- `checkout_field`: `kind` is `text`, `textarea`, `checkbox` or `choice` (with `choices`), `section` is
  `billing`, `shipping` or `order`. `check(answer, context)` answers true or null to accept, or the message to
  show. The answer lands on the order under `fields.<id>`.
- `order_action`: `available(order)` decides whether the button shows; `run(order)` does the work and answers
  the message to show. `order` is the order summary (§8, "The order map").
- `order_column` and `product_column`: `value(row)` answers the text of the cell in exports.
- **A handler that is given an order or a customer needs the permission to read them**, so the manager who
  enables the extension is told: `order_action` and `order_column` need `orders: read` (they get the order, with
  its customer's email and addresses), and so do `on order_note_added` (every note, those for the staff only
  included), `on order_needs_attention` and an `order_filter` with `find` (what the staff type to search the
  orders, often a customer's email, name or phone); `order_adjuster`, a `checkout_field` with `check`, and the `account_after`
  slot need `customers: read` (they get the customer's id and email); a `cart_rule` and `on cart_item_added`,
  `cart_item_changed` and `cart_item_removed` need `cart: read` (or `cart: change`): they see every shopper's cart. Without it the check says which to ask
  for. A carrier, a payment gateway and a mailing list get an address or an email as what they are for.
- `order_filter` and `product_filter`: a filter of the admin lists. An extension puts records under it with
  `shop.orders.mark(number, "needs_invoice")` (needs `orders: write`) and takes them out with `unmark`; `find(text)`
  answers ids for a search under the filter, `[]` for none.

**The order map**, as `order_action`, `order_column` and `shop.orders.find` give it: number, status, placed_at,
paid_at, email, customer_id, source, billing{first_name, last_name, street, city, postcode, country, state, phone},
shipping_address (the same or null), lines[{product_id, variation_id, sku, name, quantity, unit_price, total,
tax, personalisation, type, add_on_type, adjustments[{kind, source, label, amount, scope, reason}]}], subtotal,
discount, shipping_total, tax, total, refunded, currency, shop_currency, exchange_rate, language, payment, transaction_id,
shipping, shipping_option, note, fields, fees, test, erased. `erased` is true once its customer asked to be forgotten: its
email and names are nobody's, so keep no person for it. `language` is the one it was placed in, such as `de_DE`. `shop_currency` and
`exchange_rate` are null for an order in the shop's own currency; for another, one unit of the shop's made `exchange_rate`
of the order's, so `total / num(exchange_rate)` is what it was worth to the shop. `shipping` is the option's name as the customer read it; `shipping_option` its id
(`rate:4`, `carrier:12:express`, `pickup:12:3`), as `order_fee`'s query and `shop.orders.create` name it; both null when
nothing ships. A line's `adjustments` are the changes to its price after its unit price, as the order keeps them: `kind` is
`coupon`, `automatic`, `manual`, `add_on` or `adjuster`; `source` the coupon's code, the extension's or
adjuster's id, or the shop manager's user id; `amount` is money, below zero for a discount; `scope` is `line` for
the line's own or `order` for its share of a change to the whole order.

An order's `source` is null for the shop's own checkout and `"agent:<platform>"` (as `agent:assistant.example`)
when an AI agent prepared it for the buyer.

### Home, assistant tools, product blocks and mailing lists

```
object "ticket" { fields: { subject: text, state: choice { of: ["open", "closed"] }, due: date }, index: [state, due] }

home "tickets" {
  fn tiles() { return [home.tile("Open tickets", str(objects.ticket.count({ where: { state: "open" } })), null, "/wp-admin/admin.php?page=orillacart-extensions")] }
  fn needs_you() {
    let overdue = objects.ticket.count({ where: { state: "open", "due <": time.today() } })
    return overdue > 0 ? [home.line(overdue ~ " tickets are overdue", null, "warning")] : []
  }
}

assistant_tool "guide_open_ticket" {
  title: "Open a support ticket"
  description: "Records a ticket for the shop's team"
  input: { subject: text, priority: number }
  read_only: false
  risk: customers
  fn run(arguments, call) {
    return objects.ticket.create({ subject: arguments.subject, priority: arguments.priority ?? 1, state: "open" })
  }
}

product_block "lead_time" {
  title: "Lead time"
  description: "How long the product takes to ship"
  fn render(product, settings) {
    let days = fields.get("product", product.id, "lead_time")
    return days == null ? "" : "<p class=\"lead-time\">Ships in " ~ html.escape(str(days)) ~ " days</p>"
  }
}

site_block "notice" {
  title: "Notice"
  description: "A line of news for any page"
  settings: { text: text { label: "Text" }, tone: choice { label: "Tone", of: { info: "Info", sale: "Sale" } } }
  fn render(settings) {
    return "<p class=\"notice " ~ (settings.tone ?? "info") ~ "\">" ~ html.escape(settings.text ?? "") ~ "</p>"
  }
}

mailing_list "newsletter" {
  name: "Our newsletter"
  fn subscribe(subscriber) { http.post("https://mail.example/subscribe", { json: { email: subscriber.email, name: subscriber.name } }) }
  fn unsubscribe(email) { http.post("https://mail.example/unsubscribe", { json: { email: email } }) }
  fn forget(email) { http.post("https://mail.example/forget", { json: { email: email } }) }
}
```

- `home.tiles()` answers `home.tile(label, value, detail?, url?)` items; `needs_you()` answers
  `home.line(text, url?, tone?)` items with tone `attention`, `warning` or `info`. A url is a Shop page
  (`orders?status=processing`), an admin page (`admin.php?page=…`), a path or an http(s) URL of the site;
  another scheme is an error, and an http(s) URL on another site shows without its link. Each line and each tile's
  label begins with whose it is, in the shop's words (`Extension “Tickets” (tickets): 3 tickets are overdue`), so
  none reads as the shop's own, whatever the extension calls itself.
- An `assistant_tool` becomes a tool of the shop's assistant and MCP server. `input` is a JSON schema of the
  arguments (`{ type: "object", properties: { … }, required: [ … ] }`), or the short form the object fields use
  (`{ company_id: number, items: text { required: true, help: "…" } }`), which becomes one; a client refuses a
  tool whose schema is not one, so write one or the other. `read_only` and `risk` (`money`, `deleting`,
  `customers`, `opening`, `publishing`, `changes`) tell the assistant how careful to be: a tool that is not
  `read_only` and names none of these waits for the owner's yes as `changes`. `run(arguments, call)` gets the arguments and `call: { user_id, key_name }`; a `fail refused`
  is shown to the assistant as the tool's refusal.
- A `product_block` is a block the editor can place on product pages. `render(product, settings)` answers HTML,
  which the shop cleans (tags and attributes a post may hold, and of those only what a template may print, §10)
  before printing. Escape text with `html.escape`.
- A `site_block` is a block the editor and the Site Editor can place anywhere. `settings` declares what the owner
  fills in the block's sidebar, as the extension's own settings are declared (text, number, boolean, choice);
  `render(settings)` gets what was set (a setting never set is missing) and answers HTML, cleaned as a product
  block's.

- **`beside`** (`site_block` and `product_block`): the block takes its place by itself, so the owner need not put it
  there. It names the shop's blocks it stands by, each with a side:

  ```
  site_block "gift" {
    title: "Gift message", description: "Says a gift can be wrapped"
    beside: { "cart-items": "after", "checkout-items": "after" }
    fn render(settings) { return "<p>We wrap gifts for free: write it in the order's note.</p>" }
  }
  ```

  The names are the shop's blocks of the cart, the checkout, the order's page and the product's page, without
  `orillacart/`; the [reference](../../../docs/extension-scripts.md) lists them. In the editor the block is one like
  any other: the owner moves it, sets it, or removes it, and a removed one does not come back. It never stands
  *inside* one of the shop's blocks, and what leaves out its anchor leaves it out too. On WordPress before 6.8 it
  shows only on pages the owner has not arranged.

#### Blocks for layouts

A block may be a whole layout: a list of features that open and close, a section that holds other blocks, or, in a
frame of its own, tabs and a carousel.

```
site_block "features" {
  title: "Features", inner: true
  editor: "features-editor.js"
  settings: {
    accent: color { label: "Accent" },
    features: list { label: "Features", fields: { title: text { label: "Title" }, text: text { label: "Text" } } }
  }
  fn render(settings, context) {
    let items = ""
    for feature in settings.features ?? [] {
      items = items ~ "<details><summary>" ~ html.escape(feature.title ?? "") ~ "</summary><p>" ~ html.escape(feature.text ?? "") ~ "</p></details>"
    }
    return "<section style='border-top: 4px solid " ~ (settings.accent ?? "#000000") ~ "'>" ~ items ~ context.content ~ "</section>"
  }
}

# Tabs need code in the browser, so this block shows in a frame of its own.
site_block "tabs" {
  title: "Tabs"
  template: "tabs.html", assets: ["tabs.js", "tabs.css"]
  settings: { tabs: list { label: "Tabs", fields: { title: text { label: "Title" }, text: text { label: "Text" } } } }
  fn render(settings) { return { tabs: settings.tabs ?? [] } }
}
pattern "hero" { title: "Hero with a button", categories: ["banner"], file: "patterns/hero.html" }
```

- **A block's own kinds of settings**, beside text, number, boolean and choice: `image` (the media library's: the
  block gets `{ id, url, alt, width, height }`), `link` (an address: http(s), `mailto:`, `tel:`, a path or `#…`),
  `color` (`"#1e40af"`), `product` (a published product's id), `category` (a product category's id), `rich_text`
  (HTML as a post holds it, cleaned so) and `list` (items, each a map of its `fields`: up to 50, none a list). Each
  is checked as `render` gets it; one that does not hold is missing.
- **`context`**, `render`'s second argument: `post_id` (the post or page it is on, null in a template), `preview`
  (the editor is showing it) and `content`. A `render(settings)` written without it is called so.
- **`inner: true`**: the owner places blocks inside it, and `context.content` marks where they go; left out, they
  go after the block's own HTML. They are printed as they are: they are the owner's.
- **No code on the page**: a block's HTML runs nothing where it is placed, and the editor's canvas shows it as the
  server renders it (design 83). A block with code or styles of its own shows in a
  frame, as `tabs` above does.
- **`template` and `assets`** (`product_block` too): with a `template`, `render` answers its data instead of HTML.
  With `assets` as well, the block shows in a frame of its own on the shop's pages (§10, "In a frame of its own").
  Such a block holds no blocks of the owner's, so it takes no `inner`; the editor shows its name in its place.
- **`editor`**: a script of the block's own that edits its settings, in a sandboxed frame of the block's sidebar
  (as an admin screen's, §9: a worker with no cookies, no nonce, no network). `orillacart.block.get()` answers the
  settings, `block.set({ tabs: [...] })` sets them (only the declared ones), and `orillacart.api()`,
  `orillacart.media()` work as on a screen. The page holds `<div id="editor"></div>` for it; the sidebar's own
  controls stay below.
- **A `pattern`** is a layout the editor offers to insert: the file under `patterns/` (block markup, as the code
  editor shows it) with a `title`, `description` and `categories` (WordPress's: `banner`, `buttons`, `columns`,
  `featured`, `footer`, `gallery`, `header`, `text`; `shop` when none). Inserting it writes it into the post, so it
  is cleaned as a template prints (no script, no handlers), and one whose blocks' attributes hold HTML or a `[`
  (a block prints its attributes as it likes, and the page then runs shortcodes) is left out, as cleaned.
- A `mailing_list` is a list the newsletter sign-up can subscribe to. `subscriber` has `email` and `name`.

### Parts of the emails

```
email_part "points" {
  title: "Points earned"
  description: "The points an order earned, and where to spend them"
  about: "order"
  fn pieces(email) {
    let points = email.order == null ? null : fields.get("order", email.order, "points")
    if points == null or email.for_shop { return [] }
    return [
      { type: "heading", level: 2, text: "Thank you" },
      { type: "text", text: "This order earned <strong>" ~ points ~ " points</strong>." }
    ]
  }
}
```

A part is something the extension says in the shop's emails. The owner finds it under **Add** in an email's editor, with
the extension's name beside it, and puts it where it belongs, or nowhere.

- **`about`**: `"order"`, `"customer"`, `"product"` or a list. Emails about any of these offer the part. `"customer"` needs
  `customers: read`.
- **`email`** is `{ kind, order, customer, product, for_shop, preview }`: which email it is (`"order_shipped"`), the
  order's number, the customer's and the product's id (null where the part is not about them or the email has none),
  whether it is the shop's own copy, and whether the owner is only looking: a preview may have no customer or order, and
  a part can then say an example.
- **`pieces`** answers a list of pieces, never HTML: `text`, `heading`, `list`, `button`, `picture`, `columns`, `line` and
  `space`, up to 30. The shop writes them in the owner's look. `[]` says nothing. A text takes `<strong>`, `<em>`, `<u>`,
  `<s>`, `<br>` and links; `html.escape` what a person typed.
- **Links and pictures** are of the shop's site, or of the hosts under `needs: { embed: [...] }` the manager granted. A
  picture is one of the media library (`image: 12`) or an address (`src: "https://…"`).
- **It only reads.** A function that changes the shop or calls another site is refused there: keep what the email needs
  before, in a field or an object.
- **What breaks is left out**: the email goes without the part, and the log says why.

### Emails of its own

```
extension "wishes" { name: "Birthday wishes", needs: { customers: read, email: send } }

email "birthday" {
  title: "Birthday wishes"
  values: { first_name: "First name", code: "Coupon code" }
  places: { gift: "The gift page" }
  samples: { first_name: "Ada", code: "HB-7QK2" }
  subject: "Happy birthday, {first_name}"
  pieces: [
    { type: "heading", text: "Dear {first_name}" },
    { type: "text", text: "Here is something for you: <strong>{code}</strong>" },
    { type: "button", text: "Choose your gift", to: "gift" }
  ]
}

job "wish" fn(payload) {
  let customer = shop.customers.find(payload.customer)
  if customer == null { return }
  shop.email.send_own("birthday", customer.email, { first_name: customer.first_name, code: payload.code })
}
```

The owner finds it on **Shop → Settings → Emails**, under **Emails of extensions**, and lays it out as they do the shop's
own: they reword it, move what it says and translate it. The extension says when it goes, and with what.

- **`subject` and `pieces`** are what it starts with, written down and not worked out: the pieces of an `email_part`. All
  its words are among the extension's to translate, and an email goes in the language `send_own` is told.
- **`values`** are what its texts may name, as `{first_name}`, each with the label the owner picks it by. They are plain
  text: HTML in one is shown as it is written, so nothing needs escaping. `{site_name}` is always there.
- **`places`** are where its buttons may go (`to: "gift"`) besides an address (`url`); `to: "shop"` is always there. The
  address comes with the email, and is on the shop's site or a host under `needs: { embed: [...] }`.
- **`samples`** are what the values say in the owner's preview.
- **`shop.email.send_own(name, to, values, reply_to?, language?)`** sends it. A value or place left out says nothing: a text
  that names only it, or a button to it, is left out. A name the email does not have is refused.
- Pictures are of the media library (`image: 12`), so that the owner can change them.

## 9. Routes and pages

```
object "ticket" { fields: { subject: text, state: choice { of: ["open", "closed"] }, due: date }, index: [state, due] }

route GET "/tickets" { who: manager } fn(request) {
  return objects.ticket.query({ where: { state: request.query.state ?? "open" }, limit: 50 })
}

route POST "/tickets/{id}/close" { who: manager } fn(request) {
  let ticket = objects.ticket.update(num(request.params.id), { state: "closed" })
  if ticket == null { return respond.error(404, "No such ticket") }
  return respond.json(ticket)
}

route GET "/status" { who: public } fn(request) {
  return { open: objects.ticket.count({ where: { state: "open" } }) }
}

page "/support" { template: "support.html" } fn(request) {
  return { tickets: objects.ticket.query({ where: { state: "open" }, limit: 10 }), who: request.user }
}
```

A route lives at `/wp-json/orillacart/v1/addons/x/<extension>/<path>` and runs through the shop's own REST pipeline:
authorization, the REST nonce for browsers, API keys and OAuth for agents, the rate limit of a visitor's forms (a public
route that changes something: 1 200 per caller in 10 minutes for all the extension's, or the route's own `limit: n`
or `limit: none`; signed-in callers are not counted, and a public read only from the moment it spends: the first
call that writes, mails, calls out or pushes a job counts the visitor, and one over the limit answers 429 with
`Retry-After`; "Budgets and failures" in `docs/extension-scripts.md`),
and the change log. `who` is `public`, `server` (another machine, as a webhook: below), `account` (a logged-in customer) or `manager` (the default). A manager
route is a full shop manager's, or with `right:` the staff's who hold that right: `right: view_orders` (the
words are `orders`, `refunds`, `customers`, `catalog`, `marketing`, `settings`, `extensions`, each but `refunds`
with a `view_` form, and `view_reports`; changing includes looking; a word the shop does not have is a finding,
and leaves the route a full manager's). `request.user.rights` lists the caller's rights, and
`request.user.manager` is true for a full manager only. An `admin_page` and an `assistant_tool` take `right:`
the same way. A manager route is also one of the
assistant's tools, `x_<extension>_<method>_<path>` (`x_payfast_post_refunds`), unless it says `tool: false`; `tool:
"name"` names it, `title`, `description`, `input` (a JSON schema of the body) and `risk` describe it, and without
`input` the tool takes `params`, `query` and `body` maps. The handler gets the request map a REST call would give
it, as the manager who holds the key. On a request with a read-only key, every function that changes the shop or
reaches outside it refuses (`fail refused`), whatever the route's method or the tool's `read_only` say: writes to
records, fields and marks, `jobs.push`, mail, and every `http.*` call, `http.get` included, since a URL can carry
the shop's data to another host. The same holds for a tool the shop lists as only reading, whichever key calls
it: a `GET` route run as a tool, and an `assistant_tool` with `read_only: true`. Nobody is asked before such a
tool runs, so it is held to reading, and so is whatever of the
extension the shop runs for it meanwhile (its shipping method, asked by a quote). It may keep notes with `cache.*`: it reads
what the extension keeps, and what it keeps itself only such runs read, never a page's route, a job or an event, since
nobody was asked whether what the assistant told it may go there. A tool that changes
something is a `POST` route, or says `read_only: false`. Called as a route, by the extension's own screen, a
`GET` handler runs as written. Path
parameters are `{name}`.

The handler receives one map: `method`, `path`, `params` (from the path), `query`, `body` (the JSON body as a
map, or null), `raw` (the body as sent, byte for byte), `headers` (lower-case names: `accept`, `accept-language`,
`content-type`, `user-agent`, `x-request-id`, and the signature headers of webhooks: Stripe's, Standard
Webhooks' and Svix's, GitHub's, Shopify's, PayPal's; and those the route names, below; never cookies or `authorization`) and
`user: { id, logged_in, manager }`.

**Webhooks.** A provider that calls the shop back is another server: its route says `who: server`. No page of the
site calls it, so it is asked for no nonce, and it acts for nobody: `request.user.id` is null and there is no cart. Its
calls are counted as a public route's. Anyone can reach the address, so the route checks the signature before believing a
word: `if not webhook.verify(request, settings.get("signing_secret"), "stripe") { return respond.error(401,
"Not signed") }`. The schemes are `stripe` (`Stripe-Signature`), `standard` (Standard Webhooks, as Svix and
others send them: `webhook-id`, `webhook-timestamp`, `webhook-signature`, the secret as `whsec_…`) and `github`
(`X-Hub-Signature-256`). A timestamped signature more than five minutes from now is no match, so an old request
sent again proves nothing; the comparison takes the same time whatever it finds. Another provider's scheme is
`crypto.hmac` over `request.raw` and `crypto.equals` with the header. A provider with a header of its own is named
on the route, up to five headers, and the manager reads their names when enabling the extension:

```
route POST "/acme" { who: server, headers: ["x-acme-signature"] } fn(request) {
  let expected = crypto.hmac("sha256", request.raw, settings.get("signing_secret"))
  if not crypto.equals(expected, request.headers["x-acme-signature"] ?? "") { return respond.error(401, "Not signed") }
  return { received: true }
}
```

Only what webhooks are signed with can be named: a name, then `-signature`, `-sig` or `-hmac` (with `-256`, `-sha256`
or `-timestamp` after it, too), `-timestamp`, `-event`, `-topic`, `-webhook-id`, `-event-id` or `-delivery-id`. Any
other may be the caller's sign-in, and the check refuses it. A route that keeps its answer (`cache`) is given no headers.

A gateway's `notified` gets the same `raw` and the same headers, and those the gateway names (`headers`). A route answers with a map or
list, sent as JSON (a map inside the answer stays a map, `{}` and `{ 0: … }` too; at the top of the answer WordPress writes such a map as a list, so give it a key), or with one of `respond.json(data, status?)`, `respond.error(status, message)`,
`respond.redirect(url, status?)` and `respond.html(template, data?, status?)`. A redirect goes to a path or
address of the site, or over https to a host declared in `needs.http`; anywhere else is an error. Its status is
301, 302, 303, 307 or 308, 302 when left out (304 to 306 send no one anywhere and are an error). A redirect is
for a visitor's browser: a signed-in caller (a script calling with the user's nonce, such as an admin screen's
`orillacart.api()`) gets 409 instead, since what it is sent to would answer as that user. Because WordPress's REST server
answers JSON, `respond.html` travels as `{ "html": "…" }` for the caller to insert. The same routes become the assistant's tools when declared as such (PLAN 331).

A `page` is a storefront page of the extension's own, with a URL of the site's: the buyer portal, an application
form, a tracking page. It is rendered by the shop's **Extension page** block, so it lives wherever that block is
placed and wears the theme like any page. The handler gets a request as above with the page's query string, and
its map is the template's data; the template is one of the extension's own (§10). An extension cannot claim a
URL by itself: someone places the block, which is how the owner decides where the page lives. In the editor
that is "Extension page" among the blocks, with the extension and the path chosen. Through the assistant it is
`create_landing_page` (a draft page holding the block) and `publish_page`, with this block markup as the content:

```html
<!-- wp:orillacart/extension-page {"extension":"trade","path":"/trade"} /-->
```

`list_pages` shows the pages the site has, `show_page` one of them, and `change_page` puts the block into an
existing page. A page made this way is a WordPress page: its URL is its slug, its title and visibility are the
page's, and it can be linked from the storefront's navigation like any other.

An `admin_page` is a screen of the extension's own in the **Shop** menu of wp-admin, for the full shop manager,
or with `right:` for the staff who hold that right (as a route's, above):

```
object "ticket" { fields: { subject: text, state: choice { of: ["open", "closed"] }, due: date }, index: [state, due] }

admin_page "/tickets" { title: "Tickets", template: "tickets-admin.html", assets: ["tickets.js"] } fn(request) {
  return { open: objects.ticket.query({ where: { state: request.query.state ?? "open" }, limit: 50 }) }
}
```

The entry is titled as declared, placed after the shop's own groups and before System, and opens
`admin.php?page=orillacart-x-<extension>-tickets`. The handler gets the request as a route's, with the screen's
query string, as the manager; its map is the template's data, and `fail refused("…")` shows the message instead
of the screen. No permission is needed beyond the manager's own: the screen is theirs.

The screen shows in a **frame of its own**: a sandboxed iframe under the screen's title, with WordPress's admin
styles (`notice`, `card`, `button`, `wp-list-table`, `form-table`) and as tall as what it shows. It names its files
under `assets` (scripts and stylesheets under `assets/` in the package, with `assets: serve`). The stylesheets load in
the frame, where any CSS goes. The scripts run in a **worker** inside it, one after the other, with a `document` that
begins as the screen's template and is drawn as it changes. They may be anything the package ships: a framework, a
bundle, a library (React and Preact draw as they are). They have no page of the admin's in reach, no cookies, no nonce
and no network (`fetch` is refused). `orillacart` is their way out, each call a message the admin checks:

| Call                                        | Answers                                                                       |
| ------------------------------------------- | ----------------------------------------------------------------------------- |
| `orillacart.api(method, path, body)`        | one of the extension's own routes, `/addons/x/<extension>/…`, with a query of plain names (`?page=2&filter[status]=open`); any other path, and a query name that is not letters, digits, `-` and `_` after a letter, is a 403, as the storefront's client answers: `{ ok, status, data }` or `{ ok, status, code, message, violations, retryAfter }`; a 429 (a site's own limit, as a manager's calls are not counted) also shows the manager a notice, and `retryAfter` is the seconds to wait |
| `orillacart.notice(text, tone)`             | a notice above the screen, after whose it is (`Extension “Tickets” (tickets): Closed.`); tone `success`, `error`, `warning` or `info` |
| `orillacart.navigate(url)`                  | opens a screen of the Shop menu (`admin.php?page=orillacart-…`: the shop's, an add-on's, an extension's), the shop's product list (`edit.php?post_type=orillacart_product`), a new product (`post-new.php?post_type=orillacart_product`) or a product's editor (`post.php?post=<id>&action=edit`); for an address elsewhere (`https:`, `mailto:`, `tel:`) the shop shows it and asks first; any other, the rest of the admin included, is refused |
| `orillacart.copy(text)`                     | puts a text on the visitor's clipboard, on a site with https                     |
| `orillacart.save(name, content)`            | saves a file on the visitor's device: a text or a `Blob` of at most 10 MB, named `.csv`, `.txt`, `.json`, `.ics`, `.vcf`, `.pdf`, `.xlsx`, `.png`, `.jpg`, `.webp` or `.gif` |
| `orillacart.media({ type, multiple })`      | the media library's picker: `[{ id, url, alt, title, mime, width, height }]`, none when closed |
| `orillacart.measure(element)`               | where an element is and how large: `{ x, y, width, height, scrollWidth, scrollHeight, scrollLeft, scrollTop, clientWidth, clientHeight }` |
| `orillacart.shop`                           | `{ language, currency }`: what the page is shown in, as a browser names it (`'de-DE'`), and what the visitor sees prices in (`'EUR'`) |
| `orillacart.price(amount, currency)`        | an amount (`'12.50'`) as the shop writes prices, in the visitor's currency or in the shop's own when named; it is not converted |
| `orillacart.__(text, …values)`              | the extension's words in the language shown (§15), `%s` and `%d` filled with the values in their order, `%1$s` by number; `_x(text, context, …values)` and `_n(one, many, count)` as in a script |
| `orillacart.canvas(element)`                | a `<canvas>` to draw on, an `OffscreenCanvas` with its `getContext()`; the same one each time |

What a screen may show, in its template and from its scripts:

- **Elements**: HTML's for text, media, lists, tables, forms and fields, `<dialog>`, `<canvas>`, `<style>`, SVG
  drawings, elements of your own (`x-ticket`), and an `<iframe>` of a site the extension names under `embed` (§10).
  Not drawn: `<script>`, `<object>`, `<embed>`, `<meta>`,
  `<base>`, `<link>`; nor `on…` attributes (use `addEventListener` or `element.onclick = …`), `action`, `target`,
  `download`, `srcdoc` and `contenteditable`. What is left out is named in the browser's console. A page's rule that
  ids and field names begin with `x-<extension>-` is not a screen's.
- **A `<script type="application/json">`** in the template is not drawn, and the scripts read it.
- **A link** opens in the admin when it points into it. One to another site, an email address or a telephone number
  opens after the shop has shown the address and the visitor says so. A listener stops it with `event.preventDefault()`.
- **A form** is sent nowhere by itself. Its `submit` event comes after the browser has checked its fields, and the
  script sends them to a route of its own: `orillacart.api('POST', path, Object.fromEntries(new FormData(form)))`.
- **A field's own message**: `field.setCustomValidity('That name is taken.')` keeps the form from being sent and shows your
  words at the field, as `field.reportValidity()` does at once; `setCustomValidity('')` takes it back, best in the field's
  `input` event. `checkValidity()`, `validationMessage` and `validity.valid` say how a field stood at the last event.
- **The scripts are plain ones**: they run in the order they are named, in one worker, and share their top-level names.
  They do not `import`, so what is written in modules or comes from npm is bundled into one file first, in a format
  that is a plain script (`esbuild app.jsx --bundle --minify --format=iife --outfile=assets/app.js`). The package
  holds the bundle; its sources stay with you.
- **`event.preventDefault()`** stops a link and a submit. Other things a browser does of its own, such as moving the
  cursor, have happened when the script hears of them. The element says beforehand what it keeps for the script, for
  itself and what is in it: `<input data-oc-prevent="keydown:ArrowDown keydown:Enter">`. A key is named one by one, as
  `event.key` has it (`keydown:Space`, `keydown:Control+k`); besides keys there are `beforeinput` (all typing), `mousedown`
  (a press that would take the focus from a field), `paste`, `dragstart`, `selectstart`, `contextmenu`, and `wheel`, which
  works while the visitor is in the frame. For drags by touch, set `touch-action: none` in the styles.
- **A drag** goes on past the frame's edge with `element.setPointerCapture(event.pointerId)` on `pointerdown`.
- **The frame is as tall as what it shows**, open menus and dialogs included. A `100vh` in it is therefore the frame's own
  height, not the screen's, and a part with it does not get shorter again: give such parts a height of their own.
  `showModal()` opens where the visitor is looking.
- **Moves and scrolls** (`pointermove`, `mousemove`, `touchmove`, `wheel`, `scroll`) are told once for each picture drawn,
  with the latest place and the whole of the wheel's turn.
- **Right to left**: in a shop written so, the frame's page has `dir="rtl"`, and `document.documentElement.dir` says it.
- **Sizes, places and styles** are read as in a page: `getBoundingClientRect()`, `offsetWidth` and the like,
  `getComputedStyle()`, `document.elementFromPoint()`, `matchMedia()`, `ResizeObserver` and `IntersectionObserver`. They
  answer what the page last told: right for what stands there as the script starts and in every event, one step behind for
  what the script drew a moment ago. Measure that in a `ResizeObserver`, or with `await orillacart.measure(element)`, which
  asks the page itself. A frame is as wide as its place, and `matchMedia('(min-width: 600px)')` means that width.
- **A canvas** has its `getContext('2d')` at once, and each drawing is copied to the screen. For `webgl`, and for what draws
  many times a second, `await orillacart.canvas(element)` hands over the canvas itself. `toDataURL()` cannot answer;
  `toBlob()` does.
- **Libraries** that work as they come: React, Preact, Vue, jQuery, Chart.js, uPlot, Konva, Leaflet (its own pictures as
  tiles), Swiper, Embla, SortableJS, Choices, Tom Select, Flatpickr, Floating UI and Signature Pad among them. One that
  makes code from text (Alpine's usual build) or needs a shadow root (`attachShadow()`) does not.
- **What a script may ask of an element** is a list: `scrollTo({ left, top })` and `scrollIntoView()` are on it and
  `scrollBy()` is not. All the methods, properties and events are in the
  [reference](../../../docs/extension-scripts.md#in-a-frame), taken from the list the frame itself goes by.
- **`navigate()`, `media()`, `copy()` and `save()`** work within five seconds of a click or a key in the screen, not as it opens.
- **There is an end to it**: 50,000 parts on the screen at once, 500 deep, and 100 calls waiting for their answers. A script
  that draws more is stopped, and its place says so. One call sends lists, plain objects, texts, numbers and dates,
  two million parts and characters at most. `notice()` shows the last thing said, one at a time.
- **No other address**: `eval`, `import()`, `importScripts()` and a script the screen does not name are refused.
  Pictures, styles and fonts load from the site and its uploads.

A script with a mistake in its writing does not start, and the screen says so with the browser's message. One it makes later,
a promise nobody caught included, is among the extension's recent runs as `script tickets/tickets.js:12`, also when it
happens in a shopper's browser: a few an hour are kept.

```js
// assets/tickets.js
// in the template: {{#open}}<button type="button" data-x-support-close="{{ id }}">Close</button>{{/open}}
document.querySelectorAll('[data-x-support-close]').forEach((button) => button.addEventListener('click', async () => {
  const result = await orillacart.api('POST', `/addons/x/support/tickets/${button.dataset.xSupportClose}/close`);
  orillacart.notice(result.ok ? 'Closed.' : result.message, result.ok ? 'success' : 'error');
}));
```

### A landing page that lists products

`shop.catalog.list(query)` is the shop's own listing: the search index the shop page uses, its filters with how
many products each value would leave, its sorts and pages, and its product cards. It finds only what a shopper may
find (on sale, not behind a password), in the shopper's language and currency, priced as the shop shows prices to
them, and so it needs no permission. A query takes `words`, `category_id`, `tag_id`, `brand_ids`, `filters` (the
shop's filters by key, the values chosen: `{ colour: ["red", "blue"] }`), `price_min`, `price_max`, `in_stock`,
`featured`, `on_sale`, `sort`, `page` and `per_page` (up to 24); `facets: true` adds the filters' counts and the
price range, `cards: true` the shop's cards as HTML.

Two ways to page and filter, and both hold traffic:

- **A page**, rendered on the server: the choices are the address's query (`?page=2&colour=red`), the handler reads
  them from `request.query`, and the template prints the products and the filters as links. A page is no REST
  request and is not counted while its handler only reads; one that mails, calls out or writes is counted by
  who opens it, as a public route is. The handler is given the query's plain names (letters, digits, `-`, `_`),
  not WordPress's own. The site's page cache keeps it like any other.
- **A route the page's script calls** as the shopper ticks filters. Declare `cache` on it: visitors who choose the
  same filters are answered from what the first one got, without running the extension, until a product changes. Kept
  are answers of up to 256 KB to queries of up to 1 KB, 500 different ones a route in the time one is kept;
  past that the handler runs. The handler of such a route gets no headers and no body: its answer is every
  visitor's, made from the parameters, the query, the language and the currency it is kept by.

```
route GET "/products" { who: public, cache: 300 } fn(request) {
  let q = request.query
  return shop.catalog.list({
    words: q.q ?? null, category_id: q.category ?? null,
    filters: { colour: q.colour is defined ? (q.colour is list ? q.colour : [q.colour]) : [] },
    sort: q.sort ?? "", page: q.page ?? 1, per_page: 12, facets: true, cards: true
  })
}
```

The answer is `{ products, total, page, pages, per_page, facets, price_range, cards, sorts }`: print `cards` where the
products go, or build your own from `products` (`url`, `image`, `price` as shown, `regular_price` while a sale runs),
and each facet's values as the shopper's choices with their `count`. Reads are never rate limited, and a cached one
costs the shop once per choice.

What a listed product has, for a card of your own:

- `price`, `regular_price` and `highest_price` are text (`"49.00"`), or null: compare and print them as
  `money(product.price)`. `price` is null where the shop hides it; `highest_price` is there when the choices cost
  differently ("from 15.00 to 22.00").
- `type` is `"physical"` or `"virtual"`, no other word.
- `image` is null for a product without a picture, else `{ url, alt, width, height }`.
- A product the shopper can buy at once has `for_sale` and `in_stock` and no `highest_price`; link any other to its page.

## 10. Templates and slots

An extension's templates are `.html` files under `templates/` in the package. A `template:` of a page, an admin
page or a slot, the template of `respond.html` and of `view()` is such a file's path inside `templates/`
(`note.html`, `parts/card.html`): lowercase letters, digits, `_`, `.`, `-` and `/`, each folder starting with a
letter, a digit or `_`. A path with `..`, `./`, `\` or `@` is a finding, and `view()` and `respond.html` refuse
it: an extension names only its own templates.

A template is HTML with a few tags, and nothing else (design 83). It holds no logic: the script works out what to
show and hands the template the values, and the template places them.

| Tag                        | What it prints                                                                                       |
| -------------------------- | ---------------------------------------------------------------------------------------------------- |
| `{{ name }}`, `{{ order.total }}` | a value of the data, escaped: text, a number, money as the shop writes it, true or false       |
| `{{ . }}`                  | the current item of a section                                                                        |
| `{{ "Add to cart" }}`      | words, in the language shown, from the extension's translations (§15)                               |
| `{{#items}}…{{/items}}`    | the section for each item of a list; once for a map or a value that is set; not at all when it is empty, false or missing |
| `{{^items}}…{{/items}}`    | the section when the value is empty, false or missing                                                |
| `{{> parts/card.html }}`   | another template of the extension's own, with the same data, at most 8 deep                         |
| `{{! a note }}`            | nothing: a note for whoever reads the template                                                      |

Inside a section a name is looked up in the item first, then outward. A list or a map is not printed: a section
walks it. Every value is escaped; HTML reaches a template only as a value the shop made, `html.clean(text)` (HTML
from elsewhere, a product's description, a service's answer, with what a page may not hold taken out) or
`view("part.html", data)` (another template rendered). There is no `{{{ }}}` and no `&`. Words are written in
double quotes and are listed for translators as the script's are; a count or a value goes in from the script,
which has `_n()` and the filters, and `price.text(amount)` to write money in a sentence as the shop writes prices
(a template prints money so by itself, in the currency it is in, never converted):

```
slot "product_after_details" { template: "note.html" } fn(context) {
  let days = fields.get("product", context.arguments[0], "lead_time") ?? 0
  return { days: _n("%d day", "%d days", days)|replace({ "%d": days }), soon: days < 3 }
}
```

```html
<p class="lead-time">{{ "Ships in" }} {{ days }}{{#soon}} <strong>{{ "Soon" }}</strong>{{/soon}}</p>
```

What a template may hold is checked when the package is saved: an unclosed section, a tag over two lines, a name
that is not one (`{{ price * 2 }}`: the script works it out), and what the page would not keep (below), each with
its line. A template is read once a request and rendered within the run's budget (§7) when a script renders it
(`view()`, `respond.html`), and within 100 000 steps and 2 MB of output when the shop does (a slot, a page, an
admin screen); past them the render fails.

- `slot "<name>" { template, assets } fn(context)`: the template prints where the storefront's template has the slot.
  The handler gets `{ slot, arguments }`, where `arguments` is what the storefront passed, and whatever map it
  answers is the template's data, beside `slot` and `arguments`. The handler may be left out. The slots and what
  each passes:

  | Slot                                                                                                 | `context.arguments`                                                                                                      |
  | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
  | `product_before_form`, `product_after_form`, `product_after_details`                                 | `[product_id]`                                                                                                           |
  | `cart_before`, `cart_after_totals`, `cart_after`                                                     | `[]`                                                                                                                     |
  | `checkout_before_details`, `checkout_after_details`, `checkout_after_billing`, `checkout_after_shipping`, `checkout_before_place_order` | `[]`                                                                                                                     |
  | `account_after`                                                                                      | `[section, customer]`: the section shown (`orders`, `order`, `downloads`, `addresses`, `emails`, `wishlist`, `assistants`, `tax-exemptions`; null for a visitor) and the customer viewing, `{ id, email, first_name, last_name }` |
  | `receipt_after`                                                                                      | `[order_number]`                                                                                                         |

- **Extensions add to pages; they do not replace them.** An extension adds to the shop's pages through slots and
  blocks only: it does not replace the shop's templates, and it adds nothing to their data. A theme still
  overrides the shop's templates by file name, and they can print the fields extensions keep on a record
  (`ext.<extension>.product.<field>`, §11).

- **No code in the shop's pages.** An extension's HTML in the shop's pages runs nothing: no script, no
  stylesheet, no handler (design 83). It is styled by the theme, WordPress's block classes (`has-text-align-center`,
  `wp-block-button__link`) and the style attributes the cleaning allows. An extension with code or a design of its
  own shows it in a frame of its own, below.

- **In a frame of its own.** A slot, a `page` or a block that names files of its own under `assets` (scripts and
  stylesheets, with `assets: serve`) shows in a sandboxed frame instead of in the page:

  ```ocs
  slot "product_after_details" { template: "wrap.html", assets: ["wrap.js", "wrap.css"] } fn(context) {
    return { papers: ["Blue", "Gold"] }
  }
  ```

  It is an admin screen's frame (§9): its scripts run in a worker with a `document` that begins as the template, any
  CSS goes, and forms, `<canvas>` and `<dialog>` are drawn. Its template is not cleaned as below. It starts when the
  shopper comes near it, and is as tall as what it shows. `orillacart` there has:

  | Call | Does |
  | --- | --- |
  | `api(method, path, body?)` | calls the extension's own routes as the shopper, visitor or customer |
  | `cart.add({ product_id, quantity, option_ids, bundle_choices })` | puts a product in the cart as the shop's button does, at the shop's price: `{ ok: true, items }`, or `{ ok: false, message, violations }` |
  | `cart.open()` | asks the theme to open its cart drawer; `false` when it has none |
  | `navigate(url)` | opens a page of the site; for another site, an email address or a telephone number the shop shows the address and asks first; the admin and the login page are refused |
  | `copy(text)`, `save(name, content)` | as in an admin screen |
  | `keep(name, value)`, `kept(name)` | a small value kept in the shopper's browser, and read again (below) |
  | `frames.tell(data)` | tells the extension's other frames on the page; answers how many heard |
  | `notice(text, tone)` | a line above the frame that begins with the extension's name |
  | `page` | `{ product, category }`: the id of the product or the category the page shows, else null |
  | `measure(element)`, `canvas(element)` | as in an admin screen |

  - **It looks as the page around it does.** The theme's styles, colours and fonts are in the frame: a plain
    `<button>`, link or heading is the theme's, and WordPress's block classes work. Your stylesheet comes last and
    may use `--oc-theme-text`, `-background`, `-link`, `-heading`, `-button`, `-button-text`, `-button-radius`,
    `-font`, `-heading-font`, `-heading-weight`, `-size` and `-line`; they follow the page when it turns dark.
    `theme: false` beside `assets` leaves the theme out.
  - **Other sites: maps, videos, calendars.** Write them as on any page: `<iframe>` for another site's player or map,
    `<img>`, `<video>` and `<audio>` for its files. Name each host under `needs`, and the manager grants it by name:

    ```ocs
    extension "tour" { name: "Tour", needs: { assets: serve, embed: ["www.youtube-nocookie.com", "tile.example.org"] } }
    ```

    ```html
    <iframe src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ" title="A walk round the shop" width="560" height="315"></iframe>
    ```

    Only `https:` and only those hosts load, each exactly as named (`example.org` is not `www.example.org`). The shop's
    page draws the `<iframe>` over the place yours takes, so size and place it with CSS as usual; it takes `src`,
    `title`, `width` and `height`, at most 20 show at once, your own dialog or menu shows under it, and your script
    cannot reach into it. The browser keeps it on those hosts: a page that sends the frame on to another site shows nothing
    there, so name that host too where a player needs it. It sends no form and opens no window; for a site that must, as a
    booking or a sign-in, name it under `embed_forms: ["book.example"]` as well, with every host it sends its visitor on to. The other site learns the visitor's network address when it loads: to ask first, show a
    button and add the `<iframe>` when it is clicked. A map script that loads more scripts as it
    runs (Google's) does not work: use the map's `<iframe>`, or Leaflet with tiles of a site under `embed`. In an admin screen it
    works the same; in a block's settings (`editor`) only pictures and films do.
  - **When plain HTML is enough**, use it: it is there with the page, search engines read it, and it shows in
    the account and on a receipt. A frame is for what must answer at once, be drawn, or look its own way. Lesson 19 of
    [the book](../../../docs/book/learn/19-a-frame-of-its-own.md) builds one from start to end.
  - **The keyboard stays with the shopper.** While they are not in the frame, `focus()`, `select()`, a submit and the
    like focus nothing, and `showModal()` shows the dialog as `show()` does: what they type elsewhere goes on where they
    type it. After a click in the frame they work as on any page.
  - **The page stays where the shopper reads.** Without a click or a key in the frame in the last five seconds,
    `scrollIntoView()` turns only the boxes in the frame (a carousel goes on by itself), `focus()` scrolls nothing, and
    `reportValidity()` only checks. A finger that scrolls past the frame is no click.
  - `cart.add`, `cart.open`, `navigate`, `copy` and `save` work only within five seconds of a click or a key **in the frame**. A route of
    your own that changes the cart (`needs: { cart: change }`, below) needs none: a gift added when the cart reaches an
    amount is put there by itself, and the owner is told so when they enable the extension.
  - **It asks for no password and no card**: a field with `type="password"`, or an `autocomplete` that names a password, a
    code or a card, is not drawn so on the shop's pages. In an admin screen it is.
  - **On the checkout** a frame shows with `needs: { checkout: show }`, which the manager grants: in the slots
    `checkout_before_details`, `checkout_after_details`, `checkout_after_billing` and `checkout_after_shipping`, or in a
    block (`beside: { "checkout-items": "after" }`). It shows no other
    site there and leads to none, `cart.add` needs `cart: change` too, and it never stands next to the payment or the order button: the
    check refuses it, and one the owner moved there is taken out, with a line in the console.
  - **Changing the cart.** A route the frame calls with `api()` changes the shopper's cart with `needs: { cart: change }`:

    ```ocs
    extension "wrap" { name: "Gift wrap", needs: { assets: serve, checkout: show, cart: change } }
    route POST "/wrap" { who: public } fn(request) {
      return { items: shop.cart.add({ product_id: settings.paper, quantity: 1 }).items }
    }
    ```

    `shop.cart` has `show()`, `add({ … })`, `change(line_id, quantity)` and `remove(line_id)`, at the shop's prices and
    under its rules; a refusal has the words for the shopper. It works only in a route that is no `GET`, called from the
    shop's page: elsewhere there is no shopper. `show()` also works in a `slot` of the cart or the checkout, to say
    something about what is in the cart. **The page follows by itself**: the cart, the checkout's summary and the
    small cart are drawn anew, what the shopper typed stays, and your frame is not started again. In a `test` it is a
    cart of the test's own.
  - `window.addEventListener('orillacart:cart-changed', …)` in the frame hears that the cart changed, whoever did it.
  - **Two frames of one extension** on a page talk to each other: `orillacart.frames.tell({ size: 'L' })` in one is
    `window.addEventListener('orillacart:told', (event) => use(event.data))` in the others. The data is what JSON holds, at
    most 20,000 characters, 50 times a second. A frame starts when the shopper comes near it, so it misses what was told
    before: let it ask, and the others answer. No other extension's frame hears it.
  - **Keeping a value in the shopper's browser** needs `needs: { browser: keep }`: `await orillacart.keep('size', 'L')` answers
    whether it is kept, `await orillacart.kept('size')` gives it back on the next page or visit, or null, and `keep('size', null)`
    forgets it. An extension has 10 names and 4,000 characters in all, of what JSON holds. The owner chooses for the whole
    shop: never, once the visitor agreed to preferences in a cookie notice (through WordPress's Consent API), or always.
    On the checkout nothing is kept or read. So write a script that works when `kept` answers null, and keep nothing
    secret or about the person: whoever uses the browser next has it.
  - **Keeping the frame's place.** Beside `assets`, `height: 320` is the pixels the frame takes until it says how tall it is, so
    the page does not jump. `meanwhile: "wrap-plain.html"` is a template of plain HTML that stands there until the frame's
    scripts ran. It gets the same data, is cleaned as any HTML of the page (below), and is what search engines and visitors
    without scripts see.
  - **In the block editor** a block is drawn in its frame as shoppers will see it, with its scripts, and does nothing: what it
    asks for is refused, as in a preview (§16).
  - **Reading the cart**: `await orillacart.cart.show()` answers what `shop.cart.show()` does, without a route, with
    `needs: { cart: read }` (or `cart: change`): `{ items, subtotal, currency, orderable, lines }`. What the shopper wrote on
    an item is not in it.
  - **What the shopper chose** on a product's page is `orillacart.page.choice`: `{ product_id, variation_id, option_ids,
    bundle_choices, quantity }`, as `cart.add` takes them. `variation_id` is null until every choice is made, and `choice` is null
    where the page has no form for the product. It is known once the frame started: read it when
    `window.addEventListener('orillacart:choice-changed', …)` calls. Each connection receives the current choice once,
    then only changes to this product's choice. The product's own form takes precedence over a card. If the page is
    redrawn and neither remains, the frame receives `null`.
  - **No other frame shows where a shopper pays or signs in**: the account, a receipt, the page that pays an order later,
    a page the owner put one of those blocks on, or an email. The check refuses `assets` on their slots; a block or a
    page placed there shows nothing.
  - A route the frame calls is open to anyone who writes the request: check what it is sent, as for any public route.
  - The page's script fetches the frame's scripts as the shopper comes near it, and the browser keeps them for the
    next page. Each is held to a hash the page carries, so a plugin or a CDN that rewrites scripts (a minifier) must
    leave `uploads/orillacart/extensions/` alone, or the frame says "This part of the page could not be loaded." So it
    does on a page a cache kept from before you changed the extension: empty the page cache after a new version. Where
    the uploads are on another host than the site, the scripts come inside each page instead: keep a bundle small there.
  - A theme with a cart drawer listens on the document for `orillacart:open-mini-cart`, opens it and calls
    `event.preventDefault()`.

- **What a template may print.** What an extension's template prints in a page or an email is cleaned as it prints
  it, whatever put it together. The cleaning keeps what is known to show something and takes out everything else, however
  harmless it looks: a list of what is dangerous always misses something a browser or another script on the page
  reads as an instruction.
  - **Elements**: text, headings, lists, tables, links, images, pictures, audio and video, details, and fields
    (`input`, `select`, `textarea`, `button`, `label`); `<svg>` with the elements of a picture that only draws.
    A `<script>` stays only as data (`application/json`, `application/ld+json`). Taken out with what they hold:
    other scripts, styles, frames, objects and embeds, `<template>`, `<noscript>`, `<title>`, MathML and
    `<foreignObject>`. Any other element goes and what it holds stays: a `<form>` (the page's own forms are the
    shop's), `<base>`, `<meta>`, `<link>`, `<dialog>`.
  - **Where an element may stand**: an `<li>` in a `<ul>`, `<ol>` or `<menu>`; `<dt>` and `<dd>` in a `<dl>`; only
    options in a `<select>`; no link, button or heading inside another. Elsewhere the tag goes and what it holds
    stays: a browser would close the page's own list or link with it. `html.clean()` and `view()` may give a bare
    `<li>` for a list in your template.
  - **Attributes**: `id`, `class`, `title`, `lang`, `dir`, `hidden`, `role`, `tabindex`, `style`, `aria-…`,
    microdata (`itemprop`, `itemscope`, `itemtype`), and each element's own (`href`, `src`, `alt`, a field's
    `name` and `value`…). Not `on…`, `form`, `formaction`, `ping`, `srcdoc`, `popover` or anything else unknown.
  - **Data attributes**: only the extension's own, `data-x-<id>` and `data-x-<id>-…`. Others are not data to
    every script: `data-wp-…` are WordPress's Interactivity directives, which can set a frame's contents, and
    another library on the theme may read its own.
  - **Buttons** press nothing of the shop's: each is written with `type="button"`, and an `<input>` is any kind but
    `submit`, `image` and `reset`. A slot in the checkout stands in the shop's form, where a button of another kind
    would place the order.
  - **Ids and field names** are the extension's own too: `x-<id>` or `x-<id>-…` (`id="x-loyalty-total"`,
    `name="x-loyalty-note"`), and so is what a label is `for`. WordPress and the shop find things by id, and a field inside the shop's checkout
    form is sent with it.
  - **Data scripts** are written anew: their JSON re-encoded (what is not JSON goes), so no shortcode the page's
    content would run hides in them.
  - **CSS**: no `<style>` element and no stylesheet. A `style` attribute keeps only the declarations that set how
    its own element looks: colours, fonts, text, spacing (no negative margin), borders, sizes, `display`, flex and
    grid, custom properties (`--accent`), with values of plain words, numbers and the colour, size and gradient
    functions. Not `position`, offsets, `z-index`, `transform`, `url()` or anything else that places a box over
    the page or loads from elsewhere: on the checkout, a selector on a field's value with a `url()` reads what the
    shopper types, and a box over the page is a fake form. Inside an `<svg>` it may also say how a part is painted
    (`stop-color`, `clip-path`, `filter`…), with `url(#id)` for another part of the picture.
  - **Its own space**: a slot, an extension page and a block print inside a box of the shop's,
    `<div class="orillacart-extension" data-orillacart-extension="<id>">`, which paints nothing outside itself
    (`contain: paint`). Size the content to the space it takes.
  - **Addresses** (`href`, `src`, `srcset`, `poster`, `cite`): a path, a query, a fragment, `http:`, `https:`,
    `mailto:` or `tel:`; a picture may be `data:image/png`, `gif`, `jpeg`, `webp` or `avif`. A `target` is
    `_blank` or `_self`. What a browser loads or goes to (`href`, `src`, `srcset`, `poster`) is of the shop's own site,
    or of a host under `needs: { embed: ["tiles.example.org"] }` the manager agreed to; any other is left out, and the
    check of the files says so. A picture of another site tells it who looks, and its address can carry what the
    extension knows of them. It is the same in a page, an email the extension sends and its parts of the shop's emails.
  - **Comments**: only a block's (`<!-- wp:… -->`, in a pattern), written anew.
  - **Structure**: the piece is read as a browser builds it and written anew, every value escaped again; it
    closes what it opens and closes nothing it did not open, so a slot's `</form>` cannot end the checkout's
    form. A piece that ends inside a tag or a comment, or that a browser builds in ways the reading cannot follow
    (loose text inside a table, misnested `<b><p></b>`), is escaped whole, as text.

  The check says, before it is shown, what a template's own text holds that is taken out: a script or a style
  sheet, an `on…` attribute, a `javascript:` link, an element or an attribute not allowed, a data attribute, id
  or field name that is not the extension's, a style declaration not allowed. A product or site block's HTML, and
  an extension's email, is cleaned as a post's (WordPress's own list) and then as a template's.

- **Files of its own.** A file under `assets/` in the package (`.js`, `.css` or `.svg`; its name is letters,
  digits, `-` and `_`, then only `.min` or numbers: `portal.js`, `portal.min.js`, `lib-3.7.1.min.js`) is served by
  the web server with `assets: serve` under `needs`, for the extension's frames: the scripts and styles a slot, a
  page, a block or an admin screen names, a block editor's script. Nothing of them is printed into the shop's own pages. An SVG is served as it
  was checked: read as UTF-8 (a file in another encoding is not served, since a browser and the check could read
  it differently), written anew, with any attribute not known to draw (`on…`, a reference that is not to a part of
  the picture itself, a drawing program's own) left out; one that holds an element that does more than draw (a
  `<script>`, `<style>`, `<a>`, `<foreignObject>`, an animation) is not served. Plain JavaScript and CSS, as the
  package has them: a bundle built elsewhere is a file like any other.

  The file is written under the site's uploads when the extension is enabled, with a name that carries a hash of
  its content, so a change is a new URL; it is sent with `Cache-Control: no-cache`, so a browser asks again on each
  use (a 304 while the file is there) and a file taken down is not kept in use.

  The folder (`uploads/orillacart/extensions/`) carries an `.htaccess` that lets Apache serve only the files the
  shop writes, with `X-Content-Type-Options: nosniff` and, for an SVG, a policy that runs no script and loads nothing, and runs no
  PHP there. nginx reads no `.htaccess`, nor does Apache with `AllowOverride None`: Tools → Site Health
  ("Extension files on the web") probes the folder over HTTP and, when the server serves any file there or sends
  the files without their headers (Apache without `mod_headers`), shows the nginx rule that does the same:

  ```nginx
  location ^~ /wp-content/uploads/orillacart/extensions/ {
      location ~ "^/wp\-content/uploads/orillacart/extensions/[a-z0-9_]+/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(\.(min|[0-9]+))*-[0-9a-f]{12}\.(js|css)\z" {
          allow all;
          add_header X-Content-Type-Options "nosniff" always;
          add_header Cache-Control "no-cache" always;
      }
      location ~ "^/wp\-content/uploads/orillacart/extensions/[a-z0-9_]+/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(\.(min|[0-9]+))*-[0-9a-f]{12}\.svg\z" {
          allow all;
          add_header X-Content-Type-Options "nosniff" always;
          add_header Cache-Control "no-cache" always;
          add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'" always;
      }
      deny all;
  }
  ```

  The paths follow the site's uploads folder; the one Site Health shows is the site's own.

  What is in the folder follows what runs: enabling an extension writes all the files it may serve and removes the
  rest, so a file the new version dropped is not served from its old address; switching it off or uninstalling it
  takes its files down. Pages only read what is there. Switching the plugin on or updating it
  writes every extension's files again; switching it off removes them. What the shop could not change (PHP may not
  write to a file or folder there) is said when you enable or disable, and named in Site Health, which makes the
  folder right again each time it looks. A CDN or caching proxy in front of the site keeps its own copies: purge
  `uploads/orillacart/extensions/` there when you switch an extension off, or let it keep them only as
  `Cache-Control` says.

## 11. Objects and fields

```
object "ticket" {
  fields: {
    subject:  text { longest: 120, required: true },
    body:     text,
    priority: number { default: 1 },
    state:    choice { of: ["open", "closed"], default: "open" },
    due:      date,
    tags:     list,
    order:    order,
    customer: customer,
  }
  index: [state, priority, due]
}

fields on product  { lead_time: number, note: text }
fields on order    { courier_ref: text }
fields on customer { tier: choice { of: ["bronze", "silver", "gold"] } }

fn open(subject, order) {
  return objects.ticket.create({ subject: subject, order: order, due: time.add(time.today(), "3 days") })
}
fn overdue() {
  return objects.ticket.query({ where: { state: "open", "due <": time.today() }, order_by: "due", limit: 100 })
}
fn next_page(after) { return objects.ticket.page({ where: { state: "open" }, order_by: "due", limit: 50, after: after }) }
fn close(id) { return objects.ticket.update(id, { state: "closed" }) }
fn close_all_of(order) { return objects.ticket.update_where({ order: order, state: "open" }, { state: "closed" }) }
fn lead(product_id, days) { fields.set("product", product_id, "lead_time", days) }
```

An `object` declares a kind of record of the extension's own. Field kinds: `text` (option `longest`, 2000 by
default), `number`, `money`, `boolean`, `date` (`"2026-12-01"`), `datetime`, `choice` (with `of`), `list`,
`map`, and the references `product`, `order`, `customer` and `object` (another kind of the extension's). Each
takes `required` and `default`. A record always has `id`, `created_at` and `updated_at`, given in the shop's
timezone. A `date` is a day; a `datetime` is a moment, and one written without a zone (`"2026-12-01 09:00"`) is in
the shop's timezone. A `datetime`, `created_at` and `updated_at` compare as moments whatever zone they are written
in: `{ "created_at >": "2026-12-01T09:00:00+02:00" }` is the same filter as with `07:00:00Z`.

`objects.<type>.create(data)` answers the record with its id; `find(id)`, `update(id, data)` and `delete(id)` do
what they say; `count({ where })` counts. `query({ where, order_by, limit, after })` gives a list of records and
`page(…)` the same as `{ records, next, has_more }`. They filter on the fields in `index`, the reference fields
(always indexed), `id`, `created_at` and `updated_at`; a filter on anything else is refused, since it would scan,
and so is a key the query does not take. A `where` key is a field name, or a field name, a space and one of
`= != < <= > >= in` and `not in`: `{ "priority >=": 5 }`, `{ "state in": ["open", "waiting"] }` (a list of at
most 100). `{ due: null }` finds the records with no due date and `{ "due !=": null }` those with one; null
compares with nothing else. `order_by` is an indexed field, `id`, `created_at` or `updated_at`, with a leading `-`
for descending; records with no value come first, or last when descending. `limit` is 1 to 200, 50 by default. The next page starts at
`after: page.next`, the `next` of the page before, which holds where it ended in any order; in the order of ids,
the last id seen does as well.

`upsert(field, data)` updates the record whose indexed `field` has `data`'s value, or creates one: for a record
kept per outside id (`objects.sync.upsert("remote_id", { remote_id: 7, … })`); two runs at once make one.
`increment(id, field, by?)` adds to a number field under a lock, so two runs counting at once both count; it
answers the record. `update_where(where, data)` and `delete_where(where)`, with `where` as a query has it, change or delete up to 200
records a query finds and answer how many; more is done a page at a time. The `where` names something (for
every record, `{ "id >": 0 }`), and each 25 records changed count as a query of the run's 50.

A reference field holds the id. A record whose reference field names a customer is erased with them under a
personal data request, whichever field it is, and a record goes with an order deleted for good.

**What an erasure reaches.** When a person is erased, the shop forgets the extension's records that refer to the
customer or to their orders, and its fields on them. It looks for nobody in texts: whatever else the extension keeps of
the person, in a record without such a reference, in a waiting job or at a service outside, is the extension's own to
forget, in `on person_erased` (below). So keep a person's data in a record with a `customer` or `order` reference, and
not in a setting, and pass the id, not the email: a job's payload holds `{ customer: 12 }` and the job looks the customer
up, and finds none once they are erased. What the shop writes down of runs in the extensions' own words, the run log's
messages, the debugger's recordings and what `cache.set` keeps, is emptied at every erasure, for every extension. A `money` field
keeps its currency; a `list` or `map` is at most 64 KB as JSON, and a `map` may be empty (`{}`). A `boolean`
takes true or false, a number (0 is false) or what a form sends as text: `"1"`, `"true"`, `"yes"`, `"on"` are
true, `"0"`, `"false"`, `"no"`, `"off"` and an empty text false, and any other text is an error. A text indexed
past 150 characters is found by its whole value but sorts by its first 150. The id must be the shop's:
a product or order it has, a customer who is one of its customers (not its staff, not another site's user);
another is refused with which (`There is no customer 2 in this shop`).

`fields on product|order|customer` adds fields to the shop's own records. `fields.get(kind, id, field)`,
`fields.set(kind, id, field, value)` (null clears) and `fields.of(kind, id)` read and write them; `kind` is
`"product"`, `"order"` or `"customer"` and `id` the product's id, the order's number or the customer's id. On
the order they are also in `order.fields` for templates and columns. A value is written only on a record the shop
has: `fields.set("customer", 999999, …)` is refused as a record's reference is.

The shop shows and uses the fields without a line of script for it:

- **The screens.** The product editor, the order and the customer screen have an "Extensions" section with one
  block per extension, built from the declaration: a `text` is an input, a `choice` a select, a `boolean` a
  checkbox, a `date` a date picker, a `list` one item per line, a `map` JSON. A field's options name it:
  `lead_time: number { label: "Lead time", help: "Days to make it", required: true }`. One saying `readonly:
  true` is shown but written by the scripts only: the screen, the REST API and a products file refuse to change it. Each block has its own Save; what is saved is checked as
  `fields.set` checks it.
- **The REST views.** `GET /products/{id}`, `/orders/{id}` and `/customers/{id}` carry the fields under
  `extensions.<extension>`, every declared field with its default where nothing is set. `GET
  /record-fields/products|orders|customers` lists what is declared; `PUT /products/{id}/extensions/<extension>`
  (and the same under orders and customers) saves `{ fields: { lead_time: 3 } }`. The assistant has the latter
  as the tool `save_record_fields`.
- **Templates.** Under `ext.<extension>.product` on the product page (`ext.lead_times.product.lead_time`),
  `ext.<extension>.order` in an order's emails and invoice, `ext.<extension>.customer` where a customer is shown.
- **Exports and imports.** A field on a product or an order is a column of the export, `x_<extension>_<field>`
  (ending in a few letters of its own where that would be longer than 40 or the extension's id has an underscore),
  named by its label, chosen on the export screen as any other; a product's column imports too, an empty cell
  clearing the field and `yes`/`no` for a boolean. `column: false` leaves a field out of the files.
- **Search facets.** A product field saying `filter: true` goes into the search index as if it were an attribute
  named by its label: a search filter picks "Material" as it picks "Size", on either engine, and shoppers filter
  the catalogue by it. A `list` gives one value per item, a `boolean` yes or no.

- **Other add-ons.** A field saying `shared: true` may be read by the shop's other add-ons, such as to group customers by it or
  to put it in a report: `skin_type: choice { of: ["dry", "oily"], label: "Skin type", shared: true }`. Not a `list`, a `map`
  or a record. Without it a field is the extension's, the shop's screens' and its templates' alone. Each time one gets another
  value, `on record_fields_changed` tells of it, whoever changed it: a script, or staff on the record's screen.

The records and field values are the extension's: uninstalling asks for an export first and then deletes them.
A field's value goes with the order or product it is on when that is deleted for good.
`GET /addons/extensions/<id>/data` exports them at any time.

**What the extension keeps of people.** Every extension says it, with `on person_erased`, and is not enabled without it. One
that keeps nothing beyond its references and fields says `on person_erased nothing`: it needs no permission for that, and is
not asked. One that keeps more takes the event, forgets the person and returns `true`, also when it had nothing of theirs. It
also gives what it keeps when the person asks for it, with
`personal_data`. Both need `customers: read`:

```
# Who called, under a key made of their email: only this extension knows whose it is.
object "caller" { fields: { key: text, phone: text }, index: [key] }
fn key_of(email) { return email|lower|replace({ "@": " at " }) }

job "ring" fn(payload) { log.info("Time to call " ~ payload.who) }

# The shop erased a person: forget what is kept of them here, and tell the service they were sent to.
on person_erased fn(event) {
  let gone = http.delete("https://crm.example.com/contacts", { query: { email: event.person } })
  if gone.status >= 500 { fail unavailable("The CRM did not answer") }
  for c in objects.caller.query({ where: { key: key_of(event.person) } }) { objects.caller.delete(c.id) }
  jobs.forget("ring", { who: event.person })
  return true
}

# For the export of a person's data: what is kept of them, a map a record.
personal_data fn(person) {
  return objects.caller.query({ where: { key: key_of(person.email) } })|map(fn(c) { return { phone: c.phone } })
}
```

`on person_erased` runs before the shop erases anything of its own, for a privacy request and for an account about to be
deleted, with `event.person` the email and `event.arguments` `[email, customer id or null]`. It is told of the person a
request names, not of the email on each of their orders, which may be somebody else's. Every extension is asked in turn, in a
run of its own, which may call a service. **The shop erases its part only once each has answered `true`.**
`false`, a handler that ends without an answer, and any failure, `fail unavailable(…)` too, leave the person at the shop: whoever asked reads which extension
it was, an account is not deleted, and for a privacy request the shop asks everybody again by itself, over several days. So
the handler may run more than once for one person: it forgets what is there and passes over what is gone.
`jobs.forget(name, values)` takes back the jobs of that name whose payload has these values, waiting and failed ones. The
email shows as dots in the run's own log.
An answer written out as anything but `true` or `false`, and a handler that never returns one, are found before the extension is
enabled.
`personal_data` answers a list of maps, at most 200, each shown in the export under the extension's name, or `[]` for none. An
export is whole or it is not made: any other answer, more records or a failure stop it, and the message names the extension.

**Switched off, it holds erasures up.** Code that is off never runs, so while an extension that takes the event is disabled,
the shop refuses to erase anybody, to export anybody's data and to delete an account, and names the extension. Enable it, or
uninstall it with its records. What counts is the files it last ran with, so an edit of a disabled extension changes nothing.
One enabled before this was asked, whose files do not say what it keeps, does not start and holds erasures up in the same
way, until you add `on person_erased` and enable it with the new files.

## 12. Background work

```
on order_placed fn(event) {
  let order = shop.orders.find(event.order)
  if order.total > money("500") { jobs.push("review", { order: order.number }) }
}

job "review" fn(payload) {
  shop.orders.mark(payload.order, "needs_review")
}

object "ticket" { fields: { subject: text, state: choice { of: ["open", "closed"] }, due: date, tags: list }, index: [state, due] }

every "daily" fn() {
  for ticket in objects.ticket.query({ where: { state: "open", "due <": time.today() }, limit: 200 }) {
    objects.ticket.update(ticket.id, { tags: (ticket.tags ?? [])|merge(["overdue"]) })
  }
}
```

- `on <event> fn(event)` runs after one of the shop's events, as a job in the shop's `addons` lane, never in the
  request that caused it. `event` has `event` (the name), `arguments` (the hook's arguments, in this order) and
  the first argument under a guessable name: `order` for `order_*`, `product` for `product_*` and `stock_*`,
  `cart` for `cart_*`, `customer` for `customer_*`, and `order` for the shipments', returns', invoices' and credit
  notes' events and `agent_checkout_completed`. The events and their arguments:

  | Event                                                            | `event.arguments`                                                                                                    |
  | ---------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
  | `order_placed`, `order_paid`, `order_changed`, `order_deleted`   | `[order_number]`                                                                                                     |
  | `order_status_changed`                                           | `[order_number, new_status, previous_status]`                                                                        |
  | `order_refunded`                                                 | `[order_number, amount, in_full]`: the amount as decimal text, and whether the order is now refunded in full         |
  | `order_note_added`                                               | `[order_number, note, for_customer]`                                                                                 |
  | `order_needs_attention`                                          | `[order_number, reason]`                                                                                             |
  | `agent_checkout_completed`                                       | `[order_number, platform]`: a buyer placed the order an AI agent prepared; the platform as in the order's `source` |
  | `order_ready_for_pickup`                                         | `[order_number]`: the customer can come and collect it; again each time the shop says so                             |
  | `shipment_booked`                                                | `[order_number, shipment_id, carrier, number]`: a courier booked it, or the shop sent it itself                      |
  | `shipment_delivered`                                             | `[order_number, shipment_id]`: the order may have others on their way                                                |
  | `return_status_changed`                                          | `[order_number, return_id, status, items]`: `requested` (a withdrawal too), `approved`, `refused`, `received` or `refunded`; the items as `[{ line, quantity }]`, the line its place in the order's `lines`, from 0 |
  | `invoice_issued`, `credit_note_issued`                           | `[order_number, document_number]`: never for a test order                                                            |
  | `customer_registered`, `customer_deleted`                        | `[customer_id]`: a deletion may come twice                                                                           |
  | `record_fields_changed`                                          | `[record, id, add_on, fields]`: fields saying `shared: true` have another value; the record is `"customer"`, `"order"` or `"product"`, and its id is also `event.customer`, `event.order` or `event.product` |
  | `newsletter_changed`                                             | `[sign_up_id, subscribed]`: they confirmed their sign-up, or left; `event.subscriber` is the id                      |
  | `product_changed`                                                | `[product_id]`                                                                                                       |
  | `stock_changed`                                                  | `[item, before, after]`: the item as `"product:12"` or `"variation:34"`, how many could be sold before and after (null: stock did not limit it) |
  | `cart_item_added`                                                | `[product_id, variation_id, quantity_added, customer_id]` (null for no variation, or a guest)                         |
  | `cart_item_changed`                                              | `[product_id, variation_id, new_quantity, previous_quantity, customer_id]`                                           |
  | `cart_item_removed`                                              | `[product_id, variation_id, quantity, customer_id]`                                                                  |
  | `catalog_items_removed`                                          | `[product_ids, variation_ids, option_ids]`                                                                           |
  | `price_rules_changed`                                            | `[scopes]`: before and after the change, each `{ groups, products, categories, brands }` (empty lists for all)       |
  | `tax_rates_changed`                                              | `[tax_group_id]`                                                                                                     |
  | `settings_changed`                                               | `[settings_now, settings_before]`                                                                                    |

  A plugin on the shop may declare events of its own, heard as `on addon_<its name>`: `on addon_bookings_appointment_made
  fn(event)`. `event` then has each value under the name the plugin gave it (`event.appointment`), and all in order in
  `event.arguments`. The reference lists those of this shop under `addon_events`. While the plugin is switched off the
  handler never runs, and nothing else changes; so check the name, since a misspelt one is no finding.

  An extension declares events of its own, and tells of each when it happens:

  ```
  event "points_reached" { says: "A customer has 100 points", values: { customer: customer, points: number } }

  on order_paid fn(event) {
    let order = shop.orders.find(event.order)
    if order.customer_id == null { return }
    let points = fields.increment("customer", order.customer_id, "points", 10)
    if points == 100 { events.announce("points_reached", { customer: order.customer_id, points: points }) }
  }
  ```

  `says` is what the owner reads where they pick it, such as to start something of a marketing add-on's with it; it is among
  the extension's words to translate. `values` are what it gives, each a name and its kind: `customer`, `order` or `product`
  (its id or number), `number`, `text` (up to 1000 characters) or `boolean`; one left out is null. Every add-on and
  extension of the shop may hear it, whatever it may read: give ids, never a name or an email. Another extension hears it as
  `on addon_x_<extension>_points_reached`. It is heard once what the run saved is kept, in the background; a run announces
  up to 100 with its jobs, and an extension 10 000 an hour. A test tells nobody and lists it among its `effects`.

  The reference (`GET /addons/extensions/script-reference`, the assistant's `extensions_reference` resource) carries the same under
  `events` and `slots`, what each handler receives and answers under `handlers`, and `permissions`, `kinds`,
  `limits`, `template_sandbox` and the shop's `templates` with what each gets; this guide is `GET /addons/extensions/script-guide`
  and the `extensions_guide` resource, and the shop's REST API the `rest_api` resource.
- `job "<name>" fn(payload)` runs when the extension calls `jobs.push("<name>", payload, options?)`. `options` is
  `{ at, key }`, or the `at` alone: a moment in the shop's timezone (`"2026-12-24 09:00"`) or `"30 minutes"` from
  now, within 90 days (for later, a job that pushes the next). A `key` makes it one of a kind: a second push of the same name and key while the first waits is the first
  (`jobs.push("sync", { id: 7 }, { key: "product-7" })`). `jobs.push` answers the job's id, and
  `jobs.cancel(id)` takes back one that has not started (true when it did). The payload is kept as JSON, at most
  64 KB, money as money in its currency. A run pushes at most 100 jobs, and an extension 10 000 an hour; past
  that the push is an error. A job that fails `unavailable` is retried; an error counts. A queued job, an event's
  handler or a schedule's turn names its handler by what it declares, so after an update it runs the handler of
  the same declaration in the new files; one the update took away fails, and says so, rather than run another.
- `every "hourly|twicedaily|daily|weekly" fn()` runs on the shop's schedule, once per period, by whichever
  worker comes first.

Handlers in the background get the same budgets. Long work is split: a schedule that pushes one job per record
beats one handler that walks them all.

## 13. Calling out

```
fn fetch_rate(settings) {
  let answer = http.get("https://api.rates.example/v1/today", {
    headers: { Authorization: "Bearer " ~ settings.api_key, Accept: "application/json" },
    timeout: 3,
  })
  if answer.status != 200 { fail unavailable("Rates answered " ~ answer.status) }
  return money(str(answer.json.eur))
}
```

`http.get|post|put|patch|delete(url, options)` calls a host the extension declared under `needs.http` and the
manager granted, over HTTPS only. A host is declared by its name (`"api.example.com"`): no `https://`, port, path,
number or `*`, so what the manager agrees to is the hosts it reads. Options: `json` (a value sent as JSON), `body` (text), `form` (a map sent as a
form), `headers`, `timeout` (seconds, at most 5), `query`; an option it does not know is an error that lists
them, and so is one of the wrong kind (`headers` or `form` that is no map, a `body` that is no text) or more than one of `json`, `form` and `body`. `json` and `form` say their content type unless `headers` gives one, in any case. The answer is `{ status, headers, body, json, truncated }`, with
`json` the parsed body when it is JSON (`{}` an empty map), the body cut at 1 MB and `truncated` true when it was
(then there is no `json`). What the answer holds counts against the run's bytes. A header name or value with a line
break is an error, and so is a header that says how the request travels (`Host`, `Content-Length`, `Connection`,
`Transfer-Encoding`, `Proxy-…`): the shop writes those from the address and the body. A host that does not answer is an `unavailable`
failure. Five HTTP calls per run. The call goes only to a public address: a host that resolves to the server
itself, a private network or a cloud's metadata address is refused, and redirects are not followed (a 3xx comes
back as the answer; follow its `location` with another call, to a host also declared). `localhost`, `*.test` and
`*.local` over plain http work only on a site in development (`WP_ENVIRONMENT_TYPE` local or development).

`json.parse(text)` and `json.text(value)` convert; `time.now()`, `time.today()`, `time.parse(text)`,
`time.add(moment, "2 hours")`, `time.diff(from, to)` and `time.format(moment, "d.m.Y")` work in the shop's
timezone and write moments as ISO 8601 text. `time.parse` refuses an empty text, one over 200 characters and a
date that is not one (`"2026-02-30"`); a text without a zone is in the shop's timezone; what a text leaves to the present (`"tomorrow"`, `"12:30"`, `"+1 week"`) is counted from the
shop's clock, as `time.now()` reads it, and `time.add(moment, "1 month")` from the 31st of January is the 28th of February, never
March.

**Keeping things for a while.** `cache.set(key, value, seconds)` keeps a value for the extension (64 KB at most as
JSON, 30 days at most), `cache.get(key)` reads it (null when gone), `cache.forget(key)` drops it and
`cache.remember(key, seconds, fn() { … })` gives the kept value or keeps what the closure makes (and answers it
as it is kept, so the first run reads what every later one will): a provider's access token, a rate table for an hour. Each extension has its own keys; uninstalling forgets them. An extension keeps at most 1000 values and 8 MB at a time; past that a new one takes the place of those that end soonest, so a value may be gone before its time: keep nothing here that cannot be made again (that is what `objects` are for), and keep under keys that repeat (a postcode, a product id), not one per request.

**Another service's data on a page.** Do not ask the service while a shopper waits: a slow one slows the page, a run
has five calls, an extension 500 an hour, and one visitor a fifth of those. Ask on a schedule, keep what you need as objects, and let the view read
those:

```
extension "ratings" { name: "Ratings", needs: { http: ["api.ratings.example"] } }
on person_erased nothing
object "rating" { fields: { product: number, stars: text }, index: [product] }

every "hourly" fn() {
  let answer = http.get("https://api.ratings.example/v1/ratings")
  if answer.status != 200 { fail unavailable("Ratings answered " ~ answer.status) }
  for one in answer.json.ratings {
    objects.rating.upsert("product", { product: one.product, stars: one.stars })
  }
}

product_block "stars" { title: "Stars", fn render(product, settings) {
  let kept = objects.rating.query({ where: { product: product.id }, limit: 1 })
  return kept ? "<p>" ~ kept[0].stars ~ " of 5</p>" : ""
} }
```

The service's answer stands in an example, and a test runs the schedule's work and then draws the view. An example says
what you believe the service answers, not what it does: once the extension is enabled, check it against the
provider's own test account.

**Saying what happened.** `log.info(message, data?)`, `log.warn` and `log.error` add a line to the run's record
on the Extensions screen (Recent runs), the data as JSON, 500 characters at most. A run keeps 20 lines of `log.info` and 20 of `log.warn` and
`log.error`, so what it told about never pushes out what went wrong, and says how many more there were; a
warning or an error it keeps goes to the shop's log as well, where the manager looks for problems. The value of
a secret setting never shows in a line, an error's message or what the console answers: it is written as `•••`,
also when it was encoded (in an address, as base64 in an `Authorization: Basic` header, or as hex).

## 14. Reading the shop

| Function                                                  | Needs                      | Gives                           |
| --------------------------------------------------------- | -------------------------- | ------------------------------- |
| `shop.orders.find(number)`                                | `orders: read`             | the order map (§8), or null     |
| `shop.orders.search({ status, text, customer_id, placed_from, placed_before, paid, test, limit, before })` | `orders: read` | `{ orders, next }`, newest first |
| `shop.orders.mark(number, filter)`, `unmark`, `is_marked` | `orders: write` / `read`   | the extension's order filters   |
| `shop.orders.create(order)`                               | `orders: create`           | the order placed, its map       |
| `shop.orders.quote(order)`                                | `orders: read`             | what it would cost, how it ships |
| `shop.products.find(id)`                                  | `products: read`           | the product map, or null        |
| `shop.products.mark(id, filter)`, `unmark`, `is_marked`   | `products: write` / `read` | the extension's product filters |
| `shop.products.search({ sku, words, category_id, limit, page })` | `products: read`    | `{ products, next }`, drafts too |
| `shop.catalog.list(query)`                                | none                       | a page of what shoppers find (§9) |
| `shop.products.create(product)`, `change(id, product)`    | `products: write`          | the product map                 |
| `shop.products.add_variation(id, v)`, `change_variation(id, variation_id, v)` | `products: write` | the variation map |
| `shop.products.publish(id)`, `unpublish`, `trash`          | `products: publish`        | null                            |
| `shop.attributes.sets({ limit, page })`, `save_set(set)`  | `products: read` / `write` | `{ sets, next }`, or all as a list without a map |
| `shop.categories.list({ limit, page })`, `ensure(path)`   | `products: read` / `write` | `{ categories, next }`, or all as a list without a map / the id |
| `shop.brands.list({ limit, page })`                       | `products: read`           | `{ brands, next }`, or all as a list without a map |
| `shop.makers.list()`                                      | `products: read`           | who makes the products, by name: `[{ id, name, address, country, contact, responsible_id, in_eu }]` |
| `shop.customers.find(id)`                                 | `customers: read`          | the customer map, or null       |
| `shop.customers.search({ email, words, limit, page })`    | `customers: read`          | `{ customers, next }`           |
| `shop.customers.create(customer)`                         | `customers: create`        | the customer made, its map      |
| `shop.customers.groups()`                                 | `customers: read`          | the customer groups, `[{ id, name }]` |
| `shop.customers.fill_group(group_id, ids)` | `customers: group`        | null                            |
| `shop.customers.groups_pricing(id, product_id)` | `customers: read`        | a list of group ids             |
| `shop.customers.join(id, group_id)`, `leave(id, group_id)` | `customers: group`        | null                            |
| `shop.coupons.create(coupon)`, `withdraw(id)`             | `coupons: make`            | `{ id, code }` / whether it was its own |
| `shop.newsletter.is_subscribed(email)`, `find(id)`        | `newsletter: read`         | true or false / the sign-up, or null |
| `shop.email.shop_address()`                                | `email: send`              | where the shop's own emails go: what the owner should know goes there |
| `shop.email.send(to, subject, html, reply_to?, language?)` | `email: send`              | true when the mail system took it |
| `shop.email.send_own(name, to, values?, reply_to?, language?)` | `email: send`          | true when the mail system took it |
| `settings.get(key)`                                       |                            | one of the extension's settings |
| `fields.*`, `objects.*`                                   |                            | the extension's own data (§11)  |

**The product map**: id, name, type, sku, price (money, today's, before tax; a variable product's lowest),
regular_price (money while a sale runs, else null), for_sale, available (null when stock does not limit it),
on_backorder, variations[{id, label, sku, price, regular_price, for_sale, available}], published (whether shoppers
see it), attributes[{id, name, required, options[{id, name}]}] (every attribute it offers, its sets' too), category_ids and
brand_ids (those it is in, with every one above them, so a test for a category
holds for the ones below it). A product's translation reads as its original.

**What the maps take.** A map given to a function of the shop holds the keys the function names: one it does
not know (`statuses` for `status`, `qty` for `quantity`) is an error that says so, not a key left unread. A yes or
no (`paid`, `test`, `featured`, `in_stock`, `active`, `required`, and `taxable`, `as_line`, `to_pickup_point`,
`for_urls` among the arguments) is `true` or `false`: `"false"`, `0` and `"yes"` are errors, as a text is no
number. A search that reads what it found (`shop.orders.search`, `shop.products.search`, `shop.customers.search`,
`shop.attributes.sets`) counts one query more of the run's 50 for every five it found.

**Finding orders.** `shop.orders.search({ status: ["processing", "on_hold"], placed_from: "2026-12-01" })` gives
the orders found, newest first, as `{ orders, next }`: `status` one or a list, `text` an order number or part of an
email, a name, an address or a SKU, `customer_id`, `placed_from` and `placed_before` (in the shop's timezone;
`"yesterday"` and `"-7 days"` count from now, a test's `now` in a test),
`paid` (`unpaid`, `paid`, `partly_refunded`, `refunded`), `test` (true for test orders only; when not said, none of
them), `limit` (20, at most 100). `before: result.next` gives the page after. A key a search or an order does
not have (`statuses`, `qty`) is an error that names the ones it takes, never a search of everything. The orders and products a search
reads count as queries, one for every five found, and what it gives against the run's bytes.

**The pages of a search.** Every search of the shop answers a map with what it found and `next`, which is null
after the last page: orders `{ orders, next }` with `before: result.next`, products `{ products, next }` and
customers `{ customers, next }` with `page: result.next` (pages count from 1). `limit` is 20 when not said and at
most 100. Go by `next`, not by how many a page holds: a page can hold fewer than the limit and not be the
last. The pages of products and customers reach the first 10 000 found, where `next` is null too; past them the
search is narrowed (a category, more words), as every page reads the ones before it.

The categories and attribute sets come the same way when a map is given: `shop.categories.list({ limit: 100,
page: page })` answers `{ categories, next }` (oldest first) and `shop.attributes.sets({ limit: 100, page: page })`
`{ sets, next }` (by name); the brands come as the categories do. Without a map they answer all of them as a list, as they always did (categories by
path): the shop reads them 100 at a time, and a run without room for all of them stops with a budget error once
what it read outgrows the room, before the rest is read. A shop with very many categories or sets is read by pages.

```
fn every_product_of(category_id) {
  let all = []
  let page = 1
  while page != null {
    let found = shop.products.search({ category_id: category_id, limit: 100, page: page })
    for product in found.products { all = all ~ [product.id] }
    page = found.next
  }
  return all
}
```

**The customer map**: id, email, first_name, last_name, registered_at, billing and shipping_address (as the
order map's, or null), group_ids, orders (how many they placed), addresses_from_order. Where the account keeps no
address but they ordered, billing and shipping_address are their latest order's and `addresses_from_order` is
that order's number; it is null when the addresses are the account's. `test` is true for a customer made to try the
shop out. Nothing of their login.

**Finding and making customers.** `shop.customers.search({ email: "ada@example.com" })` answers the shop's
customer with that whole address, any case, as `{ customers, next }` with one customer or none; `{ words:
"Lovelace" }` matches words in their email or name, newest first, up to `limit` (20, at most 100), and `page:
result.next` gives the ones after. Staff and another site's users are never
customers. `shop.customers.create({ email, first_name, last_name, billing, shipping_address, test })` makes the
account as the shop does by hand: no sign-up email, nobody told, a password nobody knows until the customer sets
theirs with the lost-password link. `billing` and `shipping_address` are optional addresses as the order map has
them; given, they are saved in the account's address book as where checkout starts (the billing one for shipping
too when only it is given); left out, the account keeps none, and `billing` stays null until the customer orders.
It needs `customers: create`, a permission of its own granted on purpose. `test: true` makes a test customer
(never emailed, its orders test orders); on a network of sites a customer is invited instead, unless it is a test
customer with an address of a domain kept for tests (`@example.com`, `.test`). An email that has an account
already is a refusal. In a test's body the address is always of such a domain: whether anybody else's has an
account is not for a test to learn.

**Customer groups.** A group is how the shop gives some customers prices of their own. `shop.customers.join(id,
group_id)` puts a customer in one and `leave` takes them out, each doing nothing where it is so already; the groups
they are in besides stay. The groups are the owner's: let them choose one in a setting, or list them with
`shop.customers.groups()`. A customer map's `group_ids` says which they are in. It needs `customers: group`, granted on
purpose, as prices follow. In a test no one is moved.

`shop.customers.fill_group(group_id, customer_ids)` makes a group hold these customers and no others, at most 10 000, for
one your extension keeps in step with something: who was put in it by hand leaves it. Where a computer chose who gets
a price, EU law has the shop tell them before they order. `shop.customers.groups_pricing(customer_id, product_id)`
answers the ids of the customer's groups that have a price rule of their own for the product now (it needs
`customers: read`): print your sentence where the group you fill is among them.

**Making a coupon.** `shop.coupons.create({ discount: "percent", amount: "10", prefix: "THANKS", ends_at: "+30 days"
})` makes a code for one order and answers `{ id, code }`, the code such as `THANKS-7KQ2M9XDFR`: the shop makes the
rest of it, so nobody guesses another customer's. `discount` is `percent`, `order_amount`, `item_amount` (off each item)
or `free_shipping`, which takes no `amount`. `uses` says how many orders may use it (1 when left out, `null` for any
number), `min_subtotal`, `product_ids`, `category_ids`, `exclude_sale_items`, `combines` and `first_order_only` when it
holds, `group_ids` which customer groups it is kept for (their customers log in to use it), and `description` is what the shopper reads beside it: name nobody there. `shop.coupons.withdraw(id)` takes back
one the extension made; orders that used it keep their discount. The owner finds the codes by a search of the
coupons. It needs `coupons: make`, granted on purpose, as a code is money, and is held to 500 an hour.

**Who is on the newsletter.** Before an email that needs the reader's consent (an offer, a request for a review), ask
`shop.newsletter.is_subscribed(email)`: true for an address that signed up, confirmed it where the shop asks for that,
and has not left. Ask in the run that sends, not days before. `on newsletter_changed fn(event)` hears of each who
confirms or leaves, and `shop.newsletter.find(event.subscriber)` gives `{ id, email, first_name, last_name,
customer_id, subscribed, signed_up_at }`, null once the sign-up was erased. Both need `newsletter: read`. In a test
nobody is subscribed until its `shop` map says so: `shop: { "shop.newsletter.is_subscribed": true }`.

**Sending email.** `shop.email.send("buyer@example.com", "Your quote is ready", "<p>…</p>")` writes the body into
the shop's own email layout, from its address, in the site's language unless its fifth argument says another (below); the body is cleaned as a product block
is (paragraphs, lists, links, tables; no scripts; links and pictures of the shop's site and the hosts under
`needs.embed`, §10). It answers whether the mail system took it, and five go per
run: a reminder run that has more to send pushes a job per email (§12). An email the owner should be able to reword is
better declared (`email`, §8) and sent with `shop.email.send_own`.

**In the reader's language.** A handler in the background shows words in the site's language, not the customer's.
`in_language(language, fn() { … })` runs the function with its words in another and answers what it answers; the fifth
argument of `shop.email.send` puts the shop's layout in it too. An order knows the language it was placed in:

```
extension "thanks" { name: "Thanks", needs: { orders: read, email: send } }

on order_paid fn(event) {
  let order = shop.orders.find(event.order)
  let words = in_language(order.language ?? language(), fn() {
    return { subject: __("Thank you"), body: "<p>" ~ __("We are packing your order.") ~ "</p>" }
  })
  shop.email.send(order.email, words.subject, words.body, null, order.language)
}
```

**Placing an order.** `shop.orders.create({ email, customer_id, billing: { first_name, last_name, street, city,
postcode, country, state, phone }, shipping_address, items: [{ product_id, quantity, option_ids, unit_price }],
shipping_option, payment, paid, note, fields, email_customer, test })` places it as the shop does by hand:
priced as checkout prices it (a `unit_price` as agreed, in the shop's currency: money in another is an error, not
that many of the shop's; else the catalogue's, with the extension's own adjusters applying), its stock taken, the checkout's questions answered with `fields`, on hold until paid unless `paid`
says so. The customer is emailed only when `email_customer` is true, which is mail as `shop.email.send` is: it
needs `email: send` as well and counts against the run's emails and the extension's emails an hour. `test: true` makes it a test order: never
emailed, no invoice number, not counted, removed with the shop's test data; an order of a test customer is one
anyway. The order map's `test` says which an order is, so an `on order_paid` handler can leave test orders out. An order with a gift card in it is not placed as `paid`: its customer pays it, or the shop marks it paid, and the card is made then. An extension places at most 500 orders an hour, test orders among them (each holds its stock until it is removed). It answers the order map; what the shop refuses (an item out of stock, a way to pay
it does not offer, a product that is not published) is a refusal the script may catch or pass on, and says which.

An order whose items all ship nothing (a `virtual` product, a download) takes no `shipping_option` and, unpaid, no
`payment`. One that ships needs a `shipping_option` the shop offers for its address, and those differ from shop to
shop (`"rate:4"`, `"pickup:5:shop"`): `shop.orders.quote({ …the same map })` answers `{ needs_shipping,
shipping_options: [{ id, carrier, name, price, tax, total, to_pickup_point }], shipping_option, payments,
subtotal, shipping, tax, total, currency }` for it, nothing placed, so a script picks an option the shop has
(`quote.shipping_options[0].id`). A shop that ships nowhere to the address answers no options.

**Making products.** `shop.products.create({ name, price, type, sku, sale_price, description, short_description,
categories: ["Lighting > Desk lamps"], tags, stock, stockrooms: { "2": 5 }, stock_mode (`tracked`,
`always_available` or `unavailable`), weight, featured,
attributes: [{ name: "Colour", options: ["Red", "Blue"], required: true }], attribute_set_ids, maker_id,
responsible_id, safety_exemption, safety_warnings, barcode, part_number, no_barcode, customs_code, origin_country,
customs_description })` makes the product
as one row of an import would: every value checked as a cell is, a refused call changing nothing, categories made
with their parents where missing, `stock` the level in the shop's first stockroom. It is a draft, seen by nobody but
the shop, until `shop.products.publish(id)`, which needs `products: publish` of its own, as do `unpublish` and
`trash`. `maker_id` is one of `shop.makers.list()`, 0 for its brand's or
category's; `safety_warnings` is the plain text its page shows; both come back in the product's `safety`.
`customs_code` (6 to 10 digits, as text), `origin_country` (two letters) and `customs_description` (in English) are what
customs asks, and `no_barcode: true` says that none exists; they come back in its `customs`. A `price` or a `sale_price` is in the shop's currency: money in another (`money("5", "USD")` in a shop
of euros) is an error. `change(id, { … })` changes what the map gives; `attributes` replace the product's own and keep the ids
of those named alike, so variations and orders naming their options stay right. `add_variation(id, { options:
{ Colour: "Blue" }, price, sku, sale_price, stock, barcode, part_number })` adds one of the options the product offers.
`shop.attributes.save_set({ id, name, attributes, active })` makes a set (no id) or replaces one's attributes the
same way, and `shop.categories.ensure("A > B")` answers a category's id, made where missing (a name's own `>`,
`|` or backslash is written `\>`, `\|` or `\\` in a path). Descriptions take the
HTML a post may hold, cleaned as for an author without unfiltered HTML whoever's request runs the extension. A key
the map may not have is an error that names those it may. What the shop refuses (a SKU another product has, an
option the product does not offer) is a refusal.

Writing to the shop's own records stays narrow: an extension marks and annotates, places orders as the shop
would, makes and changes products with the permissions for it, and does not change stock or statuses of orders
behind the shop's back. What else it needs to change it does through the contracts in §8, where the shop stays in
charge.

## 15. Words in other languages

On a site in several languages (Polylang or WPML), an extension's words are translated as the shop's own are:
in the shop's translations table, edited in the Translations section of the extension's screen, by an agent with
`extensions_save_translations`, or by WPML's translators, each extension being one of its string packages.

```
fn greeting(name) {
  return __("Hello %s")|replace({"%s": name})
}

fn reminder(count) {
  return _n("%d ticket waits", "%d tickets wait", count)|replace({"%d": count})
}

fn posted() {
  return _x("Post", "a verb") ~ " (" ~ language() ~ ")"
}
```

- Mark what a script shows people with `__("words")`, `_x("words", "context")` (the same words meaning
  something else elsewhere), `_n("one", "many", count)` and `_nx("one", "many", count, "context")`. The words
  must be written in the call: `__(name)` is refused by the check, since nothing could list such words for a
  translator. Put values in after translating, with `|replace`, so the translator sees the whole sentence.
- A frame's scripts write theirs as `orillacart.__('Hello %s', name)`, `orillacart._x('Post', 'a verb')` and
  `orillacart._n('%d day', '%d days', days)`: the whole call, with the words in it, or no translator sees them.
  An extension's browser scripts mark at most 2000 words, 100 of them with a plural.
- Templates write theirs in double quotes: `{{ "Thanks" }}`, read from the extension's translations first. A
  plural or a sentence with a value in it is the script's: `_n("%d day", "%d days", days)|replace({"%d": days})`,
  handed to the template as a value.
- What the declarations say to people needs nothing: the extension's `name`; a setting's `label`, `help` and
  choices; a provider's `name`; a column's, filter's and order action's `label`; a checkout field's `label`,
  `help` and choices; a field's `label` and `help`; a product block's `title` and `description`. An assistant
  tool's and a route's `title` and `description` are for a model and stay as written; a field's facet in the
  search keeps its declared label in every language.
- Which language: the one the shop shows words in, the page's, the email reader's, the manager's in the admin.
  `language()` gives it as a locale (`"de_DE"`), and `in_language("de_DE", fn() { … })` runs a function in another (§14). In the site's default language the words stand as written.
- A word the extension has no translation of takes the shop's own translation of the same words, so
  `__("Free shipping")` needs nothing in a language the shop is translated into.
- A plural has as many forms as the language: two in German, three in Polish, six in Arabic. The screen shows a
  field for each; a form left empty takes the nearest filled one before it.
- A word is its text: the same words in the same context are one word wherever they stand, and changing the
  English makes a new word to translate. An export carries the translations beside the files.

## 16. Working on an extension

- **The editor** highlights the language, completes host functions after a dot with their arity, summary and
  permission, filters after `|`, tests after `is`, keywords, declaration kinds at the start of a line, the options and functions
  a declaration takes inside its block, the slots by name and the names the file declares, and shows a function's
  summary and how a declaration is written on hover. In a script under `assets/` it offers the calls of `orillacart`
  and the extension's routes. As you type, the static check runs over the files
  as edited and underlines each finding where it is; the notice says whether the scripts compile as edited.
- **Check.** Saving a file runs the static check; the findings show beside the editor with line and column, and
  the extension cannot be enabled until they are gone, by whoever asks (the screen, the REST API, the assistant): the
  refusal names each with its file and line. Files with findings are saved and installed all the same, and an
  extension that runs stays on with the files it was enabled with. The check refuses unknown names and functions, wrong
  argument counts, unknown filters and tests, a host function the `needs` do not cover, a handler a contract
  requires that is missing, and templates that do not read (§10).
- **Console.** The Extensions screen runs any top-level function with arguments you type and shows the result or
  the failure plus the budget used. An enabled extension runs the files it was enabled with, under the permissions,
  hosts and settings granted then; a draft or a disabled extension runs its saved files with nothing granted (no
  permissions, no hosts, no settings). Disabling an extension forgets its grant, so enabling it again asks again. Write small helpers (`api(...)`,
  `site_of(...)`) and try them there before wiring them into handlers.
- **Versions.** Every save, delete, import and restore keeps the files as they stood; the last thirty, and besides them
  the last one a person saved and the last one enabled, whatever an assistant saved since, show on the
  screen with what changed, and any can be restored. An enabled extension keeps running the files it was enabled
  with (scripts, templates and assets, and the hosts they declared) until it is enabled again, so a restore is safe
  to try and an edit reaches shoppers only once a manager approves it. The console of an enabled extension runs
  those files too.
- **Recent runs.** Visitors' calls push no failure out: runs that ended well, failures, refusals and what visitors'
  browsers report (`browser`) each have a share of the log. Each handler call and console run is logged with how it ended and the budget it used, kept
  as long as the shop keeps its history; the screen shows the latest.
- **Tests.** An extension declares its own tests and runs them from the Console's *Run tests* button, from VS
  Code, from `POST /addons/extensions/<id>/test` or from `wp orillacart script test file.ocs`, enabled or not. See below.
- **Enable.** A dialog lists the permissions the `needs` ask for; granting them enables the extension. The yes is
  for the files as the dialog read them: where somebody saved one since, the shop refuses and asks to look again (a
  call of the API names them with `files_digest`, from `GET /addons/extensions/<id>`). Changing
  `needs` later asks again. An extension with templates (any file under `templates/`), patterns or files under `assets/` prints
  HTML into pages others view, and code into its frames, so it is enabled only by a user who may publish raw HTML (`unfiltered_html`: an
  administrator, a super admin on a network); a shop manager writes and tests it, and asks one to enable it.
- **Export and import.** An extension travels as a zip of its files, with an `extension.json` naming it and
  carrying its translations: Export downloads one, Import installs one (or the JSON file of before), as do
  `wp orillacart extension export <id>` and `wp orillacart extension install file.zip`. Put in the place of an extension that is enabled, its files, its name and its
  translations all wait until it is enabled again. A zip you make yourself
  needs only the files, at its root or in one folder; the `extension` block names the extension, and files that
  are not an extension's (a LICENSE, `package.json`, an image in `docs/`) are left out and named: only scripts,
templates, `.md` pages, `assets/` scripts, styles and SVG images, `patterns/*.html` and `examples/*.json` come in. A package's paths are lowercase, so a
  zip's `README.md` comes in as `readme.md`. Block patterns (`patterns/*.html`) come in as the export writes them; a zip with two names that would be the same file (`README.md` and
  `readme.md`) is refused, so neither is kept in the other's place. A new extension comes in as a draft. A file with the id of an
  installed extension replaces it only when you say so: Import asks, naming the installed one; the command line
  takes `--replace`; the REST API replaces through `POST /addons/extensions/<id>/upload` or `/addons/extensions/<id>/import`
  (an assistant's tool for these asks the owner). The id is only a name the files give themselves, and the files
  that take it get the extension's settings, records and jobs, so its secrets are forgotten, and with them what it
  kept with `cache.*` (a provider's token got with those secrets) and what the shop saved for its payment gateways and
  shipping methods, which are then off until they are set up again, unless you say the file is a new version of the
  same extension (the screen's checkbox, `--keep-secrets`, `keep_secrets=1`). It
  keeps running its old files, under their name, until enabled again, and keeps a version of the change. Records
  and field values are exported separately from `/addons/extensions/<id>/data`.
- **In VS Code.** The extension under `tools/vscode` (see its README) highlights `.ocs` files and the tags of templates and runs a
  language server that proxies the site: the same check as you type, of scripts and templates, the same completion
  and hover, through an API key made for an app or a script (an assistant's key does not open these routes). Its pull and push commands move an extension's files between a folder named after the id and the
  site; enabling stays in the admin.
- **From the command line.** `wp orillacart script check file.ocs` and `wp orillacart script run file.ocs
function --input='["a", 2]'` (the arguments as a JSON list) compile and run a file against a site without installing it; `wp orillacart script functions`
  lists the host functions the site offers.
- **Agents.** The assistant's `extensions_*` tools install, write, check, run, enable and export extensions with
  the same rules, and the MCP resource `orillacart://extensions/reference` is the catalogue.

### Tests

```
fn quote(weight) {
  let answer = http.post("https://api.courier.test/quote", { json: { weight: weight, key: settings.get("api_key") } })
  if answer.status != 200 { fail unavailable("Courier answered " ~ answer.status) }
  return money(answer.json.price)
}

test "quotes a rate" {
  http: { "POST https://api.courier.test/quote": { status: 200, json: { price: "5.00" } } }
  settings: { api_key: "test-key" }
  now: "2026-11-07 10:00:00"
} fn() {
  let rate = quote(2)
  assert rate == money("5.00"), "the rate is " ~ rate
}

test "a provider that is down is unavailable" {
  http: { "https://api.courier.test/*": { status: 503, body: "maintenance" } }
} fn() {
  try { quote(1) } catch e { assert e.kind == "unavailable" }
}
```

A `test "name" { … } fn() { … }` runs its body whether or not the extension is enabled, and reports the first
failure with its message, file and line. **A test starts in an empty shop**: it finds what it made itself, what its
`shop` map answers and the product mockups, and none of the shop's customers, orders, products or of the records the
extension keeps, whatever a manager granted. So a draft's tests and an enabled extension's answer the same, in every
shop. Its templates (`view()`) and its order and product filters are those of the files being tested. With a read-only
API key the saved files are tested; files sent with the request are refused. Inside a test:

- `http.*` answer from the test's `http` map and nothing leaves the shop. A key is `"METHOD url"`, `"url"` for any
  method, or a prefix ending in `*`. The answer is `{ status, json | body, headers }`, status 200 when absent. A
  request the map does not answer fails the test and says what key to add. A call the shop would refuse fails
  here too: a host the extension did not declare, an address that is not https, an option `http` has not, a
  header that is none. An answer saying `truncated: true` has no `json`, as a body cut short has none.
- `time.*` stand at `now` when given, so dates in the output are stable; a job's `at` and a search's
  `placed_from` count from it too.
- `settings.get` reads the test's `settings` only: the saved settings, secrets among them, are never read in a test.
  `settings.set` changes them for the test, and refuses a setting the extension does not declare.
- `jobs.push` records the job instead of queuing it; the result lists what was pushed. A job the extension does
  not declare, an option it has not or a payload over 64 KB fails as in the shop, and each counts against the
  run's jobs as there. `jobs.cancel` and `jobs.forget` take from that list, what the test pushed, and answer as in
  the shop; the shop's own queue is never touched.
- `cache.*` keep their values for the test only, and refuse what the shop's cache does: null, a key of nothing,
  seconds outside 1 to 30 days, a value over 64 KB. Each call counts as a query of the run's 50, and what is read
  back is a copy of what was kept, as in the shop.
- `shop.email.send` and `send_own` send nothing, and refuse the address, the subject, the body and the values the shop
  would refuse; `send_own` also an email whose pieces break a rule.
- `objects.*` and `fields.*` start empty and work inside a transaction rolled back after the test, so a test
  may create records and read them back and leaves none behind. A record or field naming a product, order or customer
  the test did not make fails with which (`There is no customer 2 in this shop: a test names what it made itself`):
  a test makes what it needs (below). Should the database still refuse a
  write, the tests after it are reported `Not run`, naming the one that broke it.
- `shop.email.send` holds the mail: it answers true and sends nothing. `shop.orders.create` places a test order
  (never emailed, never invoiced) inside the same rolled-back transaction. The result's `effects` lists each such
  call with its arguments, so a test can be checked for what it would have sent.
- `shop.*` works on what the test made. A `find` of anything else answers `null`, a search does not list it, a mark
  on it is `false`, and an order or a cart with it is refused in the shop's words, as for one that is not there.
- `shop.catalog.list` answers the **product mockups**, eight made-up products, the same in every shop: an ordinary one,
  two on sale, one with prices from and to, one sold out, one on backorder, one without a price or stock, one
  without a picture and one with a very long name. `shop.products.find` knows them too. They are only shown: an order takes
  a product the test made. They stand in every category, tag, brand and filter.
- Tests run with a read-only key refuse every function that writes, as the extension's routes do on such a key:
  `objects.*` and `fields.*` writes, marks, mail and test orders fail the test with `refused`. The `http.*`
  answers and `jobs.push`, `jobs.cancel` and `jobs.forget`, which only record, work as above.

`assert test, message?` is the check; `fail`, an error or a budget used up also fail the test. The result lists the
requests made and the budget used. The editor runs the tests over the files as they are on screen, saved or not,
and the VS Code command sends the folder's files the same way. Files sent to test or debug (`POST
/addons/extensions/{id}/test`, `/debug`, the assistant's `extensions_test` and `extensions_debug`) lie over the saved ones: a
path sent stands in for its saved file or is added, `null` removes one, and the files not sent stay as saved, so
sending one changed file is enough.

#### Examples: a situation as data

An **example** is one situation, written once as JSON in `examples/<name>.json` and used by any test that names it:

```json
{
  "title": "Two parcels on the way",
  "now": "2026-12-25 10:00",
  "settings": { "api_key": "made-up" },
  "shop": { "shop.orders.find": { "number": 1007, "total": { "$money": "9.00" } } },
  "http": [
    {
      "request": { "method": "GET", "url": "https://api.carrier.example/parcels", "query": { "order": "1007" } },
      "response": { "status": 200, "json": { "parcels": [{ "code": "A1" }, { "code": "B2" }] } }
    }
  ]
}
```

```
extension "tracking" { name: "Tracking", needs: { http: ["api.carrier.example"], orders: read } }
on person_erased nothing
settings { api_key: secret { label: "API key" } }

fn parcels(id) {
  let order = shop.orders.find(id)
  return http.get("https://api.carrier.example/parcels", { query: { order: order.number } }).json.parcels
}

test "both parcels are listed" { example: "two-parcels" } fn() {
  assert len(parcels(1007)) == 2
}
```

- `title` is the only field required. `now`, `settings` and `shop` hold what a test's own do; an amount in `shop` is
  `{ "$money": "9.00" }`. A setting the extension does not declare fails the test. What the test writes itself goes over
  its example.
- `http` lists the answers of other services, each with the request it belongs to. `method` and `url` are required; a
  `url` ending in `*` is any that starts so, and one without a `?` is of any query. `query`, `headers`, `json`,
  `form` and `body` are compared when written: of a map the fields written, with others beside them; a list whole. So an
  example checks what the extension sends, not only what it does with the answer.
- Entries for the same request answer in order, and the last answer repeats. Changing the order of object fields or
  writing `2.0` for `2` in JSON keeps the same sequence. Integer IDs in a query or JSON body are compared exactly.
  Changing the order of items in a list gives a different request.
- To require the JSON value `null`, write `"json": null`. A missing, empty or malformed body fails that check.
  Leave out `json` to skip the JSON check.
- A request nothing answers fails the test, with the nearest entry and what differs. An answer nobody asked for is
  listed in the result's `unused` and fails nothing.
- `shows` lists views to draw: `{ "kind": "site_block", "name": "tracking", "settings": { "count": 3 } }`. A block takes
  `settings`, a page or a GET route `query`, a slot or an email part `arguments`. Every test run draws each of them
  after the tests, in the example's situation; one that fails is a failed test, named after the example
  (`two-parcels: site_block tracking`).
- The file has no conditions and does not say what should come out: the test does. A field the format does not name is
  refused with its place when the file is saved.
- Write made-up data: an example goes with the extension to every shop it is installed on, its title and answers too.
  Never paste a real key or a customer's data in one.

#### Drawing a view in a test

`views.show(kind, name, given?)` draws one of the extension's views as the shop does and answers `{ html, data }`: the
HTML, and what the handler answered.

```
extension "greeting" { name: "Greeting", needs: { products: read } }
on person_erased nothing

site_block "hello" { title: "Hello", settings: { name: text { label: "Name" } }, fn render(settings, context) {
  return "<p>Hello, " ~ (settings.name ?? "you") ~ "</p>"
} }
product_block "badge" { title: "Badge", fn render(product, settings) { return "<b>" ~ product.name ~ "</b>" } }

test "greets by name" fn() {
  assert views.show("site_block", "hello", { settings: { name: "Ann" } }).html == "<p>Hello, Ann</p>"
}
test "marks a sold-out product" fn() {
  let mug = shop.catalog.list({ words: "mug" }).products[0]
  assert "Ceramic mug" in views.show("product_block", "badge", { product: mug.id }).html
}
```

- `kind` is `site_block`, `product_block`, `page`, `admin_page`, `route`, `slot` or `email_part`; `given` is
  `{ settings: … }` for a block, `{ query: … }` for a page or a GET route, `{ arguments: [ … ] }` for a slot or an email
  part, whose one argument is the email: `[{ kind: "order_confirmation", order: 1007 }]`.
- A product block is drawn for the first of the product mockups, or for the one whose id is `product`.
- The handler runs in the test's own run: `http`, `shop`, `settings` and `now` answer it as they answer the test.
- What the shop would leave out silently fails the test here: a template that is missing, a setting the block does
  not declare, a piece of an email that breaks a rule.
- The HTML is cleaned as on the shop. For a view with `assets` it is the HTML its frame starts with: its scripts
  do not run in a test. Where the owner's blocks go in an `inner` block, it says `(blocks)`.
- It works in the body of a test alone.

#### Making what a test needs

A test that runs on any shop, an empty one too, makes its customers, products and orders:

```
extension "trade" { name: "Trade accounts", needs: { customers: read } }
on person_erased nothing

test "a trade customer orders" fn() {
  let address = { first_name: "Ada", last_name: "Lovelace", street: "1 Navy Way", city: "Arlington", postcode: "22201", country: "US", state: "VA", phone: "555" }
  let buyer = shop.customers.create({ email: "buyer@example.com", first_name: "Ada", last_name: "Lovelace", billing: address })
  let walk_in = shop.customers.create({ email: "walk-in@example.com" })
  let guide = shop.products.create({ name: "Trade guide", price: "9.00", type: "virtual", stock_mode: "always_available" })
  shop.products.publish(guide.id)
  let order = shop.orders.create({ email: buyer.email, customer_id: buyer.id, billing: buyer.billing, items: [{ product_id: guide.id, quantity: 2 }] })
  shop.orders.create({ email: walk_in.email, customer_id: walk_in.id, billing: address, items: [{ product_id: guide.id, quantity: 1 }] })
  assert shop.customers.find(walk_in.id).addresses_from_order != null, "the walk-in's address is their order's"
  assert order.customer_id == buyer.id
}
```

- `shop.customers.create`, `shop.products.create` and `shop.orders.create` need no permission when called in a
  test's own body (and in functions written inside it): what they make is the test's, undone with it. Outside a
  test's body, in a helper function the test calls, they take their permission as anywhere else: `customers:
  create`, `products: write`, `orders: create`. The reference marks them `in tests: none`.
- `shop.products.publish` and `shop.products.add_variation` need no permission in a test's body, and work on a product
  the same test made; any other is refused. An order is placed
  only for a published product, so a test publishes the one it made.
- A customer made in a test is a test customer and its orders test orders: never emailed, never invoiced. On a
  network of sites no test customer is made, so such a test fails there saying so. A product
  made in a test is a draft until it publishes it.
- Each is listed in the test's `effects` with its arguments, a call the shop refused too, and none of them is in the
  shop after the test: the customers' accounts, the products with their categories and attribute sets, the orders
  with the stock they took. The object cache forgets what the test put in it.
- Use an `@example.com` or `.test` address for a test's customers: on a network of sites only those make test
  customers, and they are never mailed.
- An order of `virtual` products needs no `shipping_option`; to test shipping, pick one the shop offers with
  `shop.orders.quote` (§14), which needs `orders: read`.

#### Mocking reads

Where making the records is too much (a customer with forty orders, a product of an unusual kind) or the
test checks the extension's own logic, a test answers reads itself with a `shop` map, as `http` answers requests:

```
extension "tiers" { name: "Tiers", needs: { customers: read, products: read } }
on person_erased nothing

fn tier(customer_id) {
  let customer = shop.customers.find(customer_id)
  return customer.orders >= 20 ? "gold" : "standard"
}

test "a customer of forty orders is gold" {
  shop: {
    'shop.customers.find(2)': { id: 2, email: "big@example.com", orders: 40, group_ids: [] },
    "shop.customers.find": null,
    'shop.products.search({"sku": "MUG-1"})': { products: [{ id: 81, name: "Mug", price: money("12.50") }], next: null },
  }
} fn() {
  assert tier(2) == "gold"
  assert shop.customers.find(3) == null
  assert shop.products.search({ sku: "MUG-1" }).products[0].price == money("12.50")
}
```

- A key is a function's name, answering any call of it, or its name with the arguments written as JSON
  (`'shop.customers.find(2)'`, `'shop.products.search({"sku": "MUG-1"})'`; single quotes spare escaping), which is
  tried first. Arguments match as JSON values: `2` is not `"2"`.
- A mocked function asked what the map does not answer fails the test, saying which key to add; one the map does
  not name answers from what the test made. The result's `mocked` lists each call the map answered.
- What the map can answer: every function that reads the shop or the extension's records (`shop.*` reads,
  `objects.<type>.find`, `query`, `count`, `fields.get`, `fields.of`), and those of namespaces add-ons give.
  What writes is never mocked and stays real inside the test's rollback, so a record naming a mocked customer is
  refused as one naming any customer the test did not make. `http`, `now` and `settings` have maps of their own.
- An answer is written as the real one would be: amounts as `money("12.50")`, so they compare as the shop's do;
  `null` for "none such". Write only the keys the extension reads: a mocked map is not checked against the real
  one's shape, which a test that makes its records (above) is.
- The permission is still declared: a mocked read is checked by the static check as the real one, so the tests
  cannot hide a permission the extension needs live.

### Debugging

A run on the shop is never paused: it is recorded, and you step through the recording afterwards, backwards as
well as forwards. The debug build of the extension records every line it reached with the variables there, the
functions it entered and what they returned, each call to the shop with its arguments and answer, and what
`debug(value)` marked; the normal build the shop runs records nothing, and `debug()` there only answers its value,
so it may stay in.

- **A test:** "Debug" next to a test in the editor, F5 in VS Code, or `POST /addons/extensions/<id>/test` with
  `{ debug: "test name" }`.
- **A console run:** "Debug" in the console, or `POST /addons/extensions/<id>/run` with `debug: true`.
- **Live runs:** Recordings → Capture records the next runs of the extension's handlers as the shop makes them, up
  to 20 in up to 60 minutes, only those whose name starts with what you give (`cart_rule age`, `on order_paid`):
  `POST /addons/extensions/<id>/capture { what, runs, minutes }`, `DELETE` to stop. It ends by itself.
- **Stepping:** in the editor's debugger or VS Code: step in, over and out, back and back over, run to a
  breakpoint forwards or backwards, the call stack with each function's variables, and the shop's answers.
- **For an agent:** `extensions_debug` runs a test with a recording, or opens one, and answers where it ended, the
  variables there, the last steps and the calls to the shop.

A recording keeps at most 10,000 steps (it says so when the run went on past them), texts cut at 200 characters,
lists and maps their first 50 items. Secrets are hidden: a secret setting's value wherever it is in a text (whole, a piece of it, or written in
base64, hex or for an address, as in `"Basic " ~ base64.encode(user ~ ":" ~ key)`), anything under a name that
says a password, a token, a key, a signature or an authorization, a value the run was given under such a name
wherever it goes next (`cache.get("access_token")`'s answer, `access_token=…` in a form's answer, a secret
setting read as a number with `num()`), a value `settings.set` saves under a secret setting, and all of these
inside an error's message, are `•••`. So are the secrets a payment gateway or a courier declares in its own
`settings`, and those in what a console run answers. A secret the run learns late is hidden in what was recorded or
logged before it too (the shop's own log is written at once, with what was known by then). A value a script works out of a
secret in a way of its own (a digest, a cipher) is not known to be one: name the variable for what it holds. Recordings of live runs hold what those runs
saw, customers' data among it: they are kept 24 hours, the latest 20 per extension, then deleted. Recordings, the
run log and the records an extension keeps are shown only to staff with the full extensions right.

Every failure, recorded or not, says where it happened and what called it: the run log's message ends with
`(at price.ocs:4 in price, from main.ocs:6 in total)`, a failed test has its `stack`, and so does a console run.

**Seeing a view without a browser.** `POST /addons/extensions/<id>/preview` (the assistant's `extensions_preview`)
draws one of the extension's views as the shop would, from its saved files, enabled or not:

**Seeing it in a browser.** **Preview**, beside **Enable** on the extension's page, shows the same view in its sandboxed
frame, with its scripts and stylesheets from the saved files, at a phone's and a computer's width: once for each view an
example `shows`, and once without one. The frame may draw, measure and show a notice. `orillacart.api`, `cart.add`,
`cart.open`, `navigate`, `copy`, `save`, `keep`, `kept`, `frames.tell` and `media` do nothing there and are answered as refused, so a script that handles a refusal is
seen handling it. `orillacart.page` names no product and no category. The SVGs its stylesheets name show too.

```json
{ "kind": "site_block", "name": "tracking", "example": "two-parcels" }
```

- `kind` and `name` are those of `views.show` (§16, "Drawing a view in a test"), and so are `settings`, `query` and
  `arguments`, by the kind, and `product` for a product block. A page is asked as a manager opening it asks.
- `example` names one of the extension's examples: its settings, its time, and what the shop and other services answer.
  What it `shows` of the same view is given to it when the call gives nothing. Without an example the settings are
  empty and no request has an answer.
- The answer has the `html`, the handler's `data`, the requests it made (`http`), the example's answers nobody asked for
  (`unused`), what it would have changed or sent (`effects`), the `version` drawn, and `live`: whether customers have
  these files now.
- **It runs as a test does**, on made-up data alone: nothing of the shop's, nor the extension's stored records and
  settings, whatever a manager granted. The catalogue holds the product mockups. What it writes is undone.
- A view that fails says why and where. It is no failure of the extension's and is in no run log.

## 17. A complete example

A courier integration, the smallest useful version. The provider's endpoints are illustrative.

```
extension "dpd" {
  name: "DPD"
  version: "0.1.0"
  needs: { http: ["api.dpd.example"] }
}

on person_erased nothing

settings {
  username:  text   { label: "DPD user name", required: true }
  password:  secret { label: "DPD password", required: true, goes_with: ["username"] }
  sender_id: text   { label: "Sender client id", required: true }
  markup:    number { label: "Added to every quote", help: "In the shop's currency; 0 for none" }
}

shipping_method "dpd" {
  name: "DPD"

  fn quote(shipment, settings) {
    if shipment.country != "BG" { return [] }
    let answer = api("calculate", {
      sender: { clientId: settings.sender_id },
      recipient: { privatePerson: true, addressLocation: { siteId: site_of(shipment.postcode) } },
      service: { serviceIds: [2005, 2002] },
      content: { parcelsCount: len(shipment.items), totalWeight: shipment.weight },
    }, settings)
    let rates = []
    for calc in answer.calculations {
      if calc.error { continue }
      let price = money(str(calc.price.total)) + money(str(settings.markup ?? 0))
      let to_office = calc.serviceId == 2002
      rates = rates|merge([shipping.rate(str(calc.serviceId), to_office ? "DPD to an office" : "DPD to the door", price, 1, to_office)])
    }
    return rates
  }

  fn pickup_points(query, settings) {
    let answer = api("location/office", { siteId: site_of(query.postcode) }, settings)
    return answer.offices|map(fn(o) { return shipping.pickup_point(str(o.id), o.name, o.address.fullAddressString, o.workingTimeFrom ~ "–" ~ o.workingTimeTo) })
  }

  fn create_shipment(request, settings) {
    let answer = api("shipment", {
      sender: { clientId: settings.sender_id },
      recipient: {
        privatePerson: true,
        clientName: request.recipient_name,
        phone1: { number: request.phone },
        email: request.email,
        pickupOfficeId: request.pickup_point_id,
        address: request.pickup_point_id ? null : { siteId: site_of(request.postcode), streetName: request.street },
      },
      service: {
        serviceId: num(request.service),
        additionalServices: request.cash_on_delivery ? { cod: { amount: str(request.cash_on_delivery) } } : null,
      },
      content: { parcelsCount: request.parcels|length, totalWeight: request.contents.weight, contents: "Order " ~ request.reference },
      ref1: request.reference,
    }, settings)
    if answer.error { fail refused(answer.error.message) }
    return shipping.booked(answer.id, "https://www.dpd.example/track?n=" ~ answer.id, answer.parcels|map(fn(p) { return p.id }))
  }

  fn label(number, settings) {
    let answer = http.post("https://api.dpd.example/v1/print", {
      json: { userName: settings.username, password: settings.password, paperSize: "A6", parcels: [{ parcel: { id: number } }] },
    })
    if answer.status != 200 { fail unavailable("DPD could not print the label") }
    return shipping.label(answer.body, "application/pdf")
  }

  fn cancel_shipment(number, settings) {
    api("shipment/cancel", { shipmentId: number, comment: "Cancelled by the shop" }, settings)
    return true
  }

  fn track(number, settings) {
    let answer = api("track", { parcels: [{ id: number }] }, settings)
    let last = answer.parcels|first
    if last == null { return shipping.tracking("booked") }
    let status = last.operations|last
    if status.operationCode == "-14" { return shipping.tracking("delivered", status.description) }
    if status.operationCode == "-10" { return shipping.tracking("returned", status.description) }
    return shipping.tracking("on_the_way", status.description)
  }
}

# One call to the courier's JSON API, with the credentials added and errors turned into the shop's failures.
fn api(path, body, settings) {
  let answer = http.post("https://api.dpd.example/v1/" ~ path, {
    json: body|merge({ userName: settings.username, password: settings.password }),
    timeout: 5,
  })
  if answer.status >= 500 { fail unavailable("DPD answered " ~ answer.status) }
  if answer.status != 200 { fail error("DPD refused the request", answer.json) }
  return answer.json
}

# The courier wants its own site id for a town; the shop knows the postcode.
fn site_of(postcode) {
  let sites = { "1": 68134, "4": 56784, "9": 10135, "8": 7079, "5": 72624 }
  let site = sites[postcode|slice(0, 1)]
  if site == null { fail refused("No DPD site for postcode " ~ postcode) }
  return site
}
```

## 18. A block in a frame: a product carousel

A row of products the shopper moves with a swipe or the arrows, and buys from. Its files:

`main.ocs`:

```
extension "carousel" {
  name: "Product carousel"
  version: "1.0.0"
  needs: { assets: serve }
}

on person_erased nothing

fn card(product) {
  let on_sale = product.price != null and product.regular_price != null and money(product.price) < money(product.regular_price)
  return {
    id: product.id, name: product.name, url: product.url,
    image: product.image ? product.image.url : null,
    price: product.price == null ? "" : price.text(money(product.price)),
    was: on_sale ? price.text(money(product.regular_price)) : null,
    # One with prices from-to has choices to make first, on its own page.
    buyable: product.for_sale and product.in_stock and product.highest_price == null,
    sold_out: not product.in_stock,
  }
}

site_block "carousel" {
  title: "Product carousel"
  settings: {
    heading: text { label: "Heading" }
    count: number { label: "How many products", help: "10 when left empty, 24 at most." }
    category: category { label: "Only from this category" }
  }
  template: "carousel.html"
  assets: ["carousel.js", "carousel.css"]
  fn render(settings, context) {
    let listed = shop.catalog.list({ per_page: settings.count ?? 10, category_id: settings.category ?? null })
    return { heading: settings.heading ?? "", products: listed.products|map(fn(product) { return card(product) }) }
  }
}

test "a card says what the shopper can do" fn() {
  let shown = views.show("site_block", "carousel", { settings: { heading: "New in" } })
  assert "New in" in shown.html and "Desk lamp" in shown.html, shown.html
  let blanket = shown.data.products[1]
  assert blanket.buyable and blanket.was != null, "one on sale"
  assert not shown.data.products[2].buyable, "one with choices"
  assert shown.data.products[3].sold_out, "one sold out"
}
test "no more than were asked for" fn() {
  assert len(views.show("site_block", "carousel", { settings: { count: 3 } }).data.products) == 3
}
```

`templates/carousel.html`:

```html
<h2>{{ heading }}</h2>
<div class="row">
  <button type="button" id="back" aria-label="{{ "Earlier products" }}">‹</button>
  <ul id="track" tabindex="0">
    {{#products}}
    <li>
      <a href="{{ url }}">{{#image}}<img src="{{ image }}" alt="">{{/image}} {{ name }}</a>
      <p>{{ price }}{{#was}} <s>{{ was }}</s>{{/was}}</p>
      {{#buyable}}<button type="button" class="add" data-product="{{ id }}" aria-label="{{ "Add to cart" }}: {{ name }}">{{ "Add to cart" }}</button>{{/buyable}}
      {{#sold_out}}<p>{{ "Sold out" }}</p>{{/sold_out}}
    </li>
    {{/products}}
  </ul>
  <button type="button" id="on" aria-label="{{ "More products" }}">›</button>
</div>
```

`assets/carousel.css`:

```css
.row { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 12px; }
#track { display: flex; gap: 24px; margin: 0; padding: 4px; list-style: none; overflow-x: auto; scroll-snap-type: x mandatory; }
#track li { flex: 0 0 calc((100% - 72px) / 4); min-width: 0; scroll-snap-align: start; }
/* A fixed height: pictures of any shape make cards of one height. */
#track img { display: block; width: 100%; height: 200px; object-fit: contain; }
@media (max-width: 700px) {
  #track { gap: 12px; }
  #track li { flex-basis: calc((100% - 12px) / 2); }
  #track img { height: 130px; }
}
@media (prefers-reduced-motion: no-preference) { #track { scroll-behavior: smooth; } }
```

`assets/carousel.js`:

```js
const track = document.getElementById('track');
const back = document.getElementById('back');
const on = document.getElementById('on');
let size = null;

// Which arrow has somewhere to go.
function arrows() {
  if (!size) return;
  back.disabled = track.scrollLeft <= 8;
  on.disabled = track.scrollLeft >= size.scrollWidth - size.width - 8;
}
// Only the page knows how wide the row is: it is asked, and answers later.
async function look() {
  size = await orillacart.measure(track);
  arrows();
}
async function move(way) {
  await look();
  track.scrollTo({ left: Math.max(0, track.scrollLeft + way * size.width) });
}
back.addEventListener('click', () => move(-1));
on.addEventListener('click', () => move(1));
track.addEventListener('scroll', arrows);
window.addEventListener('resize', look);
look();

for (const button of document.querySelectorAll('button.add')) {
  button.addEventListener('click', async () => {
    button.disabled = true;
    const result = await orillacart.cart.add({ product_id: Number(button.dataset.product), quantity: 1 });
    button.disabled = false;
    orillacart.notice(result.ok ? 'It is in your cart.' : result.message, result.ok ? 'success' : 'error');
  });
}
```

`examples/new-in.json`:

```json
{
  "title": "A heading and three products",
  "shows": [{ "kind": "site_block", "name": "carousel", "settings": { "heading": "New in", "count": 3 } }]
}
```

It needs no permission to read the catalogue: `shop.catalog.list` gives what any shopper sees. The tests and the preview
draw it with the product mockups, so the one on sale, the one with choices and the sold-out one are looked at before
a customer meets them. What the scripts do in the frame (the arrows, the button) no test runs: look at it once,
in the owner's **Preview**.
