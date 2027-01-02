# 21. Extensions and integrations

**This chapter:** adding to the shop with extensions, and connecting it to other systems with API keys and
webhooks. Written for the owner who installs and decides; Part III is for whoever writes extensions.

## Extensions

An extension adds something the shop does not do by itself: a courier, a loyalty programme, trade accounts, a
rule about what a cart may hold.

Extensions are written in OrillaScript, a small language made for this shop. That matters to you for one
reason: **an extension can do only what you allowed it to.** It cannot read files, reach the database, or
talk to the internet, except through doors the shop holds open or shut.

### The list

**Settings › Extensions** lists what is installed:

| Column | Says |
| --- | --- |
| **Extension**, **ID**, **Version** | What it is |
| **State** | **Draft**, **Enabled**, **Disabled** or **Needs enabling again** |
| **Failed lately** | The functions of it that failed in the last week, if any |

| State | Means |
| --- | --- |
| **Draft** | Installed. Does nothing yet. |
| **Enabled** | Running |
| **Disabled** | Switched off by a person. Its files, settings and records stay. |
| **Needs enabling again** | Does not run: what the database holds of it is not what a manager enabled |

### Installing

**Import** takes an extension's file (a zip). It arrives **as a draft**: installing changes nothing in the
shop. **New extension** starts an empty one, to write here.

### Looking first

Open the extension and press **Preview**. Choose one of its views under **View**, and **Computer** or **Phone** for how
wide it shows. Each view is listed once for each example the extension brings (a customer without an order, a very long
name), and once without one.

- **What it shows is made up**: the products are the shop's samples, and none of your customers or orders is read.
- **It can do nothing.** A button that would put a product in the cart, open a page or save something does not, and a
  line under the view says so.
- The top says whether **customers see this** already, or whether it is **not enabled yet**, and which version it is.
- Its colours and fonts are near to your theme's, not the same. Look at the real page once it is enabled.

### Enabling: the moment that matters

Open the extension and press **Enable**. The dialog **Enable the extension** lists everything it asks for.
Read it as you would read what an app asks for on your phone.

| It asks to | Means |
| --- | --- |
| read **products** | See the catalogue |
| read **orders** | See what was bought, by whom, and where it was sent |
| read **customers** | See names, emails and addresses |
| change **prices** | Set what customers pay: prices, discounts and fees, down to nothing |
| take **payments** | Take your customers' payments, and say which orders are paid |
| reach an address on the internet | Send data to that address, and that one only |
| **send email** | Write to your customers in your name |
| serve **assets** | Show things with a script and a design of its own, in a closed frame that cannot reach the rest of your page |
| keep values in **visitors' browsers** | Remember something small, such as a size chosen, in the visitor's own browser |
| show another site | Show maps, videos and pictures of that site and link to it, in your shop and its emails; that site learns your visitors' network addresses |

For the internet, the dialog names each site the extension may send data to. It also names the headers its addresses
read to check who sent a request, such as `x-acme-signature`: a provider's proof that a message is its own.

The dialog also runs the extension's own tests and names those that fail. It does not stop you: an urgent fix need not
wait for an old test. But ask whoever wrote it what a failing test means before you enable it.

Ask one question of each line: **does what this extension does need that?** A courier needs to reach the
courier's address. It does not need to read your customers.

**Reading orders or customers is the grant to think about longest.** The shop shows no picture or link of a site you
did not agree to, so nothing leaves by itself when a page opens. But no check can stop an extension that sees a
customer's email from passing it on some other way. Grant it to an extension you trust, from someone you trust.

You may grant some and refuse others. The extension then runs with what it got.

An extension that asks to keep values in visitors' browsers adds a choice under the list of extensions, **In your
visitors' browsers**. It holds for all of them: **Once the visitor agreed in the cookie notice** (the usual one, which needs a
cookie notice that works with WordPress's Consent API), **Always** or **Never**. Nothing is ever kept on the checkout.
If you allow it, say so in your privacy policy.

### Settings and secrets

An enabled extension shows its own settings: an account number, a key, a threshold. A **secret**, such as an
API key, is kept sealed, never shown again in full, and never written into a log.

### Updating

A new version is imported over the old one with **Replace it**. Two things then protect you:

- **The shop keeps running the files that were enabled.** The new files do nothing until a manager presses
  **Enable the new files**. If the new version asks for more than the old one had, that is when you are
  asked.
- **Replacing forgets the extension's secrets**, and those of the payment methods and couriers it brings, which
  are then off until you set them up again; unless you say that the file is a new version of the same
  extension. An extension's id is only a name a file gives itself; a stranger's file could claim the same
  name, and must not inherit a key.

### When something is wrong

