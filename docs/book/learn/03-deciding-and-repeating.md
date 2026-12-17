# Lesson 3. Deciding and repeating

**You will:** make a script choose between answers with `if`, go through many things with `for`, repeat until
something holds with `while`, and see what the shop does with a script that never stops.

## Deciding: `if`

A shop charges less for shipping on larger orders:

```
fn band(total) {
  if total >= 100 {
    return "free"
  } elif total >= 50 {
    return "reduced"
  } else {
    return "standard"
  }
}
```

Run it with `[120]`, `[60]` and `[10]` → `"free"`, `"reduced"`, `"standard"`.

The shop reads from the top and takes the first branch whose question is true. `elif` ("else, if") asks another
question; `else` takes whatever is left. You may have as many `elif` branches as you need, and none of them is
required.

Questions are built from comparisons, `== != < <= > >=`, joined with the words `and`, `or` and `not`:

```
fn may_ship(country, weight) {
  return country in ["BG", "RO", "GR"] and not (weight > 30)
}
```

Two things differ from other languages, and the shop tells you by name if you write them out of habit: "equals"
is `==` (one `=` assigns), and the joining words are words, not `&&`, `||` and `!`.

### A choice in one line

When both answers are short, `question ? this : that` reads well:

```
fn shipping(total) {
  return total >= 100 ? money("0") : money("4.90")
}
```

## Repeating over things: `for`

`for` takes the items of a list one at a time:

```
fn count_heavy(weights, limit) {
  let heavy = 0
  for weight in weights {
    if weight > limit { heavy = heavy + 1 }
  }
  return heavy
}
```

Run it with `[[1, 12, 30, 4], 10]` → `2`

Note `heavy = heavy + 1`. A variable is made once with `let`, and changed afterwards without it. There is no
`heavy += 1` and no `heavy++`; the shop refuses both and says what to write.

Over a *map* (names with values), `for` gives you both the name and the value:

```
fn describe(stock) {
  let lines = []
  for name, pieces in stock {
    lines[len(lines)] = "#{name}: #{pieces}"
  }
  return lines
}
```

Run it with `[{"mugs": 12, "lamps": 3}]` → `["mugs: 12", "lamps: 3"]`

`lines[len(lines)] = …` adds an item at the end of a list: `len(lines)` is how many it has, which is the place
just after the last one.

To repeat a number of times, loop over a range. `1..5` is the list 1, 2, 3, 4, 5:

```
fn squares(n) {
  let out = []
  for i in 1..n { out[len(out)] = i * i }
  return out
}
```

Run it with `[5]` → `[1, 4, 9, 16, 25]`

### Leaving early, and skipping

`break` leaves the loop. `continue` skips to the next item.

```
fn first_over(prices, limit) {
  let found = null
  for price in prices {
    if price <= limit { continue }
    found = price
    break
  }
  return found
}
```

Run it with `[[3, 8, 15, 40], 10]` → `15`, and with `[[3, 8], 10]` → `null`

### Where a variable lives

A variable belongs to the braces it was made in. This is why `found` above is made *before* the loop: made
inside it, it would be gone when the loop ends, and the `return` would not know it. When a branch or a loop must
set something you need afterwards, make it first, with `let name = null`.

## Repeating until: `while`

`while` repeats as long as its question is true. Use it when you do not know in advance how many times:

```
fn halvings(amount) {
  let times = 0
  while amount > 1 {
    amount = amount / 2
    times = times + 1
  }
  return times
}
```

Run it with `[100]` → `7`

## A loop that never ends

Sooner or later everyone writes one:

```
fn forever() {
  let n = 0
  while true { n = n + 1 }
  return n
}
```

Run it. The console answers `The script was stopped: The script ran more than 100000 steps`.

Every run has a *budget*: 100 000 steps (each pass of a loop and each call is one), two seconds, and limits on
memory and on calls to the shop. A script that uses its budget up is stopped, and the shop goes on. You cannot
hang a checkout by mistake. The budget is generous for anything done while a shopper waits; slow work belongs in
the background, which is Lesson 12.

## What you have learned

- `if … elif … else` takes the first branch that is true; `a ? b : c` is the short form.
- `and`, `or`, `not`; `==` to compare; `in` to ask whether a list holds a value.
- `for item in list`, `for name, value in map`, `for i in 1..n`; `break` and `continue`.
- `while question { … }` repeats until the question is false.
- A variable lives in its braces: make it before the block when you need it after.
- A run has a budget, and a runaway script is stopped.

## Exercises

1. Write `fn grade(points)` that answers `"gold"` from 1000 points, `"silver"` from 300, and `"bronze"` below.
2. Write `fn total_weight(weights)` that adds up a list of numbers with a `for` loop. (Lesson 4 shows a shorter
   way; write the loop first.)
3. Write `fn in_stock(stock)` that takes a map such as `{"mugs": 12, "lamps": 0}` and gives back the list of
   names with more than zero pieces.
4. Write `fn doublings(amount, target)` that says how many times an amount must double to reach a target.
   What happens if you call it with an amount of `0`, and how would you guard against it?
5. Move `let found = null` in `first_over` inside the loop and save. Read the finding. Why does the shop object?

Next: Lesson 4, *Lists, maps and filters*.
