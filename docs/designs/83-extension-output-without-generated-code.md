# 83. What extensions show: no generated code, and none of their code in the shop's pages

Status: decided 2026-12-22. The server's side is built (PLAN 1275–1279): extensions' templates, no Twig in the
companion, no extension code in the shop's pages. The frames (PLAN 1280–1286) are next. The owner's rule for every choice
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
- The frame's window holds only the shop's script. Nothing an extension writes can call `location`, click a link
  by script or add a meta refresh, so the frame cannot be navigated. This is closed, not merely detected.

**Mirrored DOM**
- The worker gets a stand-in DOM. Each change becomes a message, and the shop's script makes the same change in
  the real document. Events go back to the worker as messages.
- The shop's script builds only what an allow-list of elements and attributes names. The list leaves out:
  - `<script>`, `<meta>`, `<base>`, `<iframe>`, `<object>` and `<embed>`;
  - `on…` attributes, `javascript:` addresses, and SVG's `<set>` and `<animate>` on addresses;
  - `action` and `formaction`.
- **CSS is free** inside the frame: `<style>` elements, package stylesheets, animations and package fonts. The frame
  contains it, and the page policy stops it loading anything from elsewhere.
- **Images, video and audio** may come from the package, the media library, product images, `data:` and `blob:`.
- **Canvas:** the worker gets an `OffscreenCanvas`, so chart and drawing libraries render in the worker.
- **Reading layout** (sizes, scroll position) answers asynchronously. Libraries that measure while drawing need
  an async version.
- Preact, React and Vue's runtime render through this DOM. Libraries that need the real DOM synchronously do not.

**Links and forms**
- A link is drawn as usual, but the browser never follows it on its own. The shop's script catches the click, and
  the bridge opens a page of the shop in the shop's own window; it refuses any other address.
- A form is drawn without an address. On submit, the shop's script passes its fields to the worker. The worker's
  handler sends them through `orillacart.api()`, which reaches only the extension's own routes. Those routes check
  rights, validate and are rate-limited as usual.
- File uploads come later: the worker uploads the chosen file through the bridge, with size and type limits.

**The bridge**
- In the admin, as design 73 has it: the extension's own routes with the manager's nonce, notices, navigating
  within the admin, and the media picker.
- On the storefront:
  - the extension's own public routes, with the shopper's nonce added by the parent;
  - add to cart, through the shop's cart and its checks;
  - navigate to a page of the site;
  - grow or shrink the frame to fit its content.
- Each message is checked by the shop's script in the parent page.

**On the storefront**
- Frames load lazily and carry a title for screen readers.
- They are never placed on the checkout, payment or account-security pages.
- Their document comes from a cacheable address of the shop, with the package's files cached for long.

## The theme inside frames

WordPress loads the theme into its own iframed editor, and frames take the same, in layers:

1. **The theme's design values:** the global stylesheet from `theme.json` (`wp_get_global_stylesheet()`), with
   its CSS variables (`--wp--preset--*`) and its element styles for body, headings, links, buttons and fields.
2. **The theme's editor styles** (`add_editor_style`), written for content shown outside the page's structure.
3. **WordPress's block classes on the frame's body**, such as `wp-site-blocks`, `is-layout-constrained` and
   `wp-element-button`, so the theme's real buttons, colours and widths apply.
4. **Classic themes without `theme.json`:** the parent reads the computed styles of body, links, headings and
   buttons and passes them in as variables (`--oc-theme-*`). It sets each one with `setProperty`, never by writing
   CSS text, and sends them again when the theme's colour scheme changes.

The extension's CSS goes on top and can override anything. An extension can switch inheritance off in its
declaration. If the theme loads fonts from another host, the frame's policy allows only those exact font files,
never the host. Styles that depend on where an element sits in the page do not carry over. The frame is sized to
its slot, so container queries inside it see the real space.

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

- **The mirrored DOM is our own**, not worker-dom: worker-dom is below 1.0 and has had one release since 2023.
  Ours is a small stand-in document in the worker and an applier in the shop's script, with the allow-list as
  its only gate (PLAN 1286).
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

## Open points

- Embeds such as video players and maps: later, from a short list of providers, each in a frame of its own.
