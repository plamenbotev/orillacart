# 90. Emails made of blocks

Status: built 2026-12-24. PLAN 1370–1376.

The owner asked for a simple page builder for the emails, made with the block editor, so that nobody edits a real
template. Design 31 gave the shop each email's Twig in a text box; that box goes.

## What an email is

**A subject and a list of pieces.** The pieces are the shop's own vocabulary, not the editor's markup:

| Piece | Holds |
| --- | --- |
| `heading` | Text, one of two sizes, where it stands |
| `text` | Text, its size and colours, where it stands |
| `list` | Items, numbered or not |
| `picture` | A picture of the media library, its width, its words for those who do not see it, a link |
| `button` | Words, where it goes, as a button or as a link |
| `columns` | Two or three columns of the other pieces |
| `line`, `space` | |
| `part` | Something the shop draws: the items, the addresses, the tracking, a gift card's code |

The editor's blocks are turned into pieces in the browser, and pieces into blocks. So the server reads a short list of
known things with known fields, refuses the rest, and never reads the editor's HTML, which changes with WordPress's
versions. The assistant writes the same pieces.

**Text** keeps bold, italic, underlined, struck out, line breaks and links to the web, mail and telephones. Anything
else is taken out, and what is kept is written anew.

**Values** stand in the text as `{order_number}`, picked from a menu. Each email offers those it has. A text, a list's
item or a button whose values are all empty is left out, so "Your courier's note: {…}" is not sent without a note. An
email that names a value it does not have is not saved.

**Extensions' fields are values too**: `{order.courier.note}` is the field `note` the extension `courier` declares on
orders, listed under its own label and shown as its kind is (a day as the shop writes days, an amount as money). A field
an extension keeps from templates is not offered. When the extension is switched off its value is empty, and a saved
email that names it still goes out, and can still be saved.

**Buttons go to places**, such as the order's page or the page to pay on, chosen from a list, or to an address.

## What the shop starts with

`EmailMessages` holds every email: its subject and pieces, the values, places and parts it offers, and the pieces it
cannot be without. An email nobody changed is made from there each time, so it follows later versions and speaks the
reader's language. Resetting an email goes back to it.

**What cannot be left out** is put back at the end where it is missing: the terms in an order's confirmation, the code
in a gift card, the link in an email whose purpose is its link. The editor flags omissions in the layout before saving.
The preview and the email itself count links once the pieces are drawn. A missing picture or a button with no words
for this reader cannot stand in for a required link. The link out of the newsletter is in the frame, which no email changes.

## Other languages

An email has one layout; its languages differ in words only, as the shop's products do (design 51). The words are in the
translations table, each kept by the text it translates, so WPML's translators get one string per text.

A text nobody changed keeps the plugin's own translation, also in an email that was changed: who only adds a logo to
the shipping email does not send English to a German reader.

A language's words may hold no more than the site's own: the words of an email and of the foot in another language are
cleaned as the main language's are (`EmailLayout::wordsFor()`, `EmailLookService`), when they are saved and again when
they are read, whoever wrote them, a translation plugin too. Words the email cannot keep are refused at a save and left
out at a read.

## How it is sent

`EmailHtml` turns the pieces into what mail programs show: tables, styles in the elements, and Outlook's own tables
around columns and buttons. Twig draws a single part each (`emails/parts/…`), the values (`emails/values.html.twig`) and
the frame (`emails/layout.html.twig`), which a theme may replace, as it may replace a part of a page.

**The frame's look is a setting**: logo, colours, font, corners and the words at the foot, for every email at once, those
of extensions too.

## Not chosen

- **WooCommerce's email editor package**: still changing, brings its own editor, settings and post type, and would send
  what its version of the blocks prints.
- **Emails as posts** in WordPress's own editor: posts bring revisions and statuses the emails do not need, and one more
  place that decides who may change what a customer is sent.
- **Twig beside the blocks**: two ways to write each email to keep right.
- **A layout for each language**: a change to one would have to be made in all.

## Built in this order

1. **The look** (1371): settings for the frame, used by every email.
2. **The pieces** (1372): the emails, their values, places and parts, the converter, and the parts' templates.
3. **The editor** (1373), in place of the Twig box, with previews and tests as before.
4. **Languages** (1374): the words of an email in the site's other languages, and for WPML's translators.
5. **Extensions' fields** (1375) as values.
6. **Products' fields under the items** (1376): an order's items show the extensions' product fields the shop picks. The
   choice is an email setting, for every email that lists an order's items, and not one of the part in each email: what
   customers should know of a product does not change from one email to the next.
