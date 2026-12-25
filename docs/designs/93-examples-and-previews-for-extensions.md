# 93. Examples and previews for extensions

Status: built (PLAN 1386, 1396–1402), agreed 2026-12-25.

Whoever writes an extension, a person or an assistant, can see what it shows and check that it works with given data
before anyone enables it. No other service is called, nothing is kept, and no private data is read.

It came from a carousel written over the assistant's tools alone (2026-12-24): its own tests passed, its block failed
on the first real price, and only a second shop showed that. `extensions_preview` takes enabled extensions only, and no
blocks.

## The example file

`examples/<name>.json`: one situation, as data. It counts among the extension's 50 files and follows their size limit.

```json
{
  "title": "Two parcels on the way",
  "now": "2026-12-25 10:00",
  "settings": { "api_key": "made-up" },
  "shop": { "shop.orders.find": { "id": 7, "number": "1007" } },
  "http": [
    {
      "request": { "method": "GET", "url": "https://api.carrier.example/parcels", "query": { "order": "1007" } },
      "response": { "status": 200, "json": { "parcels": [{ "code": "A1", "state": "moving" }] } }
    }
  ],
  "shows": [{ "kind": "site_block", "name": "tracking", "settings": { "count": 3 } }]
}
```

| Field | Holds |
| --- | --- |
| `title` | What the situation is, for the list a person chooses from. The only one required |
| `now` | The time the run stands at, in the shop's zone; the present when left out |
| `settings` | The extension's settings, by key. One it does not declare is refused |
| `shop` | The answers of the shop's reads, with the keys a test's `shop` map takes today. An amount is `{ "$money": "9.00" }` |
| `http` | The answers of other services, each with the request it belongs to |
| `shows` | The views to draw: `kind`, `name`, and what the shop would hand it (`settings`, `query` or `arguments`) |

A field the format does not name is refused with its place in the file, when the file is saved. The file has no
conditions, no references to other files and no expected results: what should come out is said in a test.

### How a request is matched

- `method` and `url` are required; a `url` that ends in `*` matches what starts so, as today.
- `query`, `headers`, `json`, `form` and `body` are compared when written, and may be left out. In a map, the fields
  written must be there and equal, and others may stand beside them. A list must be equal whole.
- Entries with the same request fields and values share one sequence of answers. Object field order is immaterial,
  `2` and `2.0` are equal in JSON, and list order matters. The last answer repeats.
- A written `json` field requires a body that can be read as JSON. Only a valid JSON `null` matches `"json": null`.
- A request nothing matches fails the run. The message names the request and the nearest entry with what differs.
- An answer nobody asked for is reported beside the result and does not fail it.

The `http` map written inside a test stays, for short tests. It is read into the same entries, so there is one matcher.

## In a test

```
test "both parcels are listed" { example: "two-parcels" } fn() {
  let shown = views.show("site_block", "tracking", { settings: { count: 3 } })
  assert shown.data.parcels|length == 2
  assert "A1" in shown.html
}
```

`example` gives the test the file's situation; `now`, `settings`, `shop` and `http` written in the test go over it.
`views.show(kind, name, given?)` exists in tests alone and answers `{ html, data }`, as the shop would draw it.

Every test run also draws what each example `shows`. A view that fails is a failed test, named after the example.

## The preview

One tool, `extensions_preview`, for every kind of view: `site_block`, `product_block`, `page`, `admin_page`, `slot`,
`route` (GET) and `email_part`. It takes an `example`, or what the shop would hand the view. It answers the HTML, the
handler's data, the requests made and the answers nobody asked for.

It runs the saved files, enabled or not, and says which version that is and whether customers see it already.

**A preview is a test run that shows instead of asserting.** Both go through one owner, so they cannot differ in what
they may do.

## What a test or a preview may read

Read-only is not enough: a preview answers whoever asked, and an assistant's answers leave the shop.

