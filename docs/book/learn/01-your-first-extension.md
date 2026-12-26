# Lesson 1. Your first extension

**You will:** create an extension, read the small script it starts with, run a function, change it, and write a
test that proves it works.

**You need:** a shop you may experiment on, and a user who can open **Settings › Extensions**. You do not need to
have programmed before.

## What an extension is

OrillaCart does a great deal by itself, and what it does not do you can add. An *extension* is a small package of
text files written in the shop's own language, OrillaScript. The shop reads the files, checks them, and from then
on calls them when it needs them: for a shipping rate at checkout, for a page a shopper opens, when an order is
paid.

Two things make this safe to learn on a real shop:

- **A script cannot reach anything by itself.** It cannot read files, touch the database or call the internet
  unless it says so at its top and a manager agrees. A mistake stays inside the extension.
- **Nothing runs for shoppers until you enable it.** A new extension is a *draft*. You can write, run and test a
  draft all day; the shop does not call it.

## Create it

1. Open **Settings › Extensions** and press **New extension**.
2. Give it an **Id**, `first_steps`, and a **Name**, `First steps`. The id is how the shop tells extensions apart:
   lowercase letters, digits and underscores. The name is for people.
3. Press **Create**.

The shop opens the extension with one file in it, `main.ocs`, which already holds this:

```
extension "first_steps" {
  name: "First steps"
  version: "0.1.0"
  needs: { }
}

on person_erased fn() { return "nothing" }

fn hello(name) {
  return "Hello, " ~ name ~ "!"
}
```

Above the editor a notice says **The scripts compile.** That is the shop's check: it has read the file and found
nothing wrong.

## Read it

The file has three things in it.

**The `extension` block** comes once in every extension. It repeats the id, gives the name and a version, and
lists what the extension `needs`: its permissions. Ours needs nothing, so the braces are empty. When you later
write a script that reads orders, this is where it will say so, and the shop will ask a manager to agree before
it runs.

**What it keeps of people.** `on person_erased fn() { return "nothing" }` is the extension's promise that it keeps nothing
about anybody. When a customer asks to be forgotten, the shop has to know that every extension forgot them too, so no
extension can be enabled without this line. Leave it as it is; Lesson 11 shows what to write when you do keep something.

**A function.** `fn hello(name) { … }` makes a function called `hello` that takes one thing, which it calls
`name`, and gives something back with `return`. The `~` joins pieces of text. So `hello("Ana")` gives back
`Hello, Ana!`.

Three small rules you have already seen at work:

- A line is one instruction. There are no semicolons.
- Braces `{ }` hold what belongs together.
- Text stands in double quotes. A `#` starts a comment, which the shop ignores to the end of the line.

## Run it

Further down the screen is the **Console**. It runs one function of the extension with whatever you give it.

1. In **Function**, type `hello`.
2. Under **Arguments (JSON list)**, type `["Ana"]`. The square brackets are a list: one item for each thing the
   function takes, in order.
3. Press **Run**.

The console answers `"Hello, Ana!"`, and says how much of its allowance the run used. Every run has an allowance
of time and work, so a script that goes round in circles is stopped instead of slowing the shop.

Try `["world"]`. Then try `[]` and read what the shop says: `hello expects 1 argument, 0 given`. A function is
called with as many things as it takes, and the message says so in plain words. Reading these messages is most of
learning the language.

## Change it

Add a second function under the first. This one works with a price:

```
fn with_gift_wrap(price) {
  let wrap = money("2.50")
  return price + wrap
}

fn wrapped(name, price) {
  return { product: name ~ " (gift wrapped)", price: with_gift_wrap(price) }
}
```

Press **Save file**, and run `with_gift_wrap` with `[10]`. The console answers `"12.5000"`: ten plus the wrap, as
money, which the shop keeps exact to four decimals. (Lesson 2 shows how to print it the way a shopper reads it.)

Four new things are in these lines:

- `let wrap = …` makes a *variable*: a name for a value, so you can use it below. A name must be made with `let`
  before it is used.
- `money("2.50")` is an amount of money. Prices in a shop are never plain numbers: money is exact, knows its
  currency, and adds up without the rounding surprises that numbers with decimals bring. Lesson 2 is about it.
- One function may call another. `wrapped` calls `with_gift_wrap`.
- `{ product: …, price: … }` is a *map*: several values under names, given back as one thing. Run `wrapped` with
  `["Mug", 10]` to see one. Lesson 4 is about maps and lists.

Now break it on purpose. Change `price + wrap` to `price + wrapp` and press **Save file**. The notice turns into a
*finding*, `Unknown name "wrapp"`, with its line and column. An extension with a finding cannot be enabled,
which is the point: a spelling mistake is caught here, at your desk, and not at a shopper's checkout. Put it back.

## Test it

Running a function by hand shows that it works today. A *test* is a few lines that check it for you, every time.
Add this at the bottom of the file:

```
fn with_gift_wrap(price) {
  return price + money("2.50")
}

test "gift wrap adds two fifty" {
} fn() {
  assert with_gift_wrap(money("10")) == money("12.50")
  assert with_gift_wrap(money("0")) == money("2.50"), "wrapping nothing still costs the wrap"
}
```

(The function is repeated here only so the example stands by itself; in your file it is already there.)

A test has a name in quotes, a pair of braces for what it pretends (nothing yet), and a function with `assert`
lines. Each `assert` says "this must be true"; the text after the comma is what to show if it is not.

Press **Save file**, then **Run tests** in the Console. The shop runs every test in the extension and reports each
one as ok or failed. Change `12.50` to `13` and run them again to see a failure and how it is told; then put
it back.

Tests run whether the extension is enabled or not, and they never touch the real shop.

## What you have learned

- An extension is a package of `.ocs` files, created on **Settings › Extensions**. It starts as a draft, which the
  shop does not call.
- The `extension` block names it and lists the permissions it `needs`.
- `fn name(things) { … return value }` makes a function; `let` makes a variable; `~` joins text; `money("…")` is
  an amount.
- **Save file** checks the scripts and shows findings with their lines. Findings must be gone before an extension
  can be enabled. Opening another file, adding one or going back with changes not saved asks first; **Add file**
  with the name of a file the extension has opens that file, never empties it.
- The **Console** runs one function with the arguments you type. **Run tests** runs the extension's own tests.

## Exercises

1. Write `fn shout(text)` that gives back the text followed by three exclamation marks. Run it from the Console.
2. Write `fn total(price, quantity)` that gives back the price times the quantity. (`*` multiplies, and money
   times a number is money.) Write a test for it with two `assert` lines.
3. Call `hello` with a number, `[42]`, and with two names, `["Ana", "Ben"]`. Which one works, and what does the
   shop say about the other?
4. Remove the closing brace of a function and save. Read the finding. Where does the shop think the mistake is,
   and why there?

Next: Lesson 2, *Values: numbers, text and money*.
