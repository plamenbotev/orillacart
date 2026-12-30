# Lesson 16. Testing and debugging

**You will:** gather everything a test can do into one picture, read a failure and find its cause, step through
a run line by line, backwards as well as forwards, and record what really happens in the live shop.

**You need:** the lessons before this one. Nothing new is built here; this lesson is about working well.

## Everything a test can be given

You have met these one at a time. Together:

| In the test's braces | Does | Lesson |
| --- | --- | --- |
| `settings: { key: value }` | the settings the test's own calls read | 5 |
| `now: "2026-12-01 10:00:00"` | the clock: `time.today()` and `time.now()` stand still there | 11 |
| `http: { "POST https://…": { status, json } }` | answers calls to other services; nothing leaves the shop | 13 |
| `shop: { "shop.orders.find": { … } }` | answers reads of the shop | 12, 14 |

And what happens to what a test does:

| The test | The shop |
| --- | --- |
| creates or changes records and fields | really does it, and **undoes it** when the test ends |
| makes a product, a customer, an order (in its own body) | the same: real, then undone; never emailed or invoiced |
| calls `jobs.push` | records the job; nothing is queued |
| calls `shop.email.send` or `send_own` | holds the mail; nothing is sent |
| reads the shop's customers, orders, products or your records | finds only what the test made; `shop.catalog.list` gives eight made-up products |
| reads the saved settings | cannot: it sees only its own `settings` |

A test's result lists the requests it made, the jobs it pushed and the things it created, so you can check what
it *would have* done.

```
fn parcel_weight(items) {
  let total = 0
  for item in items {
    total = total + weight_of(item)
  }
  return total
}

fn weight_of(item) {
  return num(item.weight ?? 0) * item.quantity
}

test "weights add up" fn() {
  assert parcel_weight([{ weight: "1.5", quantity: 2 }, { weight: null, quantity: 1 }]) == 3
}
```

## What to test

You cannot test everything, and you do not need to. Test these, in this order:

1. **Every "no".** Each `fail refused`, each rule that rejects something. They are what protect the shop, and
   they are what breaks silently.
2. **Every edge of a rule.** If the bulk price starts at 10 pieces, test 9 and 10. Mistakes live at the edge.
3. **Each kind of answer from outside.** Works, is down, says no (Lesson 13).
4. **Twice.** Everything that runs in the background, called two times (Lesson 12).
5. **One whole path.** A real order through your rules (Lesson 8), to prove the pieces meet.

What makes a good test:

- **Its name says what should be true**: "ten pieces pay a tenth less", not "test 3". When it fails, the name is
  the first thing you read.
- **It gives its `assert` a message** when the reason is not obvious: `assert total == money("90"), "the total is "
  ~ total`. The message is what you get instead of a debugger.
- **It gives the code something to read.** It makes what it needs, or answers the read itself: nothing of the shop is
  there.
- **It tests one thing.** Three small tests tell you more than one large one, because each failure points at one
  cause.

## A situation in a file, and what it looks like

Two tests often need the same pretend answers. Write them once, in a file of the extension: `examples/<name>.json`.
A test takes it with `example`, and what the test writes itself goes over it.

```json
{
  "title": "Two parcels on the way",
  "now": "2026-12-25 10:00",
  "http": [
    {
      "request": { "method": "GET", "url": "https://api.carrier.example/parcels" },
      "response": { "json": { "parcels": [{ "code": "A1" }, { "code": "B2" }] } }
    }
  ],
  "shows": [{ "kind": "site_block", "name": "parcels" }]
}
```

```
test "the block lists both parcels" { example: "two-parcels" } fn() {
  let shown = views.show("site_block", "parcels")
  assert "A1" in shown.html and "B2" in shown.html
}
```

`views.show` draws one of your views as the shop would and gives you its `html` and the `data` your handler answered.
The views under `shows` are drawn on every test run without a test of yours: if one breaks in that situation, the run
says so. So the least a view needs is an example that shows it.

## Reading a failure

Suppose `weight_of` had been written without `num()`:

```
fn weight_of(item) {
  return item.weight * item.quantity
}
```

**Run tests** then reports for "weights add up":

> "*" needs a number, not the text "1.5": num() makes a number of it
>
> main.ocs, line 15

and where the run stood when it failed, innermost first (the line numbers are those of our file, which begins
with the `extension` block):

| Function | File | Line |
| --- | --- | --- |
| `weight_of` | main.ocs | 15 |
| `parcel_weight` | main.ocs | 9 |
| `test "weights add up"` | main.ocs | 19 |

Read a failure in this order:

1. **The message.** The shop's messages are written to be read: this one says what is wrong, with which value,
   and how to repair it.
2. **The first line of the list.** That is where it happened.
3. **The lines below.** That is how the run got there. The mistake is often not where the failure is, but in a
   caller that handed over the wrong thing.

The same information is on every failure outside tests too. In **Recent runs** the message of a failed run ends
with its place: `(at main.ocs:15 in weight_of, from main.ocs:9 in parcel_weight)`.

## Stepping through a run

When reading is not enough, watch the run. Next to each test, and in the **Console**, there is a **Debug**
button.

The shop's debugger is unusual, and better for it: **it never pauses anything.** It runs the function to the end,
*recording* every line it reached and the value of every variable there. Then you walk through the recording, at
your own pace, in both directions.

