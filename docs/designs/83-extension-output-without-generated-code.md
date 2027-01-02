# 83. What extensions show: no generated code, and none of their code in the shop's pages

Status: decided 2026-12-22. Built: the server's side (PLAN 1275–1279: extensions' templates, no Twig in the
companion, no extension code in the shop's pages) and the frame runtime, which the admin screens and the block
editors run on (PLAN 1280–1282, 1286), and frames on the storefront that wear the theme (PLAN 1283, 1284). What
other sites show, inside them, is built too (PLAN 1289), so is fetching a storefront frame's scripts once (PLAN 1291),
and the guide, the book and VS Code know it all (PLAN 1287). The owner's rule for every choice
here: the approach that is easiest to secure, without taking away an extension's freedom to look and behave as it
wants.

## Why

Design 82 removes generated PHP from scripts, but extensions still produce it another way. Their templates are
Twig, and Twig turns every template into a PHP class, writes it to a file and includes it. In the browser, an
extension's storefront scripts (`assets: scripts`) run on the site's origin with the shopper's session and cart in
reach. Its stylesheets run on the storefront with no policy over them. Each of these is a door that checks keep
shut. This design removes the doors instead:

- on the server, nothing an extension writes is compiled;
- in the browser, none of an extension's code runs in the shop's page or in a window that can navigate.

## Two kinds of output

1. **Plain**: HTML from a logic-less template, printed into the shop's page or email. It is cleaned, indexed by
   search engines and looks native. It serves slots, blocks, the pages an extension's routes return, and emails.
2. **Interactive**: a sandboxed frame. Inside it, the extension's JavaScript runs in a worker and draws through the
   shop's script. It serves admin screens, storefront widgets and a block's editor.

## Logic-less templates

- **What a template can do**, and nothing else:
  - print a value, always escaped for where it stands, text or attribute (`{{ name }}`);
  - repeat a section for each item of a list, with that item's fields in scope; sections nest (`{{#products}}…{{/products}}`);
  - show a section when a value is set, or when a list is empty (`{{^products}}…{{/products}}`);
  - print the current item (`{{ . }}`);
  - include a partial of the extension's own package.
- **What it cannot do:** expressions, filters, calls, raw output, or including anything outside its own package.
- **The script prepares every value.** It formats with the script language's own filters (`|replace`, `|map`,
  `|round`…) and functions. Those filters and the `|` operator stay exactly as they are; only templates have none.
  Money is the exception that needs no preparing: a template prints it as the shop writes prices, in the currency
  it is in, and `price.text(amount)` writes it the same way for a sentence the script makes. Both call the shop's
  one writer of prices (`MoneyText`), which the shop's Twig `money` filter calls too.
- **Words** a template shows are written in double quotes, `{{ "Add to cart" }}`, read from the extension's
  translations and listed for translators with their line; a sentence with a value in it is the script's. Each
  rule then has one owner, and the checks and budget of scripts apply to it.
- Anything conditional, such as "first", "on sale" or "out of stock", is a field the script sets.
- HTML can be inserted only as the output of a host function that cleaned it.
- **How it runs:**
  - a template is read from the files the extension was enabled with and parsed into a tree once a request (a tree
    is plain data; there was nothing a signed store would add);
  - it is rendered by walking that tree, with every section repeat and every value printed counted against the
    run's budget;
  - a render a script asks for (`view()`, `respond.html`) counts against the run's budget; one the shop asks for (a
    slot, a page, an admin screen) has 100 000 steps and 2 MB of HTML of its own; partials nest at most 8 deep;
  - nothing is compiled, written as code or included.
- **Emails** from extensions use the same templates, inside the shop's email layout.
- **Admin screens** use the same templates for the frame's document, so there is one template language
  everywhere.
- **The shop's own templates stay Twig.** They are the plugin's code, not an extension's input. The owner's edited
  templates are a separate question (PLAN 1259).

## No template overrides

Extensions no longer replace the shop's templates. They add to pages only through slots and blocks.

## Plain output in the shop's page

- **No JavaScript from extensions.** The `assets: scripts` permission goes, and so does `asset()`: nothing prints
  an extension's file into a shop's page. Files under `assets/` are served (with `assets: serve`) for the frames
  only: an admin screen names its scripts and stylesheets in its declaration (`assets: ["screen.js"]`), and a
  block's editor its script; the check says when a file named is not the extension's. An SVG is always served
  cleaned, and one that does more than draw is not served.
