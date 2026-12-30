# Lesson 10. Templates and slots

**You will:** learn enough of the template language to write any page, put a note of your own on every product
page, and learn what a template may and may not print, and why.

**You need:** the `post` extension with the page from Lesson 9.

## Two languages, two jobs

An extension is written in two languages, and it helps to keep their jobs apart:

| | OrillaScript (`.ocs`) | A template (`.html`) |
| --- | --- | --- |
| Job | decides and computes | shows |
| Holds | functions, rules, prices | HTML with gaps |
| Runs | when the shop calls a handler | when the handler's answer is drawn |

**The handler works everything out and hands the template a finished map. The template only places it.** This
is not only advice: a template *cannot* compute. It has no `if` with a comparison, no arithmetic, no filters. What
it shows, the script decided.

## The template language in one page

A template is HTML with a few marks, each between `{{` and `}}`.

**`{{ name }}` prints a value.**

```html
<p>{{ weight }} kg</p>
<p>{{ row.country }}</p>
<p>{{ row.standard }}</p>
```

A dot reaches into a map, as in a script. Money prints as the shop writes prices (`$4.90`), in the currency the
money is in; a script that puts money into a sentence writes it the same way with `price.text(amount)`. A list or
a map does not print: you walk it (below). Anything else the template needs written a
certain way (a date, a number with two decimals, a text in capitals) the script writes so, with its filters, and
hands over as text.

**`{{#name}} … {{/name}}` is a section.** What is between the marks is shown:

- once for each item, when `name` is a list. Inside, the item's own names are reached directly, and `{{ . }}` is
  the item itself;
- once, when `name` is a map or any value that is set and not false;
- not at all, when `name` is missing, null, false or an empty list.

**`{{^name}} … {{/name}}` is the opposite:** shown only when `name` is missing, null, false or empty.

```html
{{#soon}}<p>Tomorrow</p>{{/soon}}
{{^soon}}<p>In {{ days }} days</p>{{/soon}}

<ul>
  {{#countries}}<li>{{ . }}</li>{{/countries}}
  {{^countries}}<li>Nowhere yet.</li>{{/countries}}
</ul>
```

So a template does not decide `days == 1`: the handler hands it `soon: days == 1`, and the template shows one
thing or the other.

**`{{> parts/card.html }}` includes another template** of the extension's, with the same data. Use it for a
piece several templates share.

**`{{! … }}` is a comment.** It is not sent to the browser.

### Text is made safe for you

Whatever a `{{ … }}` prints is *escaped*: characters that mean something in HTML are written so that the browser
shows them as text. If a handler hands over `"<b>5 < 7</b>"`, then

```html
<p>{{ note }}</p>
```

sends `<p>&lt;b&gt;5 &lt; 7&lt;/b&gt;</p>`, and the visitor reads `<b>5 < 7</b>`, letter for letter. A product's
name, a customer's note, an answer from another service: none of them can break your page or smuggle anything
into it.

There is no way to switch this off in the template. When a value really is HTML, the *script* says so: 
`html.clean(text)` takes HTML from elsewhere (a product's description, a service's answer), keeps what a page may
hold and hands it over as HTML, and `view("parts/card.html", data)` renders one of your templates into a value. Only
these two print as HTML.

### Words in other languages

Write every text a person reads in double quotes:

```html
<strong>{{ "Delivered by the Post" }}</strong>
```

Today it prints the text as written. In Lesson 15 the same texts get translations, without touching the
template again. A sentence with a value in it is the script's: it writes it with `__()` and `replace`, and hands
it over, so the translator sees the whole sentence and puts the value where their language wants it:

```
fn when(days, parcel) {
  return __("In %d days, from %s.")|replace({ "%d": days, "%s": price.text(parcel) })
}
```

## A slot

Your page from Lesson 9 is a place of its own. A **slot** is a place inside one of the *shop's* pages where
extensions may add something. The shop has slots on the product page, the cart, the checkout, the customer's
account, the receipt and the order email.

Add a note about delivery under every product's details. First the template: add the file
`templates/note.html`:

```html
<div id="x-post-note" class="has-border-color" style="border: 1px solid currentColor; border-radius: 6px; padding: 12px 16px; margin: 16px 0">
  <strong>{{ "Delivered by the Post" }}</strong>
  <p>{{ when }}</p>
  <ul>
    {{#countries}}<li>{{ . }}</li>{{/countries}}
    {{^countries}}<li>{{ "Nowhere yet." }}</li>{{/countries}}
  </ul>
</div>
```

Then the declaration, in `main.ocs`:

```
let COUNTRIES = { BG: "Bulgaria", RO: "Romania", GR: "Greece" }

fn price_for(weight, subtotal, free_from) {
  if free_from != null and subtotal >= money(free_from) { return money("0") }
  return weight > 2 ? money("8.90") : money("4.90")
}

slot "product_after_details" { template: "note.html" } fn(context) {
  let days = 3
  let from = price.text(price_for(1, money("0"), null))
  let when = days == 1 ? __("Tomorrow, from %s.")|replace({ "%s": from }) : __("In %d days, from %s.")|replace({ "%d": days, "%s": from })
  return { when: when, countries: COUNTRIES|values }
}
```

(`COUNTRIES` and `price_for` are the ones you already have.) Enable the new files and open any product. Under its
details, in a thin frame:

> **Delivered by the Post**
> In 3 days, from $4.90.
>
> - Bulgaria
> - Romania
> - Greece

No block was placed and no page was edited. The slot was already in the shop's template, and your extension
added to it. Several extensions may add to the same slot; each gets its own box.

### What a slot tells the handler

The handler gets `context.arguments`: what the shop's page passes to that slot.

| Slot | Where | `context.arguments` |
| --- | --- | --- |
| `product_before_form`, `product_after_form`, `product_after_details` | the product page | `[product_id]` |
| `cart_before`, `cart_after_totals`, `cart_after` | the cart | `[]` |
| `checkout_before_details`, `checkout_after_details`, `checkout_after_billing`, `checkout_after_shipping`, `checkout_before_place_order` | the checkout | `[]` |
| `account_after` | the customer's account | `[section, customer]` |
| `receipt_after` | the page after an order | `[order_number]` |