| | |
| --- | --- |
| The example's data | yes |
| What the run itself made (a test's customers, products and orders) | yes |
| The product mockups (below), where the example gives none | yes |
| The shop's customers, orders, products and categories | no: only the example's |
| The extension's stored records, fields and cached values | no: they start empty |
| Its saved settings and secrets | no: only the example's |
| Other services | no: only the example's answers |

**No real product either.** `shop.catalog.list` leaves out drafts, private products and those behind a password, but it
cannot know of a shop that is closed as a whole: a trade shop behind a login, a members' plugin that hides pages. An
exception for "what every visitor sees" would be wrong there, and it would make a test's result depend on the shop.

**The product mockups** are one fixed set the shop brings for `shop.catalog.list` and `shop.products`: an ordinary one, one
on sale, one with choices and prices from-to, one sold out, one on backorder, one whose price is hidden, one without a
picture and one with a very long name. They have the fields and kinds a real answer has (a price as text, `physical`
and `virtual`), and a contract test holds them to it. So an extension that lists products is previewed without writing
an example, and meets at once the products that most often break one.

**So a run starts in an empty shop with the product mockups in its catalogue.** A search finds what the run made, a find of
anything else answers null, and the extension's records are kept under a name of the run's own. This holds whatever a
manager granted, for enabled extensions and new files alike. It is the list of what is allowed: a function of the
shop's that does not say how it works in a test is refused. A test then passes or fails the same in every shop.

What a run writes is rolled back. Mail, jobs and calls out are recorded, never made. A failed preview or test never
counts towards stopping the extension that customers use, nor goes in its run log.

## The owner's Preview

Beside **Enable** and **Enable the new files**, for who may enable the extension:

- a list of the views and examples, at phone and at computer width;
- always in the sandboxed frame, also a view that would stand in the page itself, as nobody has agreed to this code yet;
- the frame may draw, measure and show a notice. Adding to the cart, following a link and calling the extension's
  routes do nothing there and say so;
- it says "Not enabled yet" or "Customers see this", with the version.
- its document holds the files' scripts and styles, as files nobody enabled are on no address of the site. Pictures of other
  sites show only from those a manager has granted already. The theme's look comes from its settings (`theme.json`), as no
  page of the shop is around the frame.

The Enable window runs the tests and names the ones that fail. **It warns and does not refuse**: an urgent fix must not
wait for an old example.

## Beside it

**The width of an add-on's block** (built, PLAN 1396). WordPress adds the settings of a block's `supports` (`align`,
`style`) once, at `init`, and add-ons' blocks are registered on `wp_loaded`; so they had none, and the assistant was
refused a width the block has. Both places that register them now ask WordPress to add them.

**The guide.** What a frame's script may do on the page is generated from `allowed.ts`, as the functions are from the
code. The reference says that a listed product's `price` is text for `money()`, and its `type` `physical` or `virtual`.
A carousel is the worked example. For another service's data the guide recommends a scheduled job that stores it and
a view that reads what is stored; and the provider's own test account as the check after enabling.

## What this does not do

- **Prove that a service answers as the example says.** The provider's test account does, after enabling.
- **Show an assistant how a page looks.** A server cannot be counted on to run a browser, and a screenshot service would
  be sent the shop's pages. An assistant with a browser looks at the live page; the owner looks at the Preview.
- **Find what only real orders break.** An example holds such a case once it is known.

Not now: saving a real answer as an example (personal data and keys would have to be taken out first); checking
examples against a service's published description; a mock server.

## Decided

1. Expected results stand in tests, not in the JSON: a second place for them would grow into a second language.
2. A failing example warns when enabling; it does not refuse.
3. The `http`, `shop`, `settings` and `now` written in a test stay, read by the same code.
4. Tests and previews read nothing of the shop, its products included (the table above), agreed 2026-12-25.

## To find out while building

- ~~The run's own records starting empty~~: they are kept under a name of the run's own, in a transaction rolled back.
- ~~How many tests lean on granted reads today~~: none of the examples', starters' or samples' did.
