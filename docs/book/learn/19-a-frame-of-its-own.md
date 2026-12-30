# Lesson 19. A frame of its own

**You will:** put a small calculator on every product page: the shopper chooses a country and a weight, and the price
of delivery changes at once. It is the first code of yours that runs in the shopper's browser, and it runs in a
*frame*.

**You need:** the `post` extension with `COUNTRIES`, `price_for` and `rates_for` from Lesson 9, and a little
JavaScript. You do not need Lesson 18.

## Do you need a frame?

Everything an extension has shown so far was plain HTML in the shop's page. It runs nothing, and most of the time
that is enough:

| You want to | Use |
| --- | --- |
| Show a note, a table, a picture, a list of links | plain HTML, in a slot, a page or a block (Lesson 10) |
| Show something that opens and closes | plain HTML: `<details>` |
| Let the visitor choose, and show the page again | a page with links: `?weight=5` (Lesson 9) |
| Answer at once, without loading the page again | **a frame** |
| Draw a chart, use a library such as React, animate | **a frame** |
| Show another site's map or video | **a frame** |
| A design of your own, with a stylesheet | **a frame** |

Prefer the first kind. Plain HTML is there as soon as the page is, search engines read it, and it shows in the
account and on a receipt too, where no frame does.

## What a frame is

A **frame** is a page inside the page, with walls. Your HTML, your stylesheet and your script are in it, and the shop's
page is outside. Nothing goes through the walls but a few calls the shop answers.

The walls are there for the shopper. The shop's page knows who is signed in and what is in the cart. A script that ran
there could read and change all of it, and nobody could tell a careless extension from a dishonest one. In a frame
that question does not come up, so inside it you are free: any CSS, any library, forms, drawings.

## Step 1. Ask to serve files

A script and a stylesheet are files of the extension's that a browser loads. That is a permission, so say so in the
`extension` block of `main.ocs`, beside what it already needs:

<!-- the examples below use this -->
```
extension "post" {
  name: "The Post"
  version: "1.1.0"
  needs: { assets: serve }
}
```

## Step 2. A route to ask

The script will have to ask for a price. It cannot call your functions, since they run on the server; it calls a
*route* (Lesson 9). (`COUNTRIES`, `price_for` and `rates_for` are the ones you have. Do not add them twice.)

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

<!-- the examples below use this -->
```
fn quote_text(country, weight) {
  if not (weight matches "/^[1-9][0-9]?\\z/") { fail refused(__("Write the weight in whole kilograms, from 1 to 99.")) }
  let rate = rates_for(country, num(weight))
  return __("%s, or %e with express.")|replace({ "%s": price.text(rate.standard), "%e": price.text(rate.express) })
}

route GET "/quote" { who: public } fn(request) {
  return { text: quote_text(request.query.country ?? "BG", request.query.weight ?? "1") }
}

test "the calculator's answer" fn() {
  assert quote_text("BG", "3") == price.text(money("8.90")) ~ ", or " ~ price.text(money("13.90")) ~ " with express."
}

test "a weight that is none is refused" fn() {
  try {
    quote_text("BG", "a lot")
    assert false, "it was taken"
  } catch e {
    assert e.kind == "refused"
  }
}
```

Two things to notice:

- **The route answers a finished sentence**, not numbers. The script stays as simple as a template: it places what the
  extension worked out. Prices are written, and words translated, in one place.
- **The route checks what it is sent**, although the form will offer only good answers. The frame keeps your script
  in; it keeps nobody out. Anyone can call a public route without ever seeing your form. (The pattern reads: one digit
  from 1 to 9, perhaps another digit, and nothing else.)

## Step 3. What it shows

Add `templates/calculator.html`:

```html
<form id="calculator">
  <label>{{ "Deliver to" }}
    <select name="country">
      {{#countries}}<option value="{{ code }}">{{ name }}</option>{{/countries}}
    </select>
  </label>
  <label>{{ "Weight, kg" }}
    <input name="weight" type="number" min="1" max="99" value="1" required>
  </label>
  <button>{{ "Show the price" }}</button>
</form>
<p id="answer" role="status"></p>
```