- **No extension stylesheets.** Plain HTML is styled by the theme, WordPress's block classes, and `style`
  attributes as the HTML cleaning allows them. An extension that wants its own design uses a frame.
- HTML stays cleaned by the existing allow-list.

## Interactive output: frame + worker

**The frame**
- `sandbox="allow-scripts"`: no same origin, so no cookies, session, cart or nonce; no forms; no popups; no
  navigating the shop's page.
- Its document is written by the shop, never by an extension's route, so no extension answer can redirect it.
- Its page policy:
  - scripts: only the shop's own;
  - stylesheets, images and fonts: only the site's and the package's files;
  - no network connections (`connect-src 'none'`), and no form addresses (`form-action 'none'`).

**The worker**
- The extension's JavaScript runs in a worker started inside the frame. A worker has no window, document or
  location, and inherits the frame's policy, so it has no network either.
- The frame's window holds only the shop's script. Nothing an extension writes can call `location`, follow a link by
  script or add a meta refresh.
- **The browser holds the frame in place too** (PLAN 1320). A page's own policy cannot keep it from moving to another
  address; the policy of the page around it can. So the extension's page is in a frame inside the frame: the outer
  one is the shop's, with no script and the one rule `frame-src 'none'`, and lets nothing in it load another site,
  whatever asked for it. The rule is not on the shop's page, where it would stop other plugins' players and payment
  forms. The inner page greets the shop's page past the outer one and is answered through a channel of its own; the
  granted sites' frames are the shop's page's, over the outer one.

**Mirrored DOM**
- The worker gets a stand-in DOM. Each change becomes a message, and the shop's script makes the same change in
  the real document. Events go back to the worker as messages.
- The shop's script builds only what an allow-list of elements and attributes names. The list leaves out:
  - `<script>`, `<meta>`, `<base>`, `<object>` and `<embed>`; an `<iframe>` stays empty in the frame ("Other sites
    in a frame");
  - `on…` attributes, `javascript:` addresses (each address of a `srcset` is checked and written anew too), and SVG's `<set>` and `<animate>` on addresses;
  - `action` and `formaction`.
- **CSS is free** inside the frame: `<style>` elements, package stylesheets, animations and package fonts. The frame
  contains it, and the page policy stops it loading anything from elsewhere.
- **Images, video and audio** may come from the package, the media library, product images, `data:` and `blob:`.
- **Canvas:** the worker gets an `OffscreenCanvas`, so chart and drawing libraries render in the worker.
- **Reading layout** (2026-12-25, PLAN 1420): a worker cannot wait for its window, and libraries read sizes and styles in the
  same breath they use them. So the window draws the screen's HTML before the worker starts and sends its boxes and styles
  with it, then what changed after each batch and before each event (`layout.ts`); the worker answers from that (`seen.ts`).
  What was drawn a moment ago is one step behind, and the observers, which are the window's real ones, call when it is
  known. Nothing is measured for scripts that ask for nothing, the parts told of have a limit, and only the extension's own
  parts are told. `orillacart.measure()` still asks the window itself.
- Preact, React and Vue's runtime render through this DOM, and most libraries that measure do too.

**Links and forms**
- A link is drawn as usual, but the browser never follows it on its own. The shop's script catches the click, and
  the bridge opens a page of the shop in the shop's own window. An address elsewhere (`https:`, one `mailto:`, a `tel:`
  number) the page writes anew, shows and asks about before it opens, never from the checkout to another site (PLAN
  1423); it refuses any other.
- A form is drawn without an address. On submit, the shop's script passes its fields to the worker. The worker's
  handler sends them through `orillacart.api()`, which reaches only the extension's own routes. Those routes check
  rights, validate and are rate-limited as usual.
- File uploads are put off (decided 2026-12-22): see "Put off" below.

**The bridge**
- In the admin, as design 73 has it: the extension's own routes with the manager's nonce, notices, navigating
  within the admin, and the media picker.