- **Disable** stops an extension at once. Everything it added leaves the shop; nothing is deleted.
- **Recent runs**, on the extension's screen, lists what it did and how each run ended, with its messages.
- **Versions** lists the files as they were after each change. **Restore** brings an earlier one back, and
  again, nothing runs until you enable.
- **Uninstall** removes the extension with its settings, records and field values. The shop offers an export
  of the records first.

The shop protects itself, too. Each run has a budget of time and work; an extension that exceeds it is
stopped for that run. A broken extension does not take the checkout down with it: where it fails, the shop goes on
without it. The exception is one that checks carts or answers at checkout, such as an age check: while its check
fails, no order it should have checked is taken, and **Home** says so. Disable it if you want to sell without it.

An extension that fails stays enabled, and you are told: on **Home**, on the extension's page, which names what
failed, and by email. **When an extension fails**, under the list, switches the email off; it goes to the site's
administration address, at most once a day for each extension, and never quotes a customer.

**Needs enabling again** means that the shop no longer trusts what it holds of the extension. What a manager enables, the
files and the permissions, is signed with the site's own keys, and only what carries that signature runs. It is missing
after an update from a version without this check, and after the site was moved, copied or given new security keys (the
salts in `wp-config.php`). If none of these happened, somebody may have changed the database: look through the
extension's files and what it asks for, or restore a version you know, before you press **Enable again**.

### Where extensions show up

An extension can add, each under its own name: a shipping or payment method; a tile on **Home**; fields on
products, orders and customers, with columns and filters in their lists and their exports; a page in the
**Shop** menu; blocks and pages on the storefront; parts you place in your emails (Chapter 16); tools for the AI assistant.

What an extension prints on your pages is cleaned as it is printed: it cannot bring scripts of its own onto a
page, except files you allowed it to serve.

### Choosing extensions well

- **Know who wrote it.** An extension is someone's code running in your shop, however well fenced.
- **Read the permissions before the description.**
- **Try it with test orders first** (Chapter 19).
- **Fewer is better.** Each one is something more to update and to understand when a customer calls.

## API keys

Other systems (an accounting app, a warehouse, a script of your own) talk to the shop through its API. Each
gets a key under **Settings › Integrations › API keys**.

| Field | Says |
| --- | --- |
| **New key for** | What uses it, such as *Accounting* |
| **It is for** | **An app or a script (the shop's API)**, or **An AI assistant (MCP)**. Nothing is chosen for you. |
| **It may** | **Read only**, or **Read and change** |
| **Within the role** | The staff role it works within (Solution 11). Nothing is chosen for you. |

**Make the key** shows the key once. Copy it then; the shop keeps only a sealed form and cannot show it
again.

A key opens one door, by whom it is for. An app's or a script's key calls the shop's API, and not the
assistant's address. An assistant's key opens the assistant's address only (Chapter 19): there it asks you
before what you chose, which the API would do unasked. The choices for an assistant (**Choose…** in the list)
are offered for an assistant's key alone.

A key acts as the shop manager who made it. The list shows each key's name, what it may do, whose it is, and
when it was last used. **Revoke** ends it at once.

- **One key per system.** When the accounting app is replaced, you revoke one key and nothing else stops.
- **Read only** wherever that is enough.
- **Revoke a key that shows "never used"** after a month.

Keys are made, listed and revoked, and webhooks are managed, by someone logged in to the site. A key cannot do
it, and neither can one of WordPress's application passwords: the shop counts it as an app's request, as a key
is.

## Webhooks

An API key lets another system *ask* the shop. A webhook lets the shop *tell* another system, the moment
something happens.

**Add a webhook** asks for a **Name**, the **Address** to tell, and which events it **tells of**:

| Event | Happens when |
| --- | --- |
| **Order placed** | An order is made |
| **Order paid** | Its money arrives |
| **Order status changed** | It moves on |
| **Order refunded** | Money goes back |
| **Order deleted** | It is removed |
| **Product changed** | A product is edited |
| **Stock changed** | A count changes |

Plugins may add events of their own, such as *A customer booked an appointment*; they stand in the same list, and
leave it while the plugin is off. Before you tick one, ask the plugin's maker what it sends.

Each event is sent to the address, signed with the webhook's secret, so that the receiver can check it truly
came from your shop.

If the receiver does not answer properly, the shop tries again, up to six times over a day. **Switch off
after this many failed events in a row** stops a webhook whose receiver has gone away, so that it does not
fail for ever; 0 means never.

Test orders are told to no webhook.

## Good practice

- **Keep a list** of what is connected to your shop and why. The screens show it; reading them twice a year
  is the list.
- **When someone leaves the business**, revoke the keys they made and the apps they connected.
- **Send personal data only where it is needed.** A webhook for *stock changed* gives a warehouse what it
  needs without a single customer's name.

Next: Chapter 22, *Keeping the shop healthy*.
