# Lesson 9. Routes and pages

**You will:** give the extension an address that answers with data, decide who may call it, and build a page of
the storefront that shows a table of delivery prices.

**You need:** the `post` extension from Lesson 7.

## Two ways to be reached

So far the shop called your extension at checkout. Now people and programs will reach it directly:

- A **route** is an address that answers with data (JSON). A page's script calls it, or another program, or the
  shop's AI assistant.
- A **page** is a page of the storefront that a visitor opens in a browser. It is drawn by a template.

Both get a *request* and both are, again, a declaration with a handler.

## What both will share

Add this to `main.ocs` of the `post` extension, under the shipping method. It is ordinary code of the kind you
already know: a constant, and a function that puts an answer together. (`price_for` is the one you wrote in
Lesson 7; it is repeated here only so that the example is whole. Do not add it twice.)

<!-- the examples below use this -->
```
let COUNTRIES = { BG: "Bulgaria", RO: "Romania", GR: "Greece" }

fn price_for(weight, subtotal, free_from) {
  if free_from != null and subtotal >= money(free_from) { return money("0") }
  return weight > 2 ? money("8.90") : money("4.90")
}

fn rates_for(country, weight) {
  if COUNTRIES[country] == null { fail refused("The Post does not deliver to " ~ country) }
  let price = price_for(weight, money("0"), null)
  return { country: COUNTRIES[country], weight: weight, standard: price, express: price + money("5") }
}
```

In the **Console**, run `rates_for` with `["BG", 1]`:

```json
{ "country": "Bulgaria", "weight": 1, "standard": "4.9000", "express": "9.9000" }
```

## A route

```
route GET "/rates/{country}" { who: public } fn(request) {
  return rates_for(request.params.country|upper, num(request.query.weight ?? 1))
}
```

The declaration reads: *for a GET request to `/rates/` and a country, which anyone may make, run this function.*

Enable the new files, and the route lives at

```text
https://your-shop.example/wp-json/orillacart/v1/addons/x/post/rates/bg?weight=3
```

that is, `/wp-json/orillacart/v1/addons/x/`, the extension's id, and the path you declared. Open it in a browser:

```json
{ "country": "Bulgaria", "weight": 3, "standard": "8.9000", "express": "13.9000" }
```

The map the handler returned was sent as JSON. Nothing else was needed.

### The request

The handler gets one map:

| Key | Holds | Here |
| --- | --- | --- |
| `method` | `"GET"`, `"POST"`… | `"GET"` |
| `path` | the route, as declared | `"post/rates/{country}"` |
| `params` | the parts of the path in `{braces}` | `{ country: "bg" }` |
| `query` | what follows the `?` | `{ weight: "3" }` |
| `body` | the JSON sent with a POST, as a map, or `null` | `null` |
| `headers` | a few safe headers, names in lower case | |
| `user` | `{ id, logged_in, manager }` | a visitor: `{ id: null, logged_in: false, manager: false }` |

Everything in `params` and `query` is **text**, because an address is text. That is why the handler writes
`num(request.query.weight ?? 1)`, and `|upper` so that `bg` and `BG` both work.

### When the answer is no

Call the route for a country the Post does not serve, `/rates/fr`. The function fails with `refused`, and the
shop turns that into an answer of its own, with status 400:

```json
{ "code": "orillacart_extension_refused", "message": "The Post does not deliver to FR", "data": { "status": 400 } }
```

Your refusal's message reaches the caller as it is. This is Lesson 6 paying off: the same `rates_for` serves the
Console, the tests and the route, and says no in the same words everywhere.

When you want to choose the status yourself, answer with one of these instead of a map:

| Answer | Sends |
| --- | --- |
| `respond.json(data, status)` | the data with a status of your choice, such as 201 |
| `respond.error(status, message)` | an error: `respond.error(404, "No such parcel")` |
| `respond.redirect(url)` | the visitor's browser to another address of the site |

## Who may call

`who` is the most important word of a route. It takes one of three values:

| `who` | May call |
| --- | --- |
| `public` | anyone, signed in or not |
| `account` | a customer who is signed in |
| `manager` | a full shop manager, or the staff who hold the right you name (below). **This is what you get when you write nothing.** |

A route is closed unless you open it. Add one for the staff:

```
route POST "/check" { who: manager } fn(request) {
  let wanted = request.body.countries ?? []
  return { served: wanted|filter(fn(c) { return COUNTRIES[c] != null }) }
}
```

Call it without being signed in, and the handler never runs. The shop answers 401:

```json
{ "code": "orillacart_unauthorized", "message": "You need to log in to do this.", "data": { "status": 401 } }
```

A shop gives its staff roles: an order desk, a catalog editor, a bookkeeper. A manager route is for a full shop
manager alone until you say which staff it is for, by naming the right its work needs:

```
route GET "/served" { right: view_settings } fn(request) {
  return { you_may: request.user.rights }
}
```

The rights are `orders`, `refunds`, `customers`, `catalog`, `marketing`, `settings` and `extensions`, each
(but `refunds`) with a `view_` form for looking without changing, and `view_reports`. Whoever may change may
look. Name the narrowest one that fits: a route that reads names a `view_` right. An `admin_page` and an
`assistant_tool` take `right:` the same way, so a screen appears in the menu of the staff it is for, and an
assistant held to a role is offered the tools of that role. `request.user.rights` lists what the caller
holds, and `request.user.manager` is true for a full manager only.

