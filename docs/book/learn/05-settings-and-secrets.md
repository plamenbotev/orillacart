# Lesson 5. Settings and secrets

**You will:** let the shop's owner choose how your extension behaves without touching its code, keep a password
safe, and test what the extension does under different settings.

## Why settings

In Lesson 1 the price of gift wrap was written into the script. When the owner wants to charge three instead of
two fifty, someone has to edit code. Anything the owner should decide belongs in a *setting*: a field on the
extension's screen, which the script reads.

A rule of thumb: **a choice of the shop is a setting; a fact of the world is a constant.** The price of wrapping
is a setting. The number of days in a week is not.

## Declare them

Add a `settings` block to `main.ocs`, under the `extension` block:

```
settings {
  greeting:   text    { label: "Greeting", help: "Said before the shopper's name" }
  mode:       choice  { label: "Tone", of: { quiet: "Quiet", loud: "Loud" } }
  wrap_price: text    { label: "Price of gift wrap", help: "For example 2.50" }
  free_from:  number  { label: "Free wrapping from this many pieces" }
  offered:    boolean { label: "Offer gift wrap" }
}
```

Each line is a name, a kind, and what the owner sees. The kinds:

| Kind | The owner gets | The script reads |
| --- | --- | --- |
| `text` | a text field | text |
| `number` | a number field | a number |
| `boolean` | a checkbox | `true` or `false` |
| `choice` | a list to pick from (`of`) | the picked value, such as `"loud"` |
| `secret` | a field shown as dots | text (see below) |

Every kind takes `label`, `help`, and `required: true` for one that must be filled.

Press **Save file**. The extension's **Settings** section now shows the five fields. The owner fills them and
presses **Save settings**.

The price is a `text` setting on purpose. Lesson 2 said that money is made from text, never from a number with
decimals, and a setting is where that matters first.

## Read them

`settings.get("name")` gives the value, or `null` when the owner has left it empty. So always say what happens
then, with `??`:

```
settings {
  greeting: text { label: "Greeting" }
  mode: choice { label: "Tone", of: { quiet: "Quiet", loud: "Loud" } }
  wrap_price: text { label: "Price of gift wrap" }
}

fn wrap_price() {
  return money(settings.get("wrap_price") ?? "2.50")
}

fn greet(name) {
  let text = (settings.get("greeting") ?? "Hello") ~ ", " ~ name
  return settings.get("mode") == "loud" ? text|upper ~ "!" : text
}
```

Run `greet` with `["Ana"]` → `"Hello, Ana"`

That answer may surprise you if you have just filled in the settings. **A draft runs with nothing granted: no
permissions and no settings.** The console of a draft shows what your code does on its own, which here means the
fallbacks after `??`. What it caches or sets there is kept for that run alone. The settings you saved take effect when the extension is enabled.

So how do you try a setting before enabling? With a test.

## Test under settings

A test's first pair of braces says what it pretends. Give it settings there:

```
settings {
  greeting: text { label: "Greeting" }
  mode: choice { label: "Tone", of: { quiet: "Quiet", loud: "Loud" } }
}

fn greet(name) {
  let text = (settings.get("greeting") ?? "Hello") ~ ", " ~ name
  return settings.get("mode") == "loud" ? text|upper ~ "!" : text
}

test "greets as the owner set it" {
  settings: { greeting: "Welcome", mode: "loud" }
} fn() {
  assert greet("Ana") == "WELCOME, ANA!"
}

test "greets politely when nothing is set" {
} fn() {
  assert greet("Ana") == "Hello, Ana"
}
```

Press **Run tests**. Both are ok. You have now checked two shops' worth of configuration without changing the
real one, and the second test protects every shop where the owner never opens the settings at all.

## Secrets

A password or an API key for another service is a `secret`:

```
settings {
  account: text   { label: "Account number", required: true }
  api_key: secret { label: "API key", required: true, goes_with: ["account"] }
}
```

The shop treats a secret differently from every other setting:

- It is stored sealed, and shown as dots. Nobody reads it back from the screen.
- It never appears in a log, an error message or the console's answer; it is written as `•••`.
- `goes_with` names the settings that say *whose* key it is. If someone changes the account number, the saved key
  is forgotten and must be typed again. Without this, a person who can edit settings could point your key at an
  account of their own.

Write `goes_with: []` for a key that belongs to nothing else. If you leave `goes_with` out, the shop plays safe:
the key is forgotten when any other setting changes, and the check points it out to you.

## Settings a script saves

`settings.set("name", value)` saves a declared setting from the script, checked as if the owner had typed it. It
is for what the script learns and must remember: a token it renewed, the day it last synchronised. It is not a
place to keep data; Lesson 11 covers that.

## What you have learned

- A `settings` block declares fields; the owner fills them under the extension's **Settings**.
- `text`, `number`, `boolean`, `choice` and `secret`; each with `label`, `help`, `required`.
- `settings.get("name") ?? fallback`: always decide what an empty setting means.
- A draft runs with no settings. Test settings with `settings: { … }` in a test.
- A `secret` is sealed, hidden everywhere, and tied to the settings named in `goes_with`.

## Exercises

1. Add a `boolean` setting `offered` and a function `wrap_offered()` that answers `false` when it is unset.
   Write two tests for it.
2. Add a `number` setting `free_from` and a function `wrap_for(pieces)` that gives `money("0")` from that many
   pieces and `wrap_price()` below. Decide what it does when `free_from` is empty, and test your decision.
3. Mark `greeting` as `required: true`, save, and look at the Settings section. What changed for the owner?
4. Declare a `secret` without `goes_with` and save. Read what the check says.
5. A colleague suggests a setting "VAT rate of Bulgaria". Is that a choice of the shop or a fact of the world?
   Where should it come from? (Keep the question in mind for Lesson 14.)

Next: Lesson 6, *When things go wrong*.
