# Lesson 10. Templates and slots

**You will:** learn enough of the template language to write any page, put a note of your own on every product
page, and learn what a template may and may not print, and why.

**You need:** the `post` extension with the page from Lesson 9.

## Two languages, two jobs

An extension is written in two languages, and it helps to keep their jobs apart:

| | OrillaScript (`.ocs`) | A template (`.html.twig`) |
| --- | --- | --- |
| Job | decides and computes | shows |
| Holds | functions, rules, prices | HTML with gaps |
| Runs | when the shop calls a handler | when the handler's answer is drawn |

**The handler works everything out and hands the template a finished map. The template only prints it.** A
template that computes prices is a template nobody can test.

The template language is called Twig. It is used by many programs, so what you learn here is worth having
elsewhere too.

## The template language in one page

A template is HTML with three kinds of marks.

**`{{ … }}` prints a value.**

```twig
<p>{{ weight }} kg</p>
<p>{{ row.country }}</p>
<p>{{ row.standard|money }}</p>
```

A dot reaches into a map, as in a script. A `|filter` changes the value on its way out. The ones you will use
most:

| Filter | Prints |
| --- | --- |
| `money` | money as the shop shows prices: `$4.90` |
| `shop_date` | a date as the shop writes dates |
| `upper`, `lower`, `capitalize`, `title` | the text in another case |
| `length` | how many items or characters |
| `join(", ")` | a list as one text |
| `default("—")` | the value, or this when there is none |
| `format(a, b)` | a text with `%s` and `%d` filled in |
| `number_format(2)` | a number with two decimals |

**`{% … %}` decides or repeats.** It prints nothing itself.

```twig
{% if days == 1 %}
  <p>Tomorrow</p>
{% elseif days < 4 %}
  <p>This week</p>
{% else %}
  <p>In {{ days }} days</p>
{% endif %}

<ul>
  {% for country in countries %}
    <li>{{ loop.index }}. {{ country }}</li>
  {% else %}
    <li>Nowhere yet.</li>
  {% endfor %}
</ul>

{% set label = days == 1 ? 'day' : 'days' %}
```

- `if`, `elseif`, `else`, `endif`. Note the spelling `elseif`; a script says `elif`.
- `for … in …`, with an optional `else` that is printed **when the list is empty**. Inside the loop,
  `loop.index` counts from 1, and `loop.first` and `loop.last` are true at the ends.
- `set` names a value for later in the template.

**`{# … #}` is a comment.** It is not sent to the browser.

### Text is made safe for you

Whatever a `{{ … }}` prints is *escaped*: characters that mean something in HTML are written so that the browser
shows them as text. If a handler hands over `"<b>5 < 7</b>"`, then

```twig
<p>{{ note }}</p>
```

sends `<p>&lt;b&gt;5 &lt; 7&lt;/b&gt;</p>`, and the visitor reads `<b>5 < 7</b>`, letter for letter. This is what
you want nearly always. A product's name, a customer's note, an answer from another service: none of them can
break your page or smuggle anything into it.

When a value really is HTML that you made on purpose, `{{ note|raw }}` prints it as it is. Use `raw` rarely, and
never on something a shopper typed.

### Words in other languages

Wrap every text a person reads in `__('…')`:

```twig
<strong>{{ __('Delivered by the Post') }}</strong>
<p>{{ __('In %d days, from %s.')|format(days, from|money) }}</p>
```

Today it prints the text as written. In Lesson 15 the same texts get translations, without touching the
template again. Put the changing parts in with `format`, never by gluing pieces of a sentence together: in
another language the pieces come in another order.

## A slot

Your page from Lesson 9 is a place of its own. A **slot** is a place inside one of the *shop's* pages where
extensions may add something. The shop has slots on the product page, the cart, the checkout, the customer's
account, the receipt and the order email.

Add a note about delivery under every product's details. First the template: add the file
`templates/note.html.twig`:

```twig
<div id="x-post-note" style="border: 1px solid currentColor; border-radius: 6px; padding: 12px 16px; margin: 16px 0">
  <strong>{{ __('Delivered by the Post') }}</strong>
  {% if days == 1 %}
    <p>{{ __('Tomorrow, from %s.')|format(from|money) }}</p>
  {% else %}
    <p>{{ __('In %d days, from %s.')|format(days, from|money) }}</p>
  {% endif %}
  <ul>
    {% for country in countries %}
      <li>{{ country }}</li>
    {% else %}
      <li>{{ __('Nowhere yet.') }}</li>
    {% endfor %}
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

slot "product_after_details" { template: "note.html.twig" } fn(context) {
  return { from: price_for(1, money("0"), null), days: 3, countries: COUNTRIES|values }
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
| `email_after_order` | the order's email | `[order_number, for_shop]` |

On the mug's page of our test shop, `context.arguments` is `[137]`: the product's id. With it the handler can
look the product up (Lesson 14) and say something about *this* product. The handler may also be left out, when
the template prints only fixed text:

```
slot "cart_before" { template: "welcome.html.twig" }
```

### A name the template was not given

A template may print only the names its handler handed over. Print `{{ days }}` in a template whose handler
returned no `days`, and the template fails: **the slot shows nothing at all**, and the site's log says why:

> The extension "post" could not render its slot cart_before: Variable "days" does not exist in
> "x/post/note.html.twig" at line 3.

The shopper sees a page without your note, never a broken page. So when a slot stays empty, read the log. For a
value that may be missing, say so in the template: `{{ days|default(3) }}`, or `{% if days is defined %}`.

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
| `<script>…</script>` in the template | removes; a script is a file of its own |
| `<style>…</style>` | removes; a stylesheet is a file of its own (below) |
| `onclick="…"` and every other `on…` attribute | removes the attribute |
| `<form>`, `<iframe>`, `<object>`, `<meta>`, `<link>` | removes |
| `id="total"` | removes; your ids start with `x-<extension>`: `id="x-post-note"` |
| `data-price="1"` | removes; your data attributes are `data-x-<extension>-…` |
| `style="color: red; padding: 8px"` | keeps: colours, fonts, spacing, borders, sizes, flex and grid |
| `style="position: fixed"` | removes that declaration; a style may not move a box over the page |
| a link to `javascript:…` | removes; a link goes to a path, `http(s):`, `mailto:` or `tel:` |

You do not have to remember the table. **The check tells you.** Save a template with something that will be
taken out, and the findings name it and say what to do instead:

> templates/note.html.twig: An "onclick" attribute does not run in an extension's template: listen for the event
> in a script under assets/ (addEventListener).

> templates/note.html.twig: The "data-price" attribute is taken out of an extension's HTML: name its data
> attributes data-x-post-…, which no other script reads.

Your HTML is also printed inside a box of the shop's,
`<div class="orillacart-extension" data-orillacart-extension="post">`, and cannot paint outside it. Size what you
show to the space it is given.

### A stylesheet of your own

A `style` attribute is fine for a frame and some padding. For more, give the extension a stylesheet. It is a
file, like a template:

1. Add the file `assets/post.css` with your CSS: `.x-post-note { border: 1px solid currentColor; padding: 12px 16px }`.
2. Ask for the permission to serve files, in the `extension` block: `needs: { assets: serve }`.
3. Print it at the top of the template: `{{ asset('post.css') }}`, and use the class: `<div class="x-post-note">`.

The shop publishes the file when the extension is enabled and links it on the pages where your template is
printed, once, however many of your templates ask for it. A stylesheet styles the whole page it is on, not only
your box, which is why it is a permission the manager grants. Begin every class with `x-<extension>`, so that
your rules touch nothing of the shop's or the theme's.

A script works the same way, from `assets/post.js`, with `needs: { assets: [serve, scripts] }`.

The full list is in the [reference guide](../../extension-scripts-guide.md#10-templates-and-slots), under "What
a template may print".

## A template has a budget too

A script may run 100 000 steps (Lesson 3). A template has the same kind of limit: 100 000 turns of its loops, two
seconds, and texts of at most 1 MB. A template that only prints a finished map never comes near them. One that
runs into them is computing, and its work belongs in the handler.

## Replacing one of the shop's own templates

Slots add. Sometimes you want to change what the shop itself shows, for example the whole layout of the product
page. An extension that declares `needs: { templates: override }` may ship a file with the name of one of the
shop's templates, such as `templates/storefront/product.html.twig`, and the shop uses it in place of its own.

Reach for this last. An override is a copy, and when a new version of OrillaCart improves the original, your copy
does not follow: the Extensions screen marks it as out of date, and someone must bring the change over. A slot
never goes stale.

## What you have learned

- The handler computes, the template shows.
- `{{ value }}` prints, `{{ value|filter }}` changes it on the way, `{% if %}` and `{% for %}` decide and repeat,
  `{# #}` comments.
- What `{{ }}` prints is escaped; `|raw` is for HTML you made yourself.
- `__('…')` marks text for translation; `format` fills in the changing parts.
- `slot "name" { template: "file" } fn(context)` adds to a place in the shop's own pages;
  `context.arguments` is what that place passes.
- A template prints only what is allowed. Scripts, styles, `on…` attributes and foreign ids are taken out, and the
  check says so beforehand.
- A stylesheet or a script is a file under `assets/`, printed with `asset()`, and needs a permission.
- Prefer a slot to an override.

## Exercises

1. Show "Free delivery!" in the note instead of the price when the price is zero. Decide in the handler (hand the
   template a `free: true`) and only print in the template. Why there?
2. Number the countries in the note with `loop.index`, and print the last one in bold with `loop.last`.
3. Add the note to the cart as well, above it, with the same template and no handler. The cart shows nothing:
   find out why, and repair it in two ways, once in the template with `default` and once by giving the slot a
   handler. Which is better here?
4. Put `<script>alert("hi")</script>` and `onclick="alert(1)"` in the template and save. Read the findings. Then
   look at the page's source in the browser: what arrived?
5. Hand the template the text `"Tom & Jerry <cartoons>"` from the handler and print it with and without `|raw`.
   Explain the difference in what the visitor reads.
6. Use `context.arguments[0]` in the handler to print the product's id in the note, for now. (Lesson 14 turns the
   id into the product.)

Next: Lesson 11, *Records and fields*.