It is the template language you know. What differs is what it may hold: this template begins a page of its own, so it
may have a `<form>`, and its ids need no `x-post-` in front.

Then `assets/calculator.css`. In a frame, a stylesheet can touch nothing but the frame:

```css
form { display: flex; flex-wrap: wrap; gap: 12px; align-items: end; }
label { display: grid; gap: 4px; }
input, select { padding: 6px 8px; }
#answer { font-weight: 600; }
```

It sets no colours and no font. The frame wears the theme: its text, links, headings and buttons already look as those
of the page around it. Your stylesheet comes last, so it may change any of that.

## Step 4. The script

Add `assets/calculator.js`:

```js
const form = document.getElementById('calculator');
const answer = document.getElementById('answer');

async function ask() {
  const chosen = new URLSearchParams(new FormData(form));
  const result = await orillacart.api('GET', `/addons/x/post/quote?${chosen}`);
  answer.textContent = result.ok ? result.data.text : result.message;
}

form.addEventListener('submit', (event) => {
  event.preventDefault();
  ask();
});
form.addEventListener('change', ask);
ask();
```

`document`, `addEventListener` and `FormData` are what they are in any page. Only `orillacart` is new, and
`orillacart.api(method, path, body)` is the call you will use most:

- The path is `/addons/x/`, the extension's id, and the route. **It reaches your own extension's routes and nothing else.**
- It calls as whoever is looking at the page: a visitor, or a customer who is signed in, so a route with
  `who: account` works too.
- It answers `{ ok: true, data }` with what the route returned, or `{ ok: false, message }` when the route refused.
  It does not throw for a refusal, so look at `ok`.

A form in a frame is not sent anywhere. The browser checks its fields, your script hears `submit`, and what happens then
is yours to write.

## Step 5. Put it on the page

<!-- the examples below use this -->
```
slot "product_after_form" {
  template: "calculator.html"
  assets: ["calculator.js", "calculator.css"]
} fn(context) {
  return { countries: COUNTRIES|keys|map(fn(code) { return { code: code, name: COUNTRIES[code] } }) }
}
```

**`assets` is what makes it a frame.** Leave it out, and the same slot prints its template into the page as plain HTML.
The names are paths under `assets/`; name each file the frame loads.

Enable the new files. The dialog asks for the new permission. Open a product and change the country or the weight: the
sentence under the form changes, and the page does not load again.

A `page` and a block take `assets` in the same way. A block then has a `template`, and its `render` answers the
template's data. An `admin_page` always shows in a frame, with or without a script.

## The other calls

`orillacart` has a few more. This button puts the product on the page in the cart:

```html
<button type="button" id="add" data-done="{{ "It is in your cart." }}">{{ "Add one to the cart" }}</button>
```

```js
document.getElementById('add').addEventListener('click', async (event) => {
  const { done } = event.currentTarget.dataset;
  const result = await orillacart.cart.add({ product_id: orillacart.page.product, quantity: 1 });
  orillacart.notice(result.ok ? done : result.message, result.ok ? 'success' : 'error');
});
```

- `orillacart.page.product` is the id of the product the page shows, or null.
- `orillacart.cart.add(…)` adds it as the shop's own button does: at the shop's price, and refused when it is sold out.
- `orillacart.notice(text, tone)` writes a line above the frame. It begins with your extension's name, so the shopper
  knows whose words they are.
- The words come from the template, where the translator finds them. A text written in the script stays in one
  language.

**A frame does nothing to a shopper who only looks at the page.** Adding to the cart, opening another page
(`orillacart.navigate(url)`), copying a text (`orillacart.copy(text)`) and saving a file
(`orillacart.save('dates.csv', text)`) work only in the few seconds after the shopper clicks or types *in the frame*. Call
`cart.add` as the script starts, and it fails. For a link to another site the shop shows the shopper the address and asks
first.

## On the checkout

A gift wrap is chosen best just before paying. A frame shows on the checkout when the extension asks for it and the
owner agrees, and a route changes the cart when it asks for that:

```ocs
extension "wrap" {
  name: "Gift wrap"
  needs: { assets: serve, checkout: show, cart: change }
}

on person_erased nothing

route POST "/wrap" { who: public } fn(request) {
  return { items: shop.cart.add({ product_id: PAPER, quantity: 1 }).items }
}

slot "checkout_after_details" { template: "wrap.html", assets: ["wrap.js"] }
```

