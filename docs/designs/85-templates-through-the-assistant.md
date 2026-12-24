# 85. The shop's page templates, through the assistant

Status: built 2026-12-22 (PLAN 1318, 1319).

The product list is a page, so the assistant could rearrange its blocks. A product's page is not: every product is
shown through one template, as every category, brand and tag is. These tools change those templates.

## What it reaches

- **Six templates, by names of the shop's**: `product`, `product_wide`, `product_text`, `category`, `brand`, `tag`
  (`ShopTemplates`). A tool takes one of these names, never a path or a WordPress id. The header, the footer and the
  theme's other templates are out of reach.
- **The database only.** A changed template is a `wp_template` post, as the site editor keeps it, and takes the place
  of the plugin's or the theme's file. No file is read by a name the assistant gives, and none is written.
- **It can always go back.** `reset_template` deletes that post, and the original shows again. The answer holds the
  blocks taken away, so they can be put back.
- A changed template belongs to the theme in use. Another theme starts with the originals.

No post type of our own: WordPress's templates already are posts that override the originals, and the site editor
edits the same ones.

## The tools

| Tool | Does | Asks |
| --- | --- | --- |
| `list_templates` | The templates, whether each was changed, the trials, the blocks allowed | no |
| `show_template` | One template's blocks, and `was`, the mark of what was read | no |
| `try_template` | A design on one draft product alone, with the address to look at it | no |
| `end_template_trial` | The product has the template it had before | as a change |
| `change_template` | The blocks given, or a trial's (`from_trial`), for every page of that kind | as what customers read |
| `reset_template` | The original blocks again | as what customers read |

A change or a reset names `was`: a template changed since it was read, perhaps in the site editor, is not
overwritten. The question to the owner names the template, says every page made from it changes, and lists every
block as it will be saved: its text, links, settings and the attributes of its HTML but its classes. A mark at the
end stands for the whole content, so a yes is for exactly that.

A trial is a template of its own (`orillacart-trial-<product>`) that the draft chooses. A published, private or
scheduled product is refused. The product's earlier choice is kept, and comes back when the trial ends.

## What the assistant may write

One owner, `WrittenBlocks`, for the templates, the shop's pages and the products' texts (PLAN 1319). It holds an allow-list: WordPress's layout, text and picture blocks and those of a product's or a
category's own page; the shop's blocks; and add-ons' (`orillacart-addon/…`), each only when the site has it
registered.

- Raw HTML, shortcodes, reusable blocks, text outside blocks and unknown blocks are refused.
- The cart, checkout, account and withdrawal blocks are not on the list: a page is kept private by the blocks in it,
  which its template's are not. What stands inside the first three has tools of its own
  ([design 92](92-the-assistant-arranges-the-cart-and-checkout.md)).
- A template part must be one the theme in use has.
- Allowed blocks are cleaned as a post is, settings included, and what is saved is the checked blocks written anew.
  Checking the result again must change nothing. Comments in a block's HTML are refused, and of data attributes only
  those WordPress's own blocks write are kept.
- A bracket in the text is written so that no shortcode runs from it; in a block's settings it is refused.
  So is a setting named as an address that holds anything but one of the web, of mail or of a telephone.
- Pictures, films, sounds and files come from the shop's own site, wherever a block names them: its HTML, its
  settings, a style (`FetchedAddresses`). A link may lead anywhere. An address standing alone in the text stays an
  address: WordPress does not fetch it to show what is there. A block has no CSS of its own.
- What was there before may stay exactly as it is, such as a block outside the list that the owner put there.
- A page and a product's text may also hold text outside blocks. A page about to go live is told to the owner whole,
  also when its text was changed earlier, as a draft.

## Who may

The key needs the Shop manager's right, as for the shop's pages. WordPress also asks `edit_theme_options` of whoever
changes a template. A key never holds that (design 78), so `ShopTemplates` asks whether **the person the key acts
for** holds it, and only for these tools: a key an administrator made may change these six templates; one a shop
manager made may not. The key gets no right of WordPress's by it.

## Not built

A template chosen for all the products of a category. The cart, checkout and account pages came later (design 92).
