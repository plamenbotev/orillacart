# The AI assistant (MCP)

The shop has an MCP server built in. An AI client that speaks MCP (Claude, ChatGPT, Cursor, VS Code and others) can
manage the shop through it, as the shop manager who connected it. Every change it makes is in the change
log, marked "through the AI assistant" with the key's name.

## Connect

Give your AI app the shop's address:

```
https://your-shop.example/wp-json/orillacart/v1/mcp
```

The app sends you to a screen in your shop's admin. Log in, and choose whether it may only read or also change
things. Your yes shows in Shop → Integrations as a key labelled as an app you connected; revoke it there to
disconnect.

- **Claude (claude.ai and Claude Desktop)**: Settings → Connectors → add a custom connector with the address,
  then connect it.
- **ChatGPT**: in its settings, add an app (a connector) with the address and OAuth, then connect it.
- **Claude Code**: `claude mcp add --transport http my-shop https://your-shop.example/wp-json/orillacart/v1/mcp`,
  then `/mcp` in Claude Code to log in.
- **Cursor** (`~/.cursor/mcp.json`) and **VS Code** (`.vscode/mcp.json`, under `"servers"` with
  `"type": "http"`): `{ "mcpServers": { "my-shop": { "url": "https://your-shop.example/wp-json/orillacart/v1/mcp" } } }`.
  Each opens the log-in screen when it first connects.

Logging in needs the site on https (a local site may use http) with pretty permalinks. Claude.ai and ChatGPT
can connect no other way.

### With a key

A client or script that cannot log in, or a site that cannot offer it, connects with an API key. In Shop →
Integrations, make one, and under **It is for** choose **An AI assistant (MCP)**. Choose the staff role it works within (Order desk, Catalog editor, Bookkeeper… or Shop
manager): no role is chosen for you, and a key without one is not made. The assistant can do what that role allows
and what you may do yourself, checked at every call, and is shown only that role's tools; a key is never an
administrator of the site, whoever made it. A **read** key changes nothing within its role; a **read and
write** key may change what the role may. Connecting an app by logging in asks for the role on the same page. A key is its maker's: a shop manager sees, chooses for and revokes
only their own keys, and an administrator all of them.

