# Lesson 2. Values: numbers, text and money

**You will:** work with the three kinds of value a shop script handles most, learn why a price is never a plain
number, and print an amount the way a shopper reads it.

**You need:** the `first_steps` extension from Lesson 1. Add each example to `main.ocs`, press **Save file**, and
run it from the **Console**. What the console answers is shown after each example as `→`.

## Numbers

```
fn sums() {
  return [7 + 2, 7 - 2, 7 * 2, 7 / 2, 7 // 2, 7 % 2, 2 ** 10]
}
```

→ `[9, 5, 14, 3.5, 3, 1, 1024]`

`+ - * /` are what you expect. `//` divides and drops what is left over, `%` gives what is left over, and `**`
raises to a power. The square brackets make a *list*, which here is only a way to give back several answers at
once.

## Text

Text stands in double quotes. `~` joins pieces, and a `|` hands a value to a *filter*, a small tool that gives
back a changed copy:

```
fn texts() {
  return ["shop"|upper, "  mug "|trim, "mug"|capitalize, "red,green"|split(","), len("héllo")]
}
```

→ `["SHOP", "mug", "Mug", ["red", "green"], 5]`

To put values inside a text, write them in `#{ }`:

```
fn stock_line(name, pieces) {
  return "#{name}: #{pieces} left"
}
```

Run it with `["Mug", 12]` → `"Mug: 12 left"`

### A text is not a number

A setting typed into a form and an answer from another service arrive as text, even when they look like numbers.
The shop does not guess:

```
fn bad_sum() {
  return "3" + 4
}
```

→ the run fails: `"+" needs a number, not the text "3": num() makes a number of it`

The message names the cure. `num("3") + 4` is `7`, and `str(5)` goes the other way, from a number to text.

## Money

Here is the reason a shop script has money as a kind of its own:

```
fn decimals() {
  return [0.1 + 0.2, money("0.10") + money("0.20")]
}
```

→ `[0.30000000000000004, "0.3000"]`

Numbers with decimals are stored in a way that cannot hold a tenth exactly, on every computer and in every
language. A cent off on one order line becomes a wrong invoice. `money("…")` is exact to four decimals, so
**every amount in a script is money, made from text**: `money("19.90")`, never `19.9`.

What you can do with it:

```
fn moneys() {
  let price = money("19.90")
  return [price * 3, price - money("5"), price + 1, price / 3, price > 10]
}
```

→ `["59.7000", "14.9000", "20.9000", "6.6333", true]`

- Money times or divided by a number is money. Money plus or minus money is money.
- `price + 1` adds one of the currency. Comparing with a number works too: `price > 10`.
- Money times money is an error (what would "euros squared" be?), and money divided by money is a plain number:
  how many times one goes into the other.
- Two currencies are never mixed. `money("5", "EUR") + money("5", "USD")` fails with
  `"+" cannot take money in EUR and money in USD: convert one first`.

### Rounding and printing

The console shows money with all four decimals, which is how the shop keeps it. For people, choose:

| Write | Get | Use it for |
| --- | --- | --- |
| `price\|round(2)` | money rounded to cents | an amount you will go on calculating with |
| `price\|number(2)` | the text `"19.90"`, with thousands separated | showing it to a person |
| `price\|amount` | the text `"19.90"`, plain | sending it to another service |

A function that adds tax and rounds once, at the end:

```
fn with_vat(net, percent) {
  return (money(net) * (1 + percent / 100))|round(2)
}

fn price_tag(name, price) {
  return "#{name}: #{money(price)|number(2)}"
}
```

Run `with_vat` with `["19.99", 20]` → `"23.9900"`, and `price_tag` with `["Mug", 8]` → `"Mug: 8.00"`.

The brackets in `with_vat` matter: a filter takes what stands right before it, so without them only the `100`
would be rounded.

## Nothing: `null`

A value that is not there is `null`. Reading something missing is not an error; it gives `null`, and `??` says
what to use instead:

```
fn note_of(order) {
  return order.note ?? "no note"
}

fn buyer_of(order) {
  return order.customer.name ?? "guest"
}
```

Run `buyer_of` with `[{"note": null}]` → `"guest"`. There is no customer at all in what you gave, and the script
still answers. This makes scripts short: you do not check every step of the way.

## What counts as true

Lesson 3 uses `if`, which asks "is this true?". These count as false: `null`, `false`, `0`, an amount of nothing,
the empty text `""` and an empty list or map. Everything else is true, and that includes the text `"0"`: it is a
text with something in it.

## What you have learned

- `+ - * / // % **` on numbers; `~` and `#{ }` to build text; filters after `|`.
- Text that looks like a number is still text: `num()` and `str()` convert.
- Every amount is `money("…")`. It is exact, it knows its currency, and currencies do not mix.
- `|round(2)` to keep calculating, `|number(2)` for people, `|amount` for other services.
- A missing value is `null`, and `a ?? b` means "`a`, or `b` if there is none".

## Exercises

1. Write `fn discounted(price, percent)` that takes a price as text and gives back the money after the discount,
   rounded to cents. `["80", 15]` should give `"68.0000"`.
2. Write `fn per_piece(total, pieces)` that gives the price of one piece as text for a person, such as `"3.33"`.
3. What does `money("10") / money("4")` give, and why is the answer not money?
4. Write `fn initials(first, last)` that gives `"A.B."` for `["ana", "botev"]`. (A text followed by `[0]` is its
   first character.)
5. Run `fn odd() { return "100" > "20" }`. Explain the answer, then fix the function so it compares numbers.

Next: Lesson 3, *Deciding and repeating*.
