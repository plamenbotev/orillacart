# 11. Reports

**This chapter:** what **Shop › Reports** shows, what each figure counts, and how to read it without fooling
yourself.

## Choosing what you look at

Three choices at the top apply to every report:

| Choice | Options |
| --- | --- |
| **Period** | Today, yesterday, last 7 or 30 days, this or last month, this quarter, this year, last 12 months, or **Chosen days** with **From** and **To** |
| **Compare with** | **The days before**, **The same days a year before**, or **Nothing** |
| **Show by** | Day, week, month, or **What suits the period** |

Below them the report says in words what it is showing: *Nov 18, 2026 to Dec 17, 2026, compared with
Oct 19, 2026 to Nov 17, 2026*. Every figure then carries an arrow and a percentage: how it changed against the
compared period. In days without a paid order the report says so instead.

Compare with **the same days a year before** for anything seasonal. December against November tells you it is
December.

**Download CSV**, beside the title, gives the figures you see as a file. The page address keeps the exact dates
for a bookmark. If you leave the report open overnight, those dates stay put. Choose **Today** or another
period to count from the current day in the shop's time zone.

## What counts

Four rules decide what is in every figure. Know them before quoting a number to anyone.

1. **Only paid orders count.** An order waiting for a bank transfer is not a sale yet.
2. **The day an order counts on is your choice**: **Settings › General › Reports count an order on**. *The day
   it was paid* suits periods you file with the tax office. *The day it was placed* shows when customers
   ordered. The report names the active rule beside the date range. For example, a bank transfer order
   placed on Monday and paid on Tuesday counts on Tuesday by payment date or Monday by order date.
3. **Refunds count on the day the money went back**, not on the day of the original order. A refund in March
   of a February order lowers March.
4. **Test orders are never counted.**

In a shop with several currencies the figures are in the shop's own, and the report says which orders it left
out because they were paid in another.

If you change the rule in point 2, or the figures ever look wrong after a migration, **Count every order
again** rebuilds them in the background. It first corrects the daily totals from the recorded sales, then
checks each order. Wait for the rebuild to finish before comparing figures.

## Overview

The four figures that say how the shop does stand large at the top: net sales, orders, the average order and items
sold. The others, which say how they came about, stand small under them.

| Figure | Is |
| --- | --- |
| **Gross sales** | The items' prices, before discounts and tax |
| **Discounts** | What coupons and automatic discounts took off |
| **Net sales** | Gross sales, less discounts, less the items' share of refunds. Before tax, without shipping. **This is what your goods earned.** |
| **Shipping** | What customers paid for shipping |
| **Taxes** | The tax collected |
| **Refunds** | Money given back, tax included |
| **Total sales** | What customers paid, less what was given back. Tax and shipping included. **This is what reached the bank.** |
| **Orders** | Paid orders |
| **Average order** | What customers paid, divided by the number of orders |
| **Items sold** | Pieces in those orders |

An order refunded in full nets to nothing however the refund was given, at once or in parts: the last part takes
back exactly what is left of its items.

*Net sales* and *Total sales* answer different questions. Judge products, categories and campaigns by net
sales. Reconcile with your bank by total sales.

The chart shows net sales, orders or total sales over the period, with the compared period behind it. Below
it are three splits: by **payment method**, by **country**, and by **shipping**. **Download the splits (CSV)**
gives those as a file.

## Products and Categories

The best 10, 25, 50 or 100, ranked by **Net sales** or by **Items sold**.

Rank by both before deciding anything. The product that sells the most pieces is often not the one that earns
the most.

In **Categories**, a product in two categories counts in both. The rows therefore add up to more than the
shop's sales; do not sum them.

## Coupons

Each coupon and each automatic discount, with how often it was used and what it took off. Read it next to the
orders it was used on: a discount is worth its cost when it brought orders you would not otherwise have had.

## Customers

| Figure | Is |
| --- | --- |
| **Customers** | Different customers who ordered in the period |
| **New customers** | Of them, those whose first paid order it was |
| **Returning customers** | The rest |
| **Spent per customer** | Sales divided by customers |

The chart splits orders into those of new and of returning customers, and **Who spent the most** lists the
best. That list names customers, so it shows only to staff who may also see the customers; others see the report
without it.

A shop that grows only in new customers is buying its sales. One that grows in returning customers is keeping
them.

## Carts

What happened to carts that reached checkout and did not become orders:

| Figure | Is |
| --- | --- |
| **Carts left at checkout** | Their number, and what they were **worth** |
| **Reminded** | How many were sent a reminder |
| **Ordered after all** | How many became an order in the end |
| **Recovered sales** | What those orders came to |
| **Recovery rate** | The share that ordered after all |

The line below says how many of the carts that ordered after all had been reminded first. That is the honest
measure of what the reminders do: some people come back by themselves.

The list of the latest carts shows each shopper's email address only to staff who may also look at customers.
Staff with the reports right alone see the same carts without the addresses.

The record of carts left at checkout is deleted after the days set in **Settings › General › Keep history
for (days)**.

## Taxes

**Tax by jurisdiction**: the tax collected, for each country, state or other authority, at each rate. This is
the report for your tax return. Set the period to the one you file, and make sure the shop counts orders on
the day they were paid (point 2 above) if that is what your tax office asks.

**Taxable sales**, **Exempt sales** and **Tax** are after refunds: these are the figures to file. **Refunded sales**
and **Refunded tax** say what refunds took off them; add them back for the figures before refunds. Two sales of
100.00 at 20 %, one of them refunded, read: taxable sales 100.00, tax 20.00, refunded sales 100.00, refunded tax
20.00. A refund counts on the day it was made, so a period with more refunds than sales can be below zero.

## Good practice

- **Decide which day an order counts on once**, with your accountant, and leave it.
- **Always say which figure you mean.** "Sales were 10 000" is three different numbers.
- **Compare like with like**: full weeks with full weeks, a month with the same month a year before.
- **Do not judge a day.** One large order moves a day; it does not move a month.
- **Download the tax report for every period you file, and keep the file.** Reports are rebuilt from orders;
  your filing should not depend on being able to rebuild it later.

Next: Chapter 12, *Payments*.