A key says who holds it, and opens one door. An assistant's key, like an app connected by logging in, opens this
endpoint only: any other address of the shop's API refuses it (403, `orillacart_assistants_key_forbidden`). What
you choose for the assistant below, such as being asked before a refund, holds at this endpoint; the API's routes
would do the same work unasked, so the assistant's key does not open them. A key made for **An app or a script
(the shop's API)** opens the API and not this endpoint (403, `orillacart_integrations_key_forbidden`). Nothing
is chosen for you: a key that does not say who holds it is not made.

Send it with each request:

```
Authorization: Bearer oc_…
```

Without pretty permalinks the endpoint is `https://your-shop.example/?rest_route=/orillacart/v1/mcp`.

**Claude Code**

```sh
claude mcp add --transport http my-shop https://your-shop.example/wp-json/orillacart/v1/mcp \
  --header "Authorization: Bearer oc_…"
```

**Cursor** and **VS Code**

```json
{
  "mcpServers": {
    "my-shop": {
      "url": "https://your-shop.example/wp-json/orillacart/v1/mcp",
      "headers": { "Authorization": "Bearer oc_…" }
    }
  }
}
```

**Claude Desktop** takes a server that needs a header through `mcp-remote`:

```json
{
  "mcpServers": {
    "my-shop": {
      "command": "npx",
      "args": ["mcp-remote", "https://your-shop.example/wp-json/orillacart/v1/mcp", "--header", "Authorization:Bearer oc_…"]
    }
  }
}
```

Some hosts drop the `Authorization` header before PHP sees it. Send `X-OrillaCart-Key: oc_…` instead.

Shop → Integrations shows the address, these lines (with a new key filled in when you make one), and a button
that checks the shop's host passes the `Authorization` header on.

## What each key's assistant may do

In Shop → Integrations, **Choose…** beside an assistant's key (each app you connected has one; an app's or a
script's key has no such choices) sets, for the assistant that uses it:
- **Ask me first when**: money moves, something is deleted, customers hear of it, the shop opens or closes, or
  a page customers read (the terms, shipping and payment) goes live, changes or comes down, or something else in
  the shop changes (any other change that is not plainly harmless: a currency rate, a gift card's dates, an
  add-on's tool or route that names no risk). All six are ticked to start. A tool that runs code whose effects
  no one can name before it runs (switching an extension on, running one of its functions, an add-on's order action) asks
  whenever any of them is ticked: it may move money or tell customers, so no choice is got around through it. A client that can ask you (MCP elicitation, revision 2026-07-28) shows the
  question in its own window, and the tool runs only on your yes: accepting the question is the yes, and
  declining it, or unticking its box before accepting, stops the call. The question says what the call would do,
  with the shop's own names, as far as the key's role may look: a key that may erase a customer's order but not
  look at orders is asked about the order by its number, not by the buyer's name and email. The question says
  what the tool does and what the call gave it then. It leaves nothing it changes out: each value from what it is to what it becomes,
  also those the call leaves out where that sets them back ("left out"), and of a password or key only that it is
  a new one. For some that is a refund with its amount, the order and customer, how the money goes back and
  whether the items go back in stock; an email or note with whom it goes to; a gift card's or store credit's
  balance before and after; what a deletion deletes; a settings file setting by setting; a return with its items,
  their worth and your words to the customer; a product going on sale with all its texts and pictures; an import's
  columns and first rows; the files an extension's replacement changes; the whole
  plan when applying the setup; the page and its text when publishing; for enabling an extension, what
  each of its permissions lets it do, the sites it may call, and each of its files with a fingerprint; for
  switching one off, what stops. What customers wrote in it stands
  as a quotation, each line after a `>`, and a character that shows nothing or turns the text stands as `�`. A yes covers what you read: if
  that changed before the call runs (an extension's file edited, an order's items changed), the call does not run
  and the assistant has to ask again. Most apps today speak an earlier
  revision and cannot ask: the assistant then gives you a link to the shop's approval page, where you, logged in,
  read the same and answer. Once you say yes there, the assistant makes the same call again and it runs, once;
  the link lasts 15 minutes. A call the shop would refuse whatever you say is refused at once, and you are not asked.
  Any tool asks too, whenever a box is ticked, when it is told to fetch a file from a web address (`file_url`): the
  address can carry what the assistant read here to whoever runs that site. A file sent with the call does not ask
  by itself.
- **Where you say yes**: on the shop's page (the default), or in the app's own window. On the page, every
  question goes to the shop's approval page behind your login; an app that can open links (URL-mode
  elicitation) opens it for you. In the app's window, the app reports your answer, so anything that holds the key
  (the app itself, a script with the key in its settings, a model steered by text in the shop's data) could say
  yes for you: choose it only for an app you watch. A call that comes without a key, such as one with a WordPress
  application password, has no such choice kept for it: it is always asked on the shop's page.
- **Not asking again for a while**: for pages customers read and other changes (never money, deleting,
  customers hearing of it or the shop opening), the shop's page also offers "Yes, and don't ask again for this
  tool" for 15 minutes, an hour (the default) or 4 hours, or not at all, as you choose for the key. Until the time
  runs out that tool runs with any arguments for whoever holds the key, unasked (but for a web address, which asks
  each time); the yes is in the change log, and
  the key's Assistant settings list what is not asked again, to ask again for one or all. The app's own window
  never offers it, since the app would be answering for you. Choosing "not at all" takes back what was given.
  Connecting an app again asks for your yes anew, and starts these choices from the defaults.
- **What it may use**: the shop's areas and each add-on's tools. An area added later is offered until you untick
  it.
- **How the tools are listed**: an app gives the assistant the whole list before any work is done, and there are more
  than 300. So a new key lists the everyday ones (orders, products, stock, customers, coupons, reports, the shop's
  pages), and the tools that find, describe and run all the others: `find_tools`, `describe_tool`, `run_reading_tool`
  for those that only read, `run_tool` for the rest, which asks you as the tool itself would. An add-on's tools are
  found the same way. Or list all of them, for an app that sorts through many tools itself, or only the finding ones.

A read key is offered only the tools that read, whatever is ticked.

## What it can do

Every screen of the shop's admin has its tools: orders, products, customers, stock, tax, shipping, payments,
coupons, reports, emails, settings and the setup, one tool per step. Products' names, texts, categories and
pictures, the categories themselves, the media library's pictures and the shop's own pages (the shop, cart,
checkout and account pages, and the legal pages) have their own tools. The site's other pages are not the
assistant's. Publishing one of the shop's pages, changing one that is published, or taking one down asks
you first, under its own tick: "a page customers read goes live, changes or comes down". Products are the same:
`create_product` makes a draft and `change_product_content` changes only one customers do not see, while
`publish_product` puts one on sale, changes one on sale, or takes it off, and asks.
What a key saves as a page's or a product's text is cleaned of scripts as a shop manager's is, an
administrator's key too: the words are the assistant's, which read the shop's orders and reviews. Its pictures, films and files come from
the shop's own site (`upload_image` puts one there); its links may lead anywhere. A setting a block does
not have, or HTML the editor could not open, is refused with what the block has (`show_blocks` tells it beforehand),
and a page changed since the assistant read it is not overwritten.

**The cart, the checkout and the account** can be rearranged as in the editor
([design 92](designs/92-the-assistant-arranges-the-cart-and-checkout.md)). The assistant reads their parts
(`show_page_layout`), shows another arrangement on a copy nobody but you sees and which takes no order
(`try_page_layout`), and puts it on the page after your yes (`change_page_layout`); `reset_page_layout` goes back one
step, or to the original. The parts an order needs cannot be left out, and the page stays private whatever is on it. The
site's header, footer and menus are not the assistant's.

Changing who issues the invoices and the bank details printed on them, or which customers are in a group (and so pay its
prices), asks as money does; pointing the shop at another search server asks as a change. So do the tools that change what the
shop charges or where it sends: a tax rate, group, setting or exemption, a carrier and its rates, a product's or a
variation's price, an attribute set (what each choice adds to the price of every product using it), a customer's address, the settings of customers, gift cards, reviews and the newsletter, a
checkout form, a product's download file, an extension's settings, and starting a product import (its rows set
prices and publish). Stock counts ask too (a wrong count sells what is not there, a nought stops a product
selling), and so does adding the sample products and orders to the shop. Uploading an import's file does not:
nothing changes until the import starts, which asks; its products' texts are held to the blocks the assistant may
write anywhere else. Turning a stockroom on or off, trying failed jobs again, putting refunded items back in stock
and saving the translations of an extension's words ask as well.
Add-ons can add theirs (docs/extensions.md, "Tools for the AI assistant"). A tool runs the same request the admin's screen sends, with
the same checks, so it can do nothing the manager could not. Some parts are left out on purpose: API keys and
webhooks are managed by a manager logged in, never with a key, nor with one of WordPress's application passwords,
which counts as an app's request as a key does. A key reaches what its assistant may: a route
the assistant is kept from answers a key only when it says it may (`#[Route(keys: true)]`), as the
assistant's own endpoint does. Only the tools that only read are also WordPress abilities, since abilities
cannot ask you first. Whichever way a tool is reached, its answer and the details of a refusal are held to the
rights of the records in them, as a REST answer is: a tool under the catalogue's right cannot hand a member of
staff a customer their role does not show them.

For products, a file (an import, a download) is sent as base64 or as an address the shop fetches. The shop
fetches only public addresses, up to 100 MB.

On a site in several languages, a client that sends `X-OrillaCart-Locale` (such as `de_DE`) with its calls gets
the shop's content in that language where a tool reads it as shoppers do (names, a quote, the shipping options);
the shop's own records (orders, the admin's lists) stay in the shop's words.

Besides tools, the server offers a resource, `orillacart://shop`, with the shop at a glance (name, country,
currency, whether visitors can order, what still stops it), and three prompts: **Set up my shop**, **Review
today's orders** and **What is running low**.

## Trying the shop out

An assistant that tries the shop out (a test customer, a test order, an extension's checkout) marks what it makes
as test data: `create_customer` and `create_order` take `test: true` (a network of sites has no test customers,
only test orders), and every order of a test customer is a test
order too. Test data is never emailed, whatever its address; a test order takes no invoice number, issues no gift
card, is told to no webhook and no tax service, and is left out of the reports, lifetime values and exports, of
the carts counted abandoned or won back and of the agents' sales (PLAN 1153) (the
orders list shows it with a "Test" badge; `GET /orders?test=yes` lists it). `show_test_data` counts it and
`remove_test_data` removes it: open test orders are cancelled first, so their stock comes back, then they and the
test customers' accounts go. Sales and real customers are never touched.

Besides, no email ever goes to an address that cannot be delivered: the names reserved for examples and tests
(`example.com`, `.test`, `.invalid` and the like). A site adds its own with the filter
`orillacart_undeliverable_address`.

## Protocol

The endpoint speaks MCP's Streamable HTTP transport with JSON answers: revision 2026-07-28 (stateless,
`server/discover`) and the earlier 2025-11-25, 2025-06-18 and 2025-03-26 with their `initialize` handshake. It
keeps no session and opens no stream; `GET` answers 405. A browser's `Origin` must be the site's own, or one the
`orillacart_assistant_origins` filter adds:

```php
add_filter('orillacart_assistant_origins', static fn(array $origins): array => [...$origins, 'http://localhost:6274']);
```