| Button | Moves |
| --- | --- |
| **Step in** | to the next line, entering a function that is called |
| **Step over** | to the next line of this function, running calls in one go |
| **Step out** | to where this function returns |
| **Step back**, **Step back over** | the same, backwards |

Beside the code you see:

- **Variables**: every name and its value at this step.
- **Call stack**: which function called which, as in the table above.
- **Breakpoints**: click beside a line to **Add a breakpoint here**, then run to it, forwards or backwards.

Being able to go back changes how you look for a mistake. You do not have to guess where to stop before the
problem. Go to the end, where the wrong value is, and step *back* until you see where it became wrong.

For our broken function, the recording shows, step by step:

| Line | What | Variables |
| --- | --- | --- |
| 7 | `let total = 0` | `items` |
| 8 | `for item in items` | `items`, `total: 0` |
| 9 | `total = total + weight_of(item)` | `item: { weight: "1.5", quantity: 2 }` |
| 15 | in `weight_of` | `item: { weight: "1.5", quantity: 2 }` |
| 15 | the error | |

At line 15 the variables show `weight: "1.5"` in quotation marks. It is text. There is the cause, without a
single guess.

### Marking a value

`debug(value)` marks a value in the recording and gives it straight back, so it can stand anywhere:

```
fn weight_of(item) {
  return debug(num(item.weight ?? 0)) * item.quantity
}
```

The recording of a run with one item now holds, at line 15, *debug: 1.5*, then the returns: 3 from `weight_of`
and 3 from `parcel_weight`. In the live shop, where nothing is recorded, `debug()` does nothing but hand its
value on. You may leave it in.

Secrets are hidden in a recording as everywhere else: a secret setting's value is `•••` wherever it appears.

## What really happens in the shop

A test is your idea of what the shop will send you. Sometimes the idea is wrong: the weight is text, the country
is lower case, a field is missing for guests. To see the real thing, record it.

In the extension's **Recordings** section, under **Record the next real runs**, say which runs you want, for
example `shipping_method post` or `on order_paid`, and press **Start recording**. The shop records the next runs
of those handlers as real shoppers cause them, up to 20 runs in up to an hour, and stops by itself. Then open a
recording and step through it exactly as above.

This is the fastest way to answer "what is in `shipment`?" or "what does the event give me?": look at a real one.

Because a live recording holds what shoppers typed, it is personal data. The shop keeps recordings for 24 hours
and then deletes them. Record what you need, look, and press **Stop recording**.

## The three places to look

When something does not work, look here, in this order:

| Place | Tells you |
| --- | --- |
| The findings beside the editor | what does not compile, what will be taken out of a template, and what would not work once it runs. An extension with a finding cannot be enabled. |
| **Recent runs** | every run of every handler: what ran, when, how it ended, how much of the budget it used, and its `log` lines |
| **System › Background jobs** | whether a job is waiting, failed, or was never pushed |

And three situations that confuse everyone once:

- **"I changed the code and nothing changed."** An enabled extension runs the files it was enabled with
  (Lesson 7). Press **Enable the new files**. The Console of an enabled extension runs the enabled files too: a
  function you have just added answers *The extension has no top-level function …* until you do.
- **"It works in my test and not in the shop."** The test gave it settings; the shop's are different or empty.
  Or the test's pretend answer does not look like the real one. Record a real run.
- **"My method vanished from checkout."** It failed, and the shop left it out (Lesson 7). **Recent runs** has the
  message.

## A method for finding a mistake

1. **Make it fail on purpose.** Write a test that shows the mistake. If you cannot, you do not understand it
   yet; record a real run and look.
2. **Read the failure**: message, place, callers.
3. **Make the failing piece smaller.** Call the inner function from the Console with the values from the
   recording.
4. **Repair the cause, not the place.** If `weight_of` got text, should it convert, or should its caller never
   have passed text?
5. **Keep the test.** It now guards against the mistake coming back. This is why a fix always comes with the
   test that failed before it.

## What you have learned

- A test can be given `settings`, `now`, `http` and `shop`; what it writes is undone, and what it would send is
  recorded.
- An example file holds a situation for several tests, and names the views to draw in it; `views.show` draws one in a
  test.
- Test every refusal, every edge, every kind of outside answer, everything twice, and one whole path.
- A failure gives the message, the place, and the callers: read them in that order.
- **Debug** records a run; step through it forwards and backwards, with **Variables** and the **Call stack**.
- `debug(value)` marks a value in a recording and is harmless in the live shop.
- **Record the next real runs** shows what the shop really hands your handlers.
- Look at the findings, at **Recent runs**, at **Background jobs**, in that order.

## Exercises

1. Break `weight_of` as shown, press **Debug** beside the test, and step to the error. Then step back twice. What
   do **Variables** show at each step?
2. Write the missing tests for `parcel_weight`: an empty list, an item without a weight, an item with a quantity
   of zero. Which of them did you expect to pass?
3. Go back to your Lesson 8 extension. List its refusals, and check that each has a test. Write the ones that
   are missing.
4. Record the next real run of your shipping method's `quote`, load the checkout once, and open the recording.
   Write down the keys of `shipment` and the kind of each value. Does it match the table in Lesson 7?
5. Add `log.info("quoted", { country: shipment.country })` to `quote`, enable, load the checkout, and find the
   line under **Recent runs**.
6. A function of yours works in the Console and gives nothing in its test. Name two possible causes, using what this
   lesson says about what a test finds.

Next: Lesson 17, *Releasing*.