- On the storefront:
  - the extension's own public routes, with the shopper's nonce added by the parent;
  - add to cart, through the shop's cart and its checks;
  - receive the product's current choice on connection, then only when its values change, including when a redraw
    leaves the page without a form for that product (PLAN 1575);
  - navigate to a page of the site;
  - grow or shrink the frame to fit its content;
  - after a click, copy a text or save a file of a listed kind under a name the page writes anew (PLAN 1422);
  - tell the same extension's other frames on the page something, as JSON (PLAN 1428);
  - keep a few small values in the shopper's browser, with a permission of its own, never on the checkout, and only as
    far as the owner's setting and the visitor's consent let it (PLAN 1427).
- Each message is checked by the shop's script in the parent page.

**On the storefront**
- Frames load lazily and carry a title for screen readers. Until one shows, it keeps the `height` its extension names, and
  plain HTML of the page stands there where it has a `meanwhile` template (PLAN 1424). The first positive height
  removes that placeholder even if the frame has already posted a notice. The notice stays visible (PLAN 1573).
- In the block editor a block's frame is drawn out of reach (`inert`), and the page's side is a preview's: it does
  nothing it is asked (PLAN 1425).
- They are never placed on payment or account-security pages. On the checkout they show since design 87, with a
  permission of their own.
- Their document comes from a cacheable address of the shop, with the package's files cached for long.

## The theme inside frames

A frame on the shop's pages wears the theme (PLAN 1284). The page around it has the theme already, so the page's
script (`extension-frame/theme.ts`) hands it on, in this order, each over the one before:

1. **WordPress's block styles**, so its classes (`wp-block-button`, `has-text-align-center`) work.
2. **The theme's design values:** the global stylesheet, copied from the page as WordPress printed it, with the
   owner's own changes in it.
3. **The theme's editor styles** (`add_editor_style`), written for content outside the page's structure; only those
   of the site's own address.
4. **What the browser makes of the place the frame is in:** the text, background, link, heading and button there are
   read and given as variables, `--oc-theme-*`, which dress plain `a`, `h1`–`h6` and `button`. So a theme without a
   `theme.json` is worn too, and a frame in a dark part of the page is dark. Each is set with `setProperty`, never
   as CSS text, and all are sent again when the page's colour scheme changes. When the shop redraws part of a page,
   each frame it removes stops watching both the device's colour scheme and the theme's marks on the page (PLAN 1574).
5. **The extension's own stylesheets**, which may change any of it.

**Fonts** go as their bytes, those the page has loaded for its text and headings, at most 8 files of 500 KB: a
browser loads no font of the site's for a frame without an origin. So the frame's policy names no font host. A font
whose stylesheet or file another host does not let the page read is left out, and the next in the theme's list shows.

`theme: false` beside `assets` leaves all of this out, for a frame with a look of its own. An admin screen's frame
wears WordPress's admin styles, as before.

## What goes

- Twig from the companion: `ExtensionTemplates`, the package template loader, the words and assets visitors, and
  the sandbox policy for extension templates.
- Template overrides.
- Extension scripts and stylesheets in the shop's page, and the `assets: scripts` permission.
- Admin frames running an extension's code directly in their window.

## Checks

- Nothing in the companion names Twig: a deptrac layer of the companion's Platform without Twig among its rights
  (the other layers had none already). A deptrac rule rather than a PHPStan one, as the PDF library is held.
- Tests over every place plain extension HTML reaches: no `<script>`, `<link>` or `<style>`, and style attributes
  only as the cleaning allows.
- The template interpreter tested against the same budget limits as scripts, with escaping checked in text and in
  attributes, and fuzzed.
- Browser tests in a frame, each trying a way out and expecting it refused:
  - the worker tries `fetch`, a refused element, a `javascript:` link, an `on…` attribute, a form with an action
    and a meta refresh;
  - the frame's location is unchanged, and no request leaves for another host.
- The mirrored DOM's allow-list has one owner, shared by the admin and the storefront.

## Migration

There are no production shops. Extensions written for Twig and direct frame scripts are rewritten, starting with
the examples, the guide and the book's script course.

## Decided while building (2026-12-22)

- **The worker's document is Shopify's stand-in DOM** (`@remote-dom/polyfill`, MIT), **the drawing side is our own**
  (PLAN 1286). worker-dom is below 1.0 and rarely released. Shopify's library is kept up, and it runs beside the
  extension's own code, where a mistake in it gives an extension nothing. What decides what is drawn is the shop's
  script and one allow-list (`extension-frame/draw.ts`, `allowed.ts`), written here: the library's own receiver for
  the page is deprecated by its makers and blocks a list of known dangers, where this shop allows a list of what is
  known. The library has no `style`, no live form values and only simple selectors: `dom.ts` and `selectors.ts` add
  them. Its licence's notice ships beside the scripts, as those
  of every library built into them do: the build gathers them (`THIRD-PARTY-NOTICES.txt`, PLAN 1288).
