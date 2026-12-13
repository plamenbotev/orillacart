# 22 · Coupon codes

Status: built (2026-10-18). Changes from the draft below:

- Targets are JSON lists on the coupon (products, categories, brands, excluded products and categories) rather
  than a `coupon_targets` table; a product covers its variations, and a category its subcategories.
- Each coupon takes off what the ones before it left, so an item never goes below nothing. Codes combine only
  when every one of them is marked "combines with others". Items a coupon made free (a free gift, buy-get at no
  price) are its own: the coupons after it neither count them, take money off them nor give them again, as with
  a line a coupon gave (PLAN 948).
- The order writes the shopper's own items a coupon made free as given by it, a line split by coupon where only
  some is free; they still count towards the order's size and prices by quantity, and the buy-get and gift
  coupons before it see them as bought. Items a buy-get took part of the price off first were paid in part and
  stay as added; a share off before (10 %) comes to the same either way. An order that would cost otherwise
  written so keeps the lines as added, logged (PLAN 949).
- The order's subtotal stays the items before the discount; `discount_total` is taken off before tax, and each
  line keeps its own `discount`, so refunds suggest what the customer paid.
- Rules about the address or the customer (countries, first order, uses per customer) wait for checkout; the
  cart checks the rest when a code is entered.
- Orders the shop creates by hand take no codes yet.

## What the shop sets up

A **Coupons** screen (Shop → Coupons, DataViews list) where each coupon has:

- **Code** (unique, not case-sensitive) and an optional description for the shop.
- **Discount**: a percentage, a fixed amount off the order, a fixed amount off each matching item, or free
  shipping. A percentage may have a cap ("15 %, at most 20 €").
- **What it applies to**: the whole order, or only some products, variations, categories or brands; with
  exclusions (not on sale items, not these products or categories).
- **Rules**: starts / ends (date and time), minimum and maximum order subtotal, minimum quantity of matching
  items, the countries it is valid for, whether it combines with other coupons.
- **Limits**: total uses, uses per customer (by account, or by email for guests), first order only.

## How it works at checkout

- The cart and checkout get a "Coupon code" field. Applying a code checks it and explains a refusal plainly
  ("This code needs an order of at least 50 €.").
- `Coupons` (new area) owns the coupons and their rules. Checkout asks it, through its application service, for
  the discounts that apply to the priced lines; the discount is then a line in the `Bill`:
  - an order discount is spread over the lines in proportion to their totals, so each line's **tax is computed
    on the discounted amount** (which is what tax law expects in the EU and most US states);
  - free shipping sets the chosen rate to zero.
- Placing the order **records the redemption** in the same transaction as the order, under a row lock on the
  coupon, so usage limits hold under concurrent checkouts. Cancelling or failing the order frees the use.
- Orders keep the code, the description and the amount of each discount, so later changes to the coupon never
  change a placed order. The admin order screen, the receipt and the emails show them.
- Editing an on-hold order keeps its coupons and prices them again.

## Data

`coupons` (code, kind, amount, cap, rules as columns, active), `coupon_targets` (coupon, kind: product /
variation / category / brand, id, excluded), `coupon_redemptions` (coupon, order, customer or email, amount,
at). Order lines gain `discount`; orders gain `discounts` (JSON: code, description, amount).

## Answers (2026-10-18)

1. Several coupons per order, when each is marked "combines with others"; a coupon without the mark is used alone.
2. Coupons stay code-only; automatic discounts belong to item 23's dynamic prices.

## Questions for you

1. Should several coupons be allowed on one order (each marked "combines with others"), or one per order?
2. Do you want automatic discounts without a code (the same rules, applied when they match), or are those part
   of item 23's dynamic prices?
