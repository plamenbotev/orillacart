# 29 · Reports

Status: built (2026-10-18), asked for as "reports and graphs in the admin so an admin can visualize the
performance and do some analysis … use the best approach".

## Approach

Reports never read the orders. Each order is projected into fact tables by a background job (`reports.order`,
lane `reports`) whenever it is placed, paid, edited, refunded or deleted; the job writes the order's rows again
from scratch. Placing orders never waits for reporting.

- `report_orders`: one row per order: its day on the shop's calendar (site time zone), status, whether it counts
  (processing, shipped, completed, refunded), customer key (account, or guest email), country, payment, shipping,
  items, gross, discount, shipping, tax and total, and whether it is its customer's first paid order (`first_paid`,
  kept by the store whenever it writes any order of the customer, PLAN 1034).
- `report_daily_sales` (PLAN 1182): paid orders grouped by currency, shop day, first or returning order, payment,
  country, shipping and source. The sales and customer charts and the four splits sum these rows. The overview
  counts distinct buyers across the whole period from the order index, since one person may buy on several days.
- `report_order_lines`: product, variation, quantity and net (line total less its discount).
- `report_order_coupons`: code (an automatic discount by its description) and amount.
- `report_refunds`: money given back, on the day it went back, not the order's day.

The migration fills the days from the existing paid orders. A batch collects the old amounts to subtract
and the new amounts to add, including orders outside the batch whose first-purchase mark changes. Once it
has locked and written the facts it applies both sets together in primary key order (currency, day, first
purchase, split key). This keeps two workers moving orders between days from taking the same locks in opposite
orders. The last delete visits only those keys, dropping groups left empty. All these writes share one
transaction. Refunds keep their own dates.

`wp orillacart reports rebuild` (or "Count every order again" on the screen) first replaces the daily totals
from the paid facts. Replaying changes alone would preserve any earlier discrepancy, for example after an
old worker wrote only the facts during an upgrade. Each job takes up to 31 occupied days of one currency
from the two tables together, so it recreates missing groups and removes obsolete ones. It locks the facts
before replacing the corresponding days. Once those totals agree, the rebuild queues every order a thousand
at a time as before, including after a change of time zone.

Changing the time zone in WordPress starts this rebuild automatically. With sales counted on payment,
EUR 30 paid at 22:30 UTC on 15 January 2026 moves to 16 January when the shop switches from UTC to
Europe/Sofia. A EUR 5 refund at noon UTC on 17 January stays on the 17th. The three days still show
one sale and EUR 25 after the refund, even after another rebuild (`ReportTimeZoneTest`, PLAN 1551).

## Figures

Net sales = gross − discounts − refunds. Total sales = what customers paid − refunds. Average order = what customers
paid ÷ orders. A new customer's order is their first paid one (by account, or by email for guests; the earliest
placed, the lower number first on the same second). The store marks it as it writes the orders' facts: with the
orders of the batch it reads every paid order of the customers they were and are of, locked, through the
`(customer_key, counted, placed_at)` index, so a cancelled, refunded, erased, deleted or test order moves the mark,
and two workers writing one customer's orders wait for each other. The reports only sum the mark. Figures are in the shop's currency; orders paid in others are left out and
named. In the
tax report, sales and tax are both after refunds, each refund on its own day, with what refunds took off beside them.
Categories are the products' current ones; a product in two categories counts in both.

## Screen (Shop → Reports)

Period presets and chosen days, compared with the days before or the same days a year before, grouped by day, week
or month (by default what suits the period's length). Tabs: Overview (figures with change, a chart of net sales,
orders or total sales against the compared period, and shares by payment method, country and shipping), Products
(by net sales or items sold), Categories, Coupons, Customers (new and returning over time, who spent the most). Every
report downloads as CSV (Sales as two files: the figures by day, and the splits by payment method, country,
shipping and where the orders came from), and the address keeps the report and period, so it can be bookmarked or sent on. Charts
use Recharts.
