# 92. The assistant arranges the cart, the checkout and the account

Status: built 2026-12-24 (PLAN 1387, 1391, 1392).

An owner moves the parts of these pages in the editor ([design 86](86-storefront-laid-out-in-blocks.md)). The
assistant may now do the same, through the same blocks. Designs 85 and 86 had kept it out: these pages take the money
and show one person's things, and a page is private because of the block it holds.

## What it is given

**What stands inside the page's block, never the block itself** (`ArrangedPages`). The tools take a page by name
(`cart`, `checkout`, `account`) and give and take the blocks inside `orillacart/cart` and its like. So no call can
remove that block, move it, or put it on another page, and what is around it stays as it is. The page keeps its
protections whatever the assistant writes: it is private, not cached, and priced by the server.

A page nobody arranged holds an empty block. The assistant is shown what customers see then: the default layout, each
part that holds others opened (`DefaultLayouts`, the one the editor starts from).

## The tools

| Tool | Does | Asks |
| --- | --- | --- |
| `show_page_layout` | The parts in order, which are needed, which only this page has, the trial, and `was` | no |
| `show_blocks` | What a block is made of: its settings, where it stands, its HTML, its original parts | no |
| `try_page_layout` | An arrangement on a copy of the page | no |
| `end_page_layout_trial` | Deletes the copy | as deleting |
| `change_page_layout` | The blocks given, or the copy's, for customers at once | as what customers read |
| `reset_page_layout` | What stood there before its last change here, or the original parts | as what customers read |

A page of a site in several languages is one page a language; `language` names the version.

## The copy to look at

A draft page only who may edit it can open (`PageTrial`), one for each page. It shows the owner's own cart and
account. Its order button is off and says so, also when the script draws it anew, so nobody orders from it by
accident. The editor opens it too, and shows the states a browser would not (an empty cart, the order placed). What the
owner changes there goes to the page with `from_trial`.

Published by hand, it is a page like any other: it takes orders, and the tools no longer change it unasked.

## What is refused

`WrittenBlocks` holds an arrangement to what it holds everything the assistant writes: no raw HTML, scripts or
shortcodes, pictures only from the shop's site. Beside that:

- **The parts of a page stand in that page alone.** They are the blocks that say so themselves (`parent`, `ancestor`
  in `block.json`), counted from the page's block down. A part stands there once.
- **A checkout without a part an order needs** is refused, also when the part is only hidden. Those are the parts the
  default layout locks. They are saved locked, so the editor keeps them too. The server still puts back one that is lost another
  way.
- **What the editor could not open** (`BlockShape`, for pages, templates and product texts too): a setting the block
  has not or a value of another kind, a block outside the one it belongs in, HTML that is not the element the block is
  saved as, or is not closed. The refusal says what the block has. The full test is the editor's own script, which PHP
  cannot run; a browser test opens a trial in the editor and finds no broken block.
- **A page changed since it was read** (`SavedPage`). Every page tool that writes a title or a text names `was`.
- **A change that would cost the owner something else on the page.** WordPress takes from the whole text what the one
  who saves may not write, such as a map in raw HTML. The change is refused, and the owner makes it in the editor.

## Going back

The page keeps what stood in its block before the last change here. Going back is a change too, so it can be undone.
WordPress's own revisions stay as they are; a site may have switched them off, so these tools do not count on them.

## Not built

The header, the footer, menus and the theme's other templates, which are the site's.
