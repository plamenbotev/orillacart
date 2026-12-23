# 88 · An admin that reads first

Status: in progress (2026-12-23). PLAN items 1350–1362. Builds on designs [52](52-a-polished-admin.md) and 53: their
parts stay, this design changes what the screens say first and where things are.

## What is wrong

Every Shop screen was looked at on the demo shop at 1440 px, and the main ones at 390 px, as an owner meets them.

1. **Screens open as forms, not answers.** An order shows twenty input boxes before one can read where it ships.
   An order on hold lists its items twice, once to read and once to change, then opens the forms of a charge and of
   a price change that most orders never need.
2. **Products are in two places.** "Products" is a menu of its own, and "Catalog" in the Shop menu holds their stock
   and prices but no products. Nobody can guess which one to open.
3. **Settings are twelve tabs in a row**, in no order one can see, on a page that is always called "Settings". On a
   phone they are four lines of tabs. Nothing finds a setting by its name.
4. **Everything has the same weight.** Labels in small capitals shout over what was typed; a check that is good is as
   loud as one that failed; ten figures in the reports are all the same size.
5. **The save bar is always there**, so it cannot say that something waits to be saved.
6. **Technical things stand first**: the ID as the first column of the stock, "Order" as a raw number for the order
   of the payment methods, a currency as three letters to type.
7. **Plain faults**: the customer's name and email run together in the orders list; the payment column is cut off; an
   order's amounts stand under their labels, indented, as the list had no style; the status screen links to itself.

## Principles

- **Read, then change.** A record opens as text. Each part has one "Edit" that opens its form, and a form that is
  open says how to leave it. Settings are forms by nature and stay open.
- **One place for a thing**, named as the owner names it. What is about products is under Products.
- **Loud only where someone has to act.** What is well is quiet: grey, last, or folded.
- **The page says where one is.** Its title is the screen's own name, not its group's.
- **WordPress's own parts** (design 52) and its colour scheme. The shop's character is in its order and its words, not
  in a skin: a plugin with a look of its own is one more thing to learn.

## The look

- **Colour.** Ground `#f0f0f1`, sheet `#ffffff`, ink `#1e1e1e`, quiet ink `#646970` (5.9:1 on the sheet; `#757575` was
  4.6:1 and fails on the ground), line `#e0e0e0`, and the user's own accent. Amber and red mean "someone has to act"
  and nothing else; green only confirms.
- **Type.** WordPress's own face. Three sizes: 23 px the page, 15 px a section, 13 px the rest. Labels are 13 px medium
  in sentence case, never capitals. Figures line up (tabular) and stand at the right.
- **Layout.** One left edge. A page's title, its text and its actions keep their places from screen to screen, so moving
  between tabs moves nothing. Settings have their list at the left and the form beside it.

```
Settings            Tax                                  An order
┌─────────────┬──────────────────────────┐   ┌──────────────────────┬────────────┐
│ Find…       │ Where tax is charged     │   │ Items      [Change]  │ Customer   │
│ Your shop   │ …                        │   │ Mug     2 × 9   18.00│ Ada L. Edit│
│  General    │                          │   │        Subtotal 18.00│ Billing    │
│  Storefront │                          │   │        Shipping  4.00│ Shipping   │
│ Selling     │                          │   │        Total    22.00│            │
│ ▸ Tax       │                          │   ├──────────────────────┼────────────┤
│  Shipping   ├──────────────────────────┤   │ Shipments            │ Emails     │
│  Payments   │ Unsaved changes   [Save] │   │ History              │            │
└─────────────┴──────────────────────────┘   └──────────────────────┴────────────┘
```

Looked at again and changed: a first plan had a coloured header band and cards with shadows. Both are what every
plugin does to look designed, and both take the eye from the figures. The boldness is spent on one thing, the page
that can be read at a glance.

## The steps

| PLAN | What | Why first or later |
|---|---|---|
| 1350 | The plain faults of 7 | Wrong today, small |
| 1351 | An order reads first: items once, amounts at the right, customer and addresses as text, each with Edit | The screen used most |
| 1352 | Products in one place: stock, prices, attributes, filters and import under Products; "Catalog" goes | Changes where things are, so before the manual's pictures |
| 1353 | Settings with a grouped list at the side and a search | The second most lost place |
| 1354 | Quieter forms: labels in sentence case, one header, a save bar that comes with a change | Every screen at once |
| 1355 | Home: what needs the owner, in their words, then the week | |
| 1356 | Lists: counts on the quick views, columns that fit, a phone's list as rows of facts, the stock sheet | |
| 1357 | The status screen: problems first, what is well folded | |
| 1358 | Payments, shipping and emails: on or off at a glance, sorted by moving, not by a typed number | |
| 1359 | Reports: three figures that matter large, the rest small; no red for a shop that has not sold yet | |
| 1360 | The product's list and its editor's data box | WordPress's own screens, so last |
| 1361 | The setup's steps show what is done, and a currency is picked by its name | |
| 1362 | A customer's page: their orders first, the forms on request | Found while doing 1351 |

## Decided

- The pages keep their addresses (`admin.php?page=orillacart-stock`): only the menu they show under changes. A link in
  an email or a bookmark works on.
- Products stay WordPress's own menu, not a line of the Shop menu: the block editor, categories and brands live there,
  and other plugins add to it.