- **An extension's scripts reach the frame as text**, not as addresses: the shop's script makes the worker from it. So
  the page policy names the shop's two scripts and nothing of the extension's, and the browser itself refuses to run
  an extension's code in the window, whatever is drawn there. The cost is that a screen's scripts come with its page
  instead of from the browser's cache; on the shop's pages they no longer do (below).
- **A screen's HTML is not cleaned for a page.** It is never printed into one: the frame reads it as text, in a
  document that runs nothing, and draws of it what its list allows. So a screen may have forms, a canvas and names
  of its own, and there is one gate, not two.
- **A form's submit is told by the shop's script.** A frame that may not send forms fires no `submit` event: the
  script has the browser check the fields, then tells the worker. A link and a submit are always stopped in the
  window; the worker's side then opens the link through the bridge unless a listener stopped it.
- **Checked** in Chromium and Firefox with React and Preact (controlled fields, lists, SVG). The browser
  tests of frames run in Chromium and in WebKit, Safari's engine (PLAN 1292).
- **`template_data` goes.** It added the extension's values to the shop's own Twig templates; with templates that
  are the plugin's code and extensions that add only through slots and blocks, it had no place. The fields
  extensions keep on records stay readable to the shop's templates (`ext.<extension>.product…`).
- **The language's freeze starts again.** No shop runs an extension yet, so the language as it stands after this
  design is frozen anew as version 1 (`language-1.txt`), and the versions 1 to 5 before it are gone.
