# 73 · Extensions' code in the browser, and richer blocks

Status: built (2026-11-13). Extension API 28. PLAN items 641–651.

An extension's server-side script runs in the sandbox, held to the permissions the manager granted. What it sends
to the browser was not. A template could hold `<script>` and `onclick=` and print the REST nonce (`api_nonce()`),
with no permission at all; with `assets: serve`, its files ran in wp-admin as the manager, able to call any of
WordPress's endpoints and read any screen. So the permissions held the script, not the extension. And a complex
admin screen or block needs real JavaScript: forbidding it is no answer either.

## Decisions

**What an extension's template prints is cleaned, as it prints it.** Escaping is not enough: `href="{{ url }}"`
escapes a `javascript:` URL into a working one, and `<scr{{ "ipt" }}>` is a tag only once printed. So the body,
every block and every macro of a template from an extension's package (its own, `x/<extension>/…`, and its
overrides of the shop's) is captured and cleaned before it is printed (`ScriptFreeOutputVisitor`,
`ScriptFreeHtml`). The cleaning is an allow-list (`PlainHtml`, PLAN 959–963): WordPress's HTML processor reads the
piece as a browser builds it, and the piece is written anew from what was read, keeping only the elements,
attributes and addresses known to show something, every value escaped again. A first version took out a list of
the dangerous (`on…`, `javascript:`, `srcdoc`, `<base>`…) and passed the rest; a review found what the list
missed: WordPress's own Interactivity directives (`data-wp-bind--srcdoc`), an address `esc_url` would not write
again keeping its `>` for `wptexturize`, a slot's `</form>` ending the checkout's form. Data attributes are the
extension's own (`data-x-<id>…`): which names other scripts read cannot be listed. A piece is balanced: it closes
what it opens and nothing it did not open. A piece the processor cannot follow, or one ending inside a tag or a
comment, is escaped, so it cannot run into what the shop prints after it. CSS is not free either (PLAN 964): no
`<style>` element (a stylesheet is a file, behind `assets: serve`), and a `style` attribute keeps only declarations
of how its own element looks, from a list, with no url(), positioning, `z-index`, `transform` or negative margin.
Unchecked, a selector on a field's value with a url() read the checkout's email a letter at a time, and a fixed
box covered the checkout with a fake form. A list of properties is not enough on its own: a review placed a fake form over the
checkout's fields with allowed ones only (a parent of no height, an inline element's padding, a box wider than
its column, lifted by opacity). So the shop prints each slot, page and block of an extension inside its own box
with `contain: paint` and `isolation: isolate`: whatever the extension draws stays inside the space it was given. A template the shop includes from one of
the extension's is cleaned with it: the shop's own templates hold no script but data. The theme's templates and
the untrusted folders' (design 65) are not touched: an add-on that offers those decides who writes them.

**And the check says so first.** The static check reads each template's text and refuses an inline `<script>`
(not data) and an `on…` attribute, saying to move the code to a file under `assets/`, and names each element and
attribute the cleaning would take out. Data a script needs goes in
with `json_data(value)`, a `<script type="application/json">` the browser never runs, its text safe inside the
tag. `api_nonce()` is gone: a script calls the extension's routes through `window.orillacart.api()`.

**Scripts are a permission of their own.** `assets: serve` serves stylesheets and SVG; `assets: scripts` serves
the package's `.js` too, and the manager reads, granting it, what it means: code that runs in the browser of
whoever opens a page it is on, the manager included. In the storefront's own page nothing stronger is possible: a
script there is on the site's origin, with whatever the page holds. That is why it is asked for by name. A
script `asset()` printed for the extension is the one kind the cleaning lets run: its address, served this request
for the same extension, and `defer`. An SVG served without `assets: scripts` is the picture as the check read it,
written anew in UTF-8 (PLAN 961): bytes read one way by the check and another by a browser (UTF-7) hid a script.

**An extension's admin screen runs in a frame of its own.** The screen is a sandboxed iframe
(`sandbox="allow-scripts"`, no `allow-same-origin`): an origin of its own, so no cookies, no nonce, nothing of
the admin's page within reach; its Content-Security-Policy runs only the shop's bridge and the extension's own
files, and connects nowhere (`connect-src 'none'`). Inside, any JavaScript the package ships: a framework, a
bundle, a library. The bridge (`window.orillacart`, the shop's file) is the screen's way out, by `postMessage`
to the admin, which checks every message: `api(method, path, body)` calls the extension's own routes only (the
nonce added outside the frame, the route's permission checked as ever), `notice(text, tone)` after
"Extension", the extension's name and its id, in the shop's words, so it does not read as the shop's own whatever
the extension calls itself (PLAN 969, 975), `navigate(url)` to a
screen of the Shop menu or to the shop's products in the admin, by an allow-list (`adminUrl()` in `extension-frame/host.ts`:
no other address of the admin, so none that does something when opened and no page that asks for a yes), `media({ type, multiple })` the media library's picker. Links in the frame open in the
admin when they point into it, and nowhere otherwise. The frame takes WordPress's admin styles and grows to its
content. A form cannot be sent from the frame (no `allow-forms`): a screen that changes things does so through
its routes, as before. What the frame cannot be kept from is leaving with what it holds by moving itself to
another address: it holds only what the extension's handler and routes gave it. What it leaves behind is the
bridge (PLAN 968): the frame is printed empty, its page beside it, and the admin gives it the page with a key of
128 random bits first in its head: after the doctype, the `<html>` and the `<head>` it opens with, each when
written, so a page with no head keeps its standards mode and a page's own head keeps its attributes (PLAN 976), so the screen's
code runs once, never before the admin listens (PLAN 972). The bridge takes the key out before the extension's
code runs and says hello with it and a channel of its page's own (a `MessageChannel`); the admin takes the
channel only with the key, and calls come and answers go only through it (PLAN 974). A page the frame moves to,
code from outside the package in the same window with no policy of the screen's, has no key, and the channel
closed with the page that opened it, answers still on their way included: posted to the frame's window, an
answer would reach whichever page holds it by then. Counting the frame's loads would not do: a page that moves on
before it has loaded gives one load, the other page's.

**Blocks get the rest.** A `product_block` or `site_block` may name `assets` (a block's own scripts and
stylesheets, loaded on the pages it is placed on), and a `site_block` `inner: true` (blocks placed inside it,
their HTML given to `render` as `content`). Settings gain `image` (the media library's), `link`, `color`,
`product`, `category`, `rich_text` (cleaned as a post) and `list` (items, each of settings of its own: slides,
cards, tabs). A block's settings may be edited by the extension's own screen (`editor: "file.js"`): the same
frame and bridge in the block's sidebar, with `block.get()` and `block.set(settings)`; the canvas still shows
the block as the server renders it. `render` learns where it is (`context: { post_id, preview, content }`). A
`pattern` declaration names a package's `patterns/*.html`: a layout of blocks the editor offers, cleaned as a
template prints, refused when its blocks' attributes hold HTML (a block may print one as it is). PHP add-ons have
the same (API 28): `PlacedSiteBlock`, `BlockPlace`, `BlockEditor`, the block kinds of `Setting`, `BlockPattern`.

## Not done

Editor code on the canvas itself: a block's preview is the server's, as WordPress's own dynamic blocks are. A
Content-Security-Policy for the whole storefront: themes and plugins print inline scripts, so none would hold.