The script in the frame calls the route with `orillacart.api('POST', '/addons/x/wrap/wrap')`. The rest is the shop's:
the price is the product's own, a sold-out paper is refused with words you can show, and the summary shows the new total
a moment later. What the shopper typed stays, and your frame is not started again.

- `shop.cart` also has `show()`, `change(line_id, quantity)` and `remove(line_id)`. There is a cart only while the
  shop's page asks: in a job or a `GET` route there is no shopper, and the call is an error. `show()` also works in the
  slots of the cart and the checkout.
- The shop writes your extension's name above the frame, so nobody takes it for the shop's own form.
- It never stands next to the payment or the order button.
- When the cart changed, whoever changed it, the frame's window hears `orillacart:cart-changed`.

## What a frame may not do

| You try | What happens |
| --- | --- |
| `fetch('https://…')`, or any other request | refused: call your route, and let the *server* ask (Lesson 13) |
| Read the shop's page, its cookies or the cart | there is nothing to read: they are outside the walls |
| `import`, `import()`, `eval` | refused: one plain script, below |
| `onclick="…"` in the template | not drawn: use `addEventListener` |
| An `<iframe>`, picture or film of another site | not loaded, unless `needs: { embed: ["its.host"] }` names the site and the owner granted it |
| Ask for the size of an element you drew a moment ago | the answer is one step old: `await orillacart.measure(element)` asks the page itself |
| Show in the account, on a receipt or in an email | no frame shows there, and the check refuses `assets` on their slots |
| Show at the checkout | only with `needs: { checkout: show }` granted, and never next to the payment |

The last one is the reason to keep important things in plain HTML. What was left out of a frame is named in the
browser's console, so look there first when something is missing.

## Several files, and libraries

The scripts you name run one after another, in the order you name them, as plain scripts. They do not `import`. If you
write in modules, or use a library from npm, *bundle* it first: a tool puts your code and what it uses in one file.
With esbuild:

```sh
npx esbuild src/calculator.jsx --bundle --minify --format=iife --outfile=assets/calculator.js
```

The extension holds the bundle, `assets/calculator.js`; the sources stay with you. Frameworks that draw through the
document, such as React and Preact, work as they are, and so do most libraries that measure the page as they draw:
Leaflet, Swiper, SortableJS. One that makes code from text as it runs, as Alpine's usual build does, does not.
A file may be up to 512 KB, but a shopper waits for every one of them: keep a bundle small, and ask first whether ten
lines would do.

## What you have learned

- Plain HTML first; a frame when something must answer at once, be drawn, or look its own way.
- `needs: { assets: serve }`, files under `assets/`, and `assets: ["app.js", "app.css"]` on a slot, a page or a block
  make a frame. An `admin_page` is always one.
- The script has a `document` of its own and `orillacart`; `orillacart.api()` reaches the extension's own routes only,
  and answers `{ ok, data }` or `{ ok, message }`.
- The route decides and checks; the script asks and shows.
- What changes something for the shopper waits for their click in the frame.
- On the checkout a frame shows with `checkout: show`, and a route fills the cart with `cart: change`; the page follows by
  itself. No frame shows where a shopper signs in.
- Scripts are plain: bundle modules and libraries into one file.

## Exercises

1. Make the route answer a map with `standard` and `express` as two sentences, and show them on two lines.
2. Change the weight quickly several times. Could an older answer arrive after a newer one, and stay? Count the
   questions, and show an answer only when it belongs to the last one.
3. Add the cart button. Then call `orillacart.cart.add` as the script starts, and catch the error. What does it say?
4. Put `fetch('https://example.com')` in the script and read the browser's console. How would you get that answer
   to the shopper instead?
5. Try `assets` on the slot `checkout_after_details` without `checkout: show`, and on `checkout_before_place_order`,
   and save. What does the check say to each?
6. Remove `assets` from the slot and save. Which parts of the template would be taken out of the shop's page, and
   why?
7. Build the same calculator as a `page` without a frame, with links or a second address. Which would you keep?

This is the end of the course.