Three rules of thumb:

- **A `GET` reads; a `POST` changes.** Keep to it. The shop and its assistant treat the two differently: a `GET`
  may be run without asking anyone, because it is expected to change nothing.
- **A public route that changes something is counted.** One visitor may call an extension's public writes 1 200
  times in ten minutes; after that the shop answers 429 until the time has passed. Reading is never limited.
- **Never trust what a public route is sent.** Anyone can send anything. Check it, as `rates_for` checks the
  country.

A manager's route is also offered to the shop's AI assistant as a tool, so that the owner can ask for it in
words. Write `tool: false` among the route's properties to keep one to yourself.

## A page

A route answers programs. For people, make a page. It needs a second file, a *template*: the HTML of the page
with gaps for the data.

In the **New file** field type `templates/delivery.html` and press **Add file**. Put this in it:

```html
<h2>{{ "Delivery prices" }}</h2>
<p>{{ for_weight }}</p>
<table>
  <thead>
    <tr><th>{{ "Country" }}</th><th>{{ "Standard" }}</th><th>{{ "Express" }}</th></tr>
  </thead>
  <tbody>
    {{#rows}}
      <tr><td>{{ country }}</td><td>{{ standard }}</td><td>{{ express }}</td></tr>
    {{/rows}}
  </tbody>
</table>
<p><a href="?weight=5">{{ "Show prices for 5 kg" }}</a></p>
```

Then, back in `main.ocs`, declare the page:

```
page "/delivery" { template: "delivery.html" } fn(request) {
  let weight = num(request.query.weight ?? 1)
  return {
    for_weight: __("For a parcel of %s kg.")|replace({ "%s": weight }),
    rows: COUNTRIES|keys|map(fn(code) { return rates_for(code, weight) }),
  }
}
```

The handler does what a route's does, with one difference: **the map it returns is not sent to anyone. It is
handed to the template**, where `for_weight` and `rows` are names the template can print.

Lesson 10 is about the template language. For now, three things are enough:

- `{{ … }}` prints a value. Money prints as the shop prints prices, with the currency's sign.
- `{{#rows}} … {{/rows}}` repeats what is between for every item of `rows`; inside, `{{ country }}` is the row's.
- `{{ "…" }}` prints a text a translator may translate (Lesson 15). The sentence with the weight in it is put
  together in the script, which hands the template the finished text.

### Enabling an extension that has a template

An extension with a template puts HTML into pages that other people open. So it can be enabled only by someone
who may publish HTML on the site at all: an administrator. A shop manager can write and test it, and asks an
administrator to enable it.

### Putting the page somewhere

An extension cannot claim an address of the site by itself. **The owner decides where its page lives**, by
placing a block:

1. In wp-admin, create a page as usual: **Pages › Add New**, with the title *Delivery prices*.
2. Add the block **Extension page**, and choose the extension *The Post* and the path `/delivery` in the block's
   settings.
3. Publish.

The page now has the address WordPress gave it, wears the theme like any other page, and can go in the site's
menu. On our test shop it shows:

| Country | Standard | Express |
| --- | --- | --- |
| Bulgaria | $4.90 | $9.90 |
| Romania | $4.90 | $9.90 |
| Greece | $4.90 | $9.90 |

Follow the link *Show prices for 5 kg*. The address gains `?weight=5`, the handler reads it from
`request.query`, and the table shows $8.90 and $13.90. This is the simplest way to make a page that responds to
the visitor: a link changes the address, and the handler reads the address.

## Test what the route answers

The handler is one line, so there is nothing in it to test. Test the function:

```
test "a rate for a country we serve" fn() {
  let rate = rates_for("RO", 3)
  assert rate.country == "Romania"
  assert rate.express == money("13.90")
}

test "a country we do not serve is refused" fn() {
  try {
    rates_for("FR", 1)
    assert false, "FR should have been refused"
  } catch e {
    assert e.kind == "refused"
  }
}
```

## What you have learned

- `route METHOD "/path/{param}" { who: … } fn(request) { … }` answers at
  `/wp-json/orillacart/v1/addons/x/<extension>/<path>`.
- The request has `params`, `query`, `body`, `headers` and `user`; `params` and `query` are text.
- A returned map is sent as JSON; a `refused` failure becomes a 400 with your message; `respond.json`,
  `respond.error` and `respond.redirect` choose the answer.
- `who` is `public`, `account` or `manager`, and `manager` when left out.
- `GET` reads and `POST` changes; public writes are limited per visitor.
- `page "/path" { template: "file.html" } fn(request)` hands its map to a template under `templates/`.
- The owner places the page with the **Extension page** block.
- An extension with templates is enabled by an administrator.

## Exercises

1. Make the route answer every country at once at `/rates`, as a map with a key `rates` holding a list.
2. Add `route GET "/countries" { who: public }` answering the countries served, sorted by name.
3. In the route, refuse a weight that is not above zero, with a message that says what to send.
4. Add a column *Days* to the page: 3 for standard, 1 for express. Change the function, the template and a test.
5. Add a second link to the page that shows the prices for 1 kg again, and print the chosen weight in bold.
6. Call `/check` from the **Console** instead: write a top-level function that does what the route does, and have
   the route call it. Why is that the better shape?

Next: Lesson 10, *Templates and slots*.
