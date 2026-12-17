# Lesson 13. Calling other services

**You will:** call a service outside the shop, keep its key safe, decide what to do when it is slow, down or
says no, remember an answer for a while, and test all of it without making a single real call.

**You need:** Lessons 5, 6 and 12.

## The shop's door to the outside

An extension that integrates a courier, a mailing service or an accounting program talks to that service over
the web. A script does it with five functions, one per kind of request: `http.get`, `http.post`, `http.put`,
`http.patch` and `http.delete`.

The door is narrow on purpose:

- **Only to hosts you declared**, and the manager agreed to when enabling. The extension cannot send the shop's
  data anywhere else.
- **Only over HTTPS**, and only to the public internet. An address inside the shop's own network is refused.
- **At most five calls in one run**, each at most five seconds.

## Declare the host and the key

<!-- the examples below use this -->
```
extension "post" {
  name: "The Post"
  version: "0.4.0"
  needs: { http: ["api.post.example"] }
}

settings {
  account: text   { label: "Account number", required: true }
  api_key: secret { label: "API key", required: true, goes_with: ["account"] }
}
```

`needs: { http: [ … ] }` lists the hosts by name: no `https://`, no path, no `*`. The **Enable the extension**
dialog shows the manager exactly these names, and they are all the extension can ever reach.

The key is a `secret` setting (Lesson 5): shown as dots, stored sealed, and written as `•••` wherever it would
appear in a log or an error.

## One function for every call

Do not scatter `http.post` over the file. Write one function that makes a call to this service, and put in it
everything every call needs: the address, the credentials, the time limit, and what each kind of answer means.

```
fn ask(path, body) {
  let answer = http.post("https://api.post.example/v1/" ~ path, {
    json: body|merge({ account: settings.get("account") }),
    headers: { Authorization: "Bearer " ~ settings.get("api_key") },
    timeout: 3,
  })
  if answer.status >= 500 { fail unavailable("The Post answered " ~ answer.status) }
  if answer.status == 401 { fail error("The Post did not accept the API key") }
  if answer.status != 200 { fail refused(answer.json.message ?? "The Post refused the request") }
  return answer.json
}

fn live_price(country, weight) {
  let answer = ask("price", { to: country, weight: weight })
  return money(str(answer.price))
}
```

### What you send

The second argument of an `http` function is a map of options:

| Option | Sends |
| --- | --- |
| `json: value` | the value as JSON |
| `form: { … }` | a map as a web form |
| `body: "text"` | text as it is |
| `query: { … }` | what follows the `?` in the address |
| `headers: { … }` | headers, such as the key |
| `timeout: 3` | how many seconds to wait, at most 5 |

Use one of `json`, `form` and `body`, not two.

### What comes back

| Key | Holds |
| --- | --- |
| `status` | the number the service answered with: 200, 404, 503… |
| `json` | the answer as a map or list, when it was JSON |
| `body` | the answer as text |
| `headers` | its headers |
| `truncated` | `true` when the answer was longer than 1 MB and was cut; then there is no `json` |

**A status that is not 200 is not a failure by itself.** The call *worked*: the service answered. What the answer
means is for you to say, and that is what the three lines in the middle of `ask` do.

### The three lines that matter

This is where Lesson 6 becomes practical. Every answer of a service falls into one of three groups:

| The service | Means | You write | The shop |
| --- | --- | --- | --- |
| answers 500 or more, or not at all | it is down | `fail unavailable(…)` | hides the option, or tries the job again; counts nothing |
| says your request is wrong: 400, 404, 422 | the answer is no | `fail refused(…)` | shows the message to whoever asked |
| does not accept your key: 401, 403 | your set-up is wrong | `fail error(…)` | logs it and counts it, so that the owner hears |

A service that does not answer within the time limit fails as `unavailable` without your doing anything.

Get this sorting right once, in `ask`, and every handler that calls the service behaves well: the checkout hides
the Post while it is down, a background job is tried again later, and a wrong key is logged and counted, so that
the owner hears of it, instead of vanishing.

Note the last line of `live_price` too: `money(str(answer.price))`. The service sent a number with decimals, and
money is made from text (Lesson 2).

## Test without calling anyone