- **The storefront bridge** carries, besides the extension's own routes (with the shopper's nonce), adding to
  cart, opening a page of the site and fitting the frame's height:
  - opening the mini-cart (the theme's cart drawer, through the `orillacart:open-mini-cart` event);
  - showing a notice, as plain text, in the shop's notice area;
  - reading which product or category the page shows.
- **`assets` puts a slot, a page or a block in a frame**, as it does an admin screen; without it, the template is HTML
  of the page. There is no other switch. A block takes a `template` for this, whose data its `render` answers.
- **The frame's window says whether the shopper acted.** Adding to the cart, opening it and leaving the page need a
  click or a key in the frame within five seconds. The page's own measure (`navigator.userActivation`) counts a click
  anywhere on it, so the frame's window, which runs only the shop's script, keeps the time of the browser's own events.
  They are the ones a browser takes for an act: a finger that comes down to scroll the page is none, nor is Escape.
  Without one, `scrollIntoView()` turns only the boxes in the frame, `focus()` scrolls nothing and `reportValidity()`
  only checks: the page around the frame stays where the shopper reads.
- **What a frame sends is walked first** (`bounds.ts`), each part counted every time it is named, and refused past two
  million parts and characters. A list that names another twice is small on the way and without end as text, which the
  page would write on the thread the shopper's clicks wait for.
- **The storefront's bridge calls the extension's routes as whoever is looking**, staff included, as the admin's
  does: each route declares and checks who may call it. The answer to `cart.add` is how many items the cart holds, not
  what they are.
- **Where no frame shows** is decided twice: the check allows `assets` on a list of slots, and the server prints no
  frame on the account page, a receipt, or a page holding the account or withdrawal block, and on the checkout only one
  granted `checkout: show` (design 87). The storefront's script also starts no other beside a checkout or payment form.

## A frame's scripts fetched once (PLAN 1291)

On the shop's pages, the page around a frame names its scripts instead of holding their text, so a large bundle is
downloaded once and not with every page. No rule is weaker for it:

- **The page's script fetches them, not the frame.** The frame still connects nowhere, its policy still names only the
  shop's two scripts, and it still gets the extension's as text, which its window hands to the worker. The policy
  refuses them in the window as before.
- **Only from the site's own address, and only what the page named.** Each script stands on the page with its address
  (design 59: the uploads, a name with a hash of the content) and its SHA-256. The request is for the same origin,
  follows no redirect, and carries the hash as `integrity`, so the browser hands over nothing else. A hash the browser
  would not know how to check is refused, as it would be passed over.
- **The browser keeps the file and asks whether it is still there** (`no-cache`, a 304 without the file). The name would
  allow keeping it for good without asking, but a file the shop took down, its extension switched off, is not to be
  used from a cache (PLAN 980). That costs one small request per script and page, made as the shopper comes near.
- **A page kept by a cache** from before an extension changed names a file that is gone: the frame says that this part
  of the page could not be loaded, and starts nothing of the extension's.
- **Uploads on another host** (a CDN), or a file that could not be written: the scripts come inside the page as before.
  Fetching them from there would need that host's leave (CORS), which the shop cannot give.
- **Admin screens and block editors** keep their scripts in the page: one manager's screen, made anew each time.

## Other sites in a frame (PLAN 1289)

Decided 2026-12-22: the shop has no feature for maps or videos, and no list of providers. An extension's developer
builds them, in a frame, with the HTML they know:

- **`<iframe src="https://…">`** for another site's player, map, calendar or booking page;
- **`<img>`, `<video>` and `<audio>`** from another site, such as a map's tiles.

What makes them work is one thing, the same for all: **the extension names the sites in its `needs`**, by host, as it
names those its server code calls (`needs: { embed: ["www.youtube-nocookie.com", "tile.example.org"] }`), and the
manager grants them when enabling it. The frame's policy and the drawing's list allow those hosts, `https:` only,
and no other.

- **Why it must be granted:** an address carries what is written in it. A frame that could load from any site could
  send what it knows there (`https://elsewhere.example/?email=…`). A granted host may be sent such things too, which
  is what the manager agrees to.
- **An `<iframe>` is drawn by the shop's page**, over the place the extension's frame keeps for it. A frame inside a
  sandboxed one is held to the same sandbox, without an origin of its own. Tried on 2026-12-22 in Chromium: the maps
  of OpenStreetMap and Google show there, but YouTube's player stays black and Vimeo's does not start; placed by the
  page, YouTube's plays. The developer writes a plain `<iframe>` and does not see this.
- It never holds the shop's own site, not even where the other site sends its frame on to it: the shop's hosts are
  taken off those granted. One with `embed_forms` goes only to hosts that have it. It runs as its own site, and cannot move the shop's page.
- **It stays on the granted hosts** (2026-12-25). Each stands in a page of the shop's own with no script, whose
  `frame-src` names those hosts, so the browser refuses another site at a redirect or when the page moves itself, not only
  at the first address. It opens no window and sends no form without `embed_forms`, a permission of its own per host.
- The other site learns the visitor's address, as on any page that shows it; the manager is told so where the host is
  granted. The shop puts no button of its own before it: that would make maps and videos a feature of the shop's
  again. An extension that asks first adds its `<iframe>` after a click.
- **Each host is a permission of its own** (`embed:www.youtube-nocookie.com`), so the manager reads it by name, and one
  added later waits for the extension to be enabled again.
- None of it shows on the checkout, in a frame that may show there (design 87), nor on the account or a receipt.
- Leaflet runs in the worker, with tiles of a granted host. Google's script loads others as it runs, which a worker
  refuses: its map goes in as an `<iframe>`.

**The same list for an extension's HTML in the shop's pages and emails** (PLAN 1381, 2026-12-24): links, pictures and films
there are of the shop's site or of an `embed` host too, so one list says where an extension leads and loads from. It stops
what would leave by itself when a page opens, and shows the manager each site by name. It is no wall around what the
extension knows: one that reads customers can answer them from a route of its own or put them in a link to a site agreed
to. That is what granting `customers: read` means, and the dialog says so.

## Put off

- **File uploads from a frame** (PLAN 1290), as the owner decided 2026-12-22. A file from a stranger is the one thing
  here that stays on the server: it may be a script under a picture's name, a picture that breaks the library that
  reads it, a page that runs as the site when opened, malware the staff download, or enough of them to fill the disk.
  A worker does not help, since the danger begins when the server keeps the file. Before it is built it needs: a
  short list of types told by content and not by name, pictures written anew, a folder the web server does not serve
  and a download that always saves, limits per file, shopper and shop, and an end date after which files go.
  Until then, staff choose files with the admin's media picker, and a script may still read a chosen file in the
  browser. It can send what it read as text in a call to its own route, where it is a value like any other: the
  extension has no function that writes it to a file of the site.