The shop's *emails* have no slot. An extension speaks there through an `email_part`, which the owner puts where they
want it. It answers text, buttons and pictures instead of HTML, and wears the shop's look by itself. The
[reference guide](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#8-providers) shows one, and an
`email`: one of the extension's own, which the owner lays out as they do the shop's.

On the mug's page of our test shop, `context.arguments` is `[137]`: the product's id. With it the handler can
look the product up (Lesson 14) and say something about *this* product. The handler may also be left out, when
the template prints only fixed text:

```
slot "cart_before" { template: "welcome.html" }
```

### A name the template was not given

A template prints only the names its handler handed over. A name it was not given prints nothing, and a section
of it is not shown, so `{{^days}}…{{/days}}` is how a template says what to show when a value is missing. A list
or a map in a `{{ … }}` is a mistake: the template fails, **the slot shows nothing at all**, and the site's log
says why:

> The extension "post" could not render its slot cart_before: {{ countries }} is a list: a template prints text,
> numbers and the HTML of html.clean() or view(); repeat a list with {{#countries}}…{{/countries}}

The shopper sees a page without your note, never a broken page. So when a slot stays empty, read the log.

## What a template may print

Here is the rule that surprises people who have written web pages before:

> **An extension's template may print only what is known to be harmless. Everything else is taken out, silently,
> before the page is sent.**

The reason is where your HTML lands: inside the shop's checkout, next to a form that takes addresses and card
details, in the browser of every shopper and of the owner. A page there must not be able to do anything but show
things. So the shop does not keep a list of what is dangerous, which would always miss something. It keeps a
list of what is allowed.

| You write | The shop |
| --- | --- |
| Text, headings, lists, tables, links, images, `<details>`, fields and buttons | keeps |
| `<script>…</script>` | removes: no code of an extension's runs in the shop's pages |
| `<style>…</style>`, `<link rel="stylesheet">` | removes: the theme styles your HTML |
| `onclick="…"` and every other `on…` attribute | removes the attribute |
| `<form>`, `<iframe>`, `<object>`, `<meta>` | removes |
| `id="total"` | removes; your ids start with `x-<extension>`: `id="x-post-note"` |
| `data-price="1"` | removes; your data attributes are `data-x-<extension>-…` |
| `class="has-text-align-center wp-block-button__link"` | keeps: the theme's and WordPress's block classes style it |
| `style="color: red; padding: 8px"` | keeps: colours, fonts, spacing, borders, sizes, flex and grid |
| `style="position: fixed"` | removes that declaration; a style may not move a box over the page |
| a link to `javascript:…` | removes; a link goes to a path, `http(s):`, `mailto:` or `tel:` |

You do not have to remember the table. **The check tells you.** Save a template with something that will be
taken out, and the findings name it and say what to do instead:

> templates/note.html: An "onclick" attribute does not run in an extension's HTML: an extension's code runs in
> a frame of its own (design 83).

> templates/note.html: The "data-price" attribute is taken out of an extension's HTML: name its data
> attributes data-x-post-…, which no other script reads.

Your HTML is also printed inside a box of the shop's,
`<div class="orillacart-extension" data-orillacart-extension="post">`, and cannot paint outside it. Size what you
show to the space it is given.

### Styles

Your HTML wears the theme, as the shop's own does. Use the classes WordPress's blocks use, and the theme styles
them: `has-text-align-center`, `has-small-font-size`, `wp-block-button__link` for a link that looks like a button.
A `style` attribute is fine for a frame and some padding. There is no stylesheet of your own on the shop's pages:
a stylesheet styles the whole page, the checkout's fields included. An extension that needs a design of its own,
or code that runs in the browser, names those files under `assets` and shows in a frame of its own, where it cannot
reach the page around it. Lesson 19 builds one. A video or a map goes there too, as an
ordinary `<iframe>`, once `needs: { embed: ["its.host"] }` names its site. Links and pictures in your HTML follow the same list: the shop's own site, and the sites you name
there; others are left out, and the check says so. No frame shows on the account
page, and on the checkout only one the owner allowed (`needs: { checkout: show }`).

The full list is in the [reference guide](../../../companions/orillacart-extensions/docs/extension-scripts-guide.md#10-templates-and-slots), under "What
a template may print".

## A template has a budget too

A script may run 100 000 steps (Lesson 3). A template rendered for a script (`view()`, `respond.html`) counts
against the same budget; one the shop renders for a slot or a page has 100 000 steps and 2 MB of HTML of its own.
A template that only places a finished map never comes near them.

## Extensions add, they do not replace

Slots and blocks add to the shop's pages. An extension does not replace one of the shop's own templates: that is
the theme's job, and a copy that does not follow the shop's improvements is a page that slowly breaks. If a page
needs a place your extension cannot reach, a new slot is what to ask for.

## What you have learned

- The handler computes, the template shows; a template cannot compute.
- `{{ value }}` prints, `{{#list}}…{{/list}}` repeats or shows, `{{^value}}…{{/value}}` shows when it is missing,
  `{{> other.html }}` includes, `{{! }}` comments.
- What `{{ }}` prints is escaped; only `html.clean()` and `view()` hand a template HTML.
- `{{ "words" }}` marks text for translation; a sentence with values in it is written by the script.
- Money prints as the shop writes prices; in a sentence, `price.text(amount)` writes it so.
- `slot "name" { template: "file.html" } fn(context)` adds to a place in the shop's own pages;
  `context.arguments` is what that place passes.
- A template prints only what is allowed. Scripts, styles, `on…` attributes and foreign ids are taken out, and the
  check says so beforehand. The theme styles what you show.

## Exercises

1. Show "Free delivery!" in the note instead of the price when the price is zero. Decide in the handler (hand the
   template a `free: true`) and show it with a section. Why can the template not decide it?
2. Hand the countries over as maps, `{ name, first }`, and print the first one in bold with a section of `first`.
3. Add the note to the cart as well, above it, with the same template and no handler. What does it show? Give it
   a handler, and compare.
4. Put `<script>alert("hi")</script>` and `onclick="alert(1)"` in the template and save. Read the findings. Then
   look at the page's source in the browser: what arrived?
5. Hand the template the text `"Tom & Jerry <cartoons>"` from the handler, once as it is and once through
   `html.clean()`. Explain the difference in what the visitor reads.
6. Use `context.arguments[0]` in the handler to print the product's id in the note, for now. (Lesson 14 turns the
   id into the product.)

Next: Lesson 11, *Records and fields*.