You do not have the Post's server, and a test must not depend on someone else's server being up. **In a test,
the `http` functions answer from a map you give, and nothing leaves the shop.**

```
fn ask(path, body) {
  let answer = http.post("https://api.post.example/v1/" ~ path, {
    json: body|merge({ account: settings.get("account") }),
    headers: { Authorization: "Bearer " ~ settings.get("api_key") },
    timeout: 3,
  })
  if answer.status >= 500 { fail unavailable("The Post answered " ~ answer.status) }
  if answer.status == 401 { fail error("The Post did not accept the API key") }
  if answer.status != 200 { fail refused(answer.json.message ?? "The Post refused the request") }
  return answer.json
}

fn live_price(country, weight) {
  let answer = ask("price", { to: country, weight: weight })
  return money(str(answer.price))
}

test "a price from the Post" {
  http: { "POST https://api.post.example/v1/price": { status: 200, json: { price: 6.4 } } }
  settings: { account: "A-1", api_key: "test-key" }
} fn() {
  assert live_price("BG", 2) == money("6.40")
}

test "the Post is down" {
  http: { "https://api.post.example/*": { status: 503, body: "maintenance" } }
  settings: { account: "A-1", api_key: "test-key" }
} fn() {
  try {
    live_price("BG", 2)
    assert false, "it answered"
  } catch e {
    assert e.kind == "unavailable"
    assert e.message == "The Post answered 503"
  }
}

test "the Post says no" {
  http: { "https://api.post.example/*": { status: 422, json: { message: "No delivery to FR" } } }
  settings: { account: "A-1", api_key: "test-key" }
} fn() {
  try {
    live_price("FR", 2)
    assert false, "it answered"
  } catch e {
    assert e.kind == "refused"
    assert e.message == "No delivery to FR"
  }
}
```

A key of the `http` map is one of:

| Key | Answers |
| --- | --- |
| `"POST https://api.post.example/v1/price"` | that method to that address |
| `"https://api.post.example/v1/price"` | any method to that address |
| `"https://api.post.example/*"` | everything that begins so |

and the value is the answer: `status` (200 when left out) and `json` or `body`.

Three tests, three kinds of answer. This is the whole value of the pretend service: **you can make it fail.** You
will rarely see the real one answer 503 while you are watching, and that is exactly the case your code must get
right.

A call the map does not answer fails the test, and tells you what to add:

> The test has no answer for POST https://api.post.example/v1/price: add "POST
> https://api.post.example/v1/price": { status: 200, json: { … } } to its http map

The test's result also lists each request it made, so you can see that one call was made and not three.

Two reminders from earlier lessons. A test reads only its own `settings: { … }`, never the saved ones, so the
real key cannot leak into a test. And in the **Console** of a draft nothing is granted, so `live_price` there
answers *"http.post" needs the permission "http", which the extension was not granted*. Try calls in tests;
try the real service once the extension is enabled.

## When the service is down: something better

Lesson 6 said: catch a failure when you have something better to do than stop. Here is such a case. A shop
should still be able to sell while the Post's server is restarting:

```
fn ask(path, body) {
  let answer = http.post("https://api.post.example/v1/" ~ path, { json: body, timeout: 3 })
  if answer.status >= 500 { fail unavailable("The Post answered " ~ answer.status) }
  if answer.status == 401 { fail error("The Post did not accept the API key") }
  return answer.json
}

fn live_price(country, weight) {
  return money(str(ask("price", { to: country, weight: weight }).price))
}

fn price_or_table(country, weight) {
  try {
    return live_price(country, weight)
  } catch e {
    if e.kind != "unavailable" { fail error(e.message, e.data) }
    log.warn("The Post did not answer; used the table", { country: country })
    return weight > 2 ? money("8.90") : money("4.90")
  }
}

test "the table stands in when the Post is down" {
  http: { "https://api.post.example/*": { status: 503 } }
} fn() {
  assert price_or_table("BG", 1) == money("4.90")
}

test "a wrong key is not papered over" {
  http: { "https://api.post.example/*": { status: 401 } }
} fn() {
  try {
    price_or_table("BG", 1)
    assert false, "it answered"
  } catch e {
    assert e.kind == "error"
    assert e.message == "The Post did not accept the API key"
  }
}
```

Read the `catch` carefully, because it does three things right:

