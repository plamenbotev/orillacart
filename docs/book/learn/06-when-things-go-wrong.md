# Lesson 6. When things go wrong

**You will:** stop a script on purpose with the right kind of failure, catch a failure and carry on, and learn
what the shop does with an extension that keeps failing.

## Three ways to say no

Things go wrong for different reasons, and the shop reacts differently to each. A script says which one it is:

| Write | It means | The shop |
| --- | --- | --- |
| `fail refused("…")` | "I understood, and the answer is no." | shows the message to whoever asked; counts nothing against you |
| `fail unavailable("…")` | "I cannot answer right now." | hides the option or tries again later; counts nothing against you |
| `fail error("…")` | "Something is wrong with me." | logs it under the extension and counts it |

A shopper in a country you do not deliver to is *refused*. A courier whose service is down is *unavailable*. An
answer you never expected is an *error*. Choosing well matters: the first two are ordinary life, and only the
third tells the owner that the extension needs attention.

```
fn share(total, people) {
  if people < 1 { fail refused("Share between at least one person") }
  return (money(total) / people)|round(2)
}
```

Run it with `[100, 3]` → `"33.3300"`. Run it with `[100, 0]`: the console shows the failure, with its kind
`refused` and your message.

Write the message for the person who will read it. "Share between at least one person" tells them what to do;
"invalid input" does not.

## Failing where the value is missing

`fail` can stand wherever a value can. With `??` it reads as "this, or else stop":

```
fn rate(country) {
  let rates = { BG: money("4"), DE: money("9") }
  return rates[country] ?? fail refused("We do not deliver to " ~ country)
}
```

Run it with `["BG"]` → `"4.0000"`, and with `["FR"]` → refused, `We do not deliver to FR`.

## Errors you did not write

Anything the shop cannot do is an error by itself:

```
fn divide(a, b) {
  return a / b
}
```

Run it with `[1, 0]` → the run fails with kind `error`: `Division by zero`. So does adding text to a number
(Lesson 2), calling something that does not exist, or mixing two currencies.

## Catching

`try` runs some lines; if they fail, `catch` gets the failure and the script goes on:

```
fn rate(country) {
  let rates = { BG: money("4"), DE: money("9") }
  return rates[country] ?? fail refused("We do not deliver to " ~ country)
}

fn rate_or_reason(country) {
  try {
    return rate(country)
  } catch e {
    return { kind: e.kind, message: e.message }
  }
}
```

Run it with `["FR"]` → `{ "kind": "refused", "message": "We do not deliver to FR" }`

What is caught, here called `e`, is a map with three things: `kind` (`refused`, `unavailable`, `error` or
`assertion`), `message`, and `data`, which is whatever extra the failure carried:
`fail error("Unexpected answer", { status: 418 })`.

Catch a failure when you have something better to do than stop: try a second courier, use yesterday's exchange
rate, answer with a default. Do not catch a failure only to hide it. A script that swallows its errors looks
healthy while it gives wrong answers, and that is worse than stopping.

One thing cannot be caught: a budget used up (Lesson 3). A script that has run out of time is not given more.

## Testing that something fails

A test for a refusal expects the failure:

```
fn rate(country) {
  let rates = { BG: money("4"), DE: money("9") }
  return rates[country] ?? fail refused("We do not deliver to " ~ country)
}

test "a country without a rate is refused" {
} fn() {
  try {
    rate("FR")
    assert false, "FR should have been refused"
  } catch e {
    assert e.kind == "refused"
    assert e.message == "We do not deliver to FR"
  }
}
```

The line `assert false, …` is reached only if `rate("FR")` did *not* fail, and then the test fails with your
message. This small pattern is worth remembering: it is how you test every "no".

## What the shop does about errors

- A **refusal** or an **unavailable** is shown or retried, and forgotten.
- An **error** is logged. You find it under the extension's **Recent runs**, with the function, the line, and how
  much of the budget the run used.
- The owner is told: **Home** says that an extension failed, its page lists which functions did in the last week,
  and an email goes to the site's address, once a day at most.

The shop never switches the extension off by itself. A function that fails is left out where it fails, and the
extension's other functions go on. If anyone could stop it by making it fail, a visitor who found the one input your
script breaks on could take a payment method out of the whole shop.

The exceptions are a `cart_rule` and the `check` of a checkout field. They are there to say no, so a cart they could
not check is not ordered.

## What you have learned

- `refused` for a plain no, `unavailable` for not now, `error` for a fault of the extension.
- `value ?? fail refused("…")` stops where a value is missing.
- `try { … } catch e { … }`, with `e.kind`, `e.message` and `e.data`.
- Catch to do something better, never to hide.
- A test expects a failure with `try`, `assert false` after the call, and asserts in the `catch`.
- An extension that fails stays enabled, and the owner is told which functions failed.

## Exercises

1. Write `fn stock_for(stock, name)` that gives the pieces under that name in a map, and refuses with a helpful
   message when the name is not there. Test both cases.
2. Write `fn cheapest_rate(countries)` that takes a list of countries and gives the lowest `rate`, skipping the
   ones that are refused. What should it do when every one of them is refused?
3. `fail "text"` without a kind is the same as one of the three. Find out which, with `try` and `e.kind`.
4. Change `rate_or_reason` so that it catches only refusals and lets every other failure through. (Inside a
   `catch`, `fail error(e.message, e.data)` fails again.)
5. In your own words: why is a courier's server being down `unavailable` and not `error`? What would happen to
   the shop's checkout after ten such failures if you chose wrongly?

Next: Lesson 7, *A shipping method*.