- **It catches only `unavailable`.** Any other failure is passed on with `fail error(e.message, e.data)`. A wrong
  key must not be hidden behind a table of prices; the second test proves it is not.
- **It says so.** `log.warn(…)` writes a line into the run's record under **Recent runs**, and into the shop's log.
  Otherwise nobody would ever learn that the shop has been quoting from the table for a week.
- **It has a real answer.** A fallback is worth having only when it is nearly as good as the real thing.

`log.info(message, data)`, `log.warn` and `log.error` are your notes to whoever looks after the shop. Use them
sparingly: a run keeps twenty lines of each kind.

## Remember an answer

The list of countries the Post serves changes once a year. Asking for it on every page would be slow and would
spend the five calls. `cache.remember` asks once and keeps the answer:

```
fn ask(path, body) {
  let answer = http.post("https://api.post.example/v1/" ~ path, { json: body, timeout: 3 })
  if answer.status != 200 { fail unavailable("The Post answered " ~ answer.status) }
  return answer.json
}

fn countries() {
  return cache.remember("countries", 3600, fn() {
    return ask("countries", {}).countries
  })
}

test "the countries are asked for once" {
  http: { "POST https://api.post.example/v1/countries": { json: { countries: ["BG", "RO"] } } }
} fn() {
  assert countries() == ["BG", "RO"]
  assert countries() == ["BG", "RO"]
}
```

`cache.remember(key, seconds, fn)` gives the value kept under that key; when there is none, it runs the function,
keeps what it returns for that many seconds, and gives it. The test calls `countries()` twice, and its result
lists one request.

The other three are `cache.get(key)`, `cache.set(key, value, seconds)` and `cache.forget(key)`.

What to keep, and what not:

- **Keep what is the same for everyone and changes slowly**: a list of countries, an access token, a table of
  rates for the day.
- **Do not keep one value per request.** An extension may hold 1 000 values. Use keys that repeat, such as a
  postcode, not ones that never do.
- **The cache may forget.** It is a convenience, never the only copy. What must not be lost is a record
  (Lesson 11).
- A value lives at most 30 days.

## Where to make the call

| From | Good idea? |
| --- | --- |
| A job, or a schedule's jobs | Yes. Nobody waits, and a failure is tried again. |
| A shipping method's `quote` | Yes, with a short `timeout` and a cache: the shopper is waiting. |
| A route the staff call | Yes. |
| A `price_adjuster` | **No.** It runs for every product on a page (Lesson 8). |
| A template's slot handler | Rarely, and cached: it runs on every view of the page. |

When in doubt, do the call in a job and keep the result in a record, and let the pages read the record.

## What you have learned

- `http.get|post|put|patch|delete(url, options)` reaches only the hosts in `needs: { http: [ … ] }`, over HTTPS.
- Options: `json`, `form`, `body`, `query`, `headers`, `timeout`. The answer: `status`, `json`, `body`, `headers`.
- One function per service holds the address, the credentials and the sorting of answers into `unavailable`,
  `refused` and `error`.
- A test's `http` map answers the calls, so every kind of answer can be tested and nothing leaves the shop.
- Catch only `unavailable`, say so with `log.warn`, and fall back only to something good.
- `cache.remember(key, seconds, fn)` asks once and keeps the answer.
- Call out from jobs where you can, and never from a price adjuster.

## Exercises

1. Add `fn track(number)` that asks the Post where a parcel is, with `http.get` and the number in `query`. Test
   an answer of 200, of 404 (refused: "The Post does not know this parcel") and of 503.
2. The Post starts answering 429, "too many requests". Which of the three kinds is it? Add it to `ask` and test
   it.
3. Make `price_or_table` remember the live price for ten minutes under a key made of the country and the
   weight. How many values can that put in the cache, and is that acceptable?
4. Change one test's `http` map so that the address is slightly wrong. Read the message, and repair it.
5. Write a job `sync_countries` that stores the Post's countries in the cache for a day, and a schedule that
   pushes it daily. Why is that kinder to shoppers than `cache.remember` inside `quote`?
6. In your own words: what could an extension do to a shop if `needs: { http }` took `*`? Why does the dialog
   show hosts and not just "may use the internet"?

Next: Lesson 14, *Reading the shop*.
