# 18. Several currencies and languages

**This chapter:** letting shoppers see prices and pay in their own currency, and running the shop in more than
one language.

## Currencies

### The shop's own currency

**Settings › General › Currency and units** sets what the shop prices in:

| Field | Says |
| --- | --- |
| **Currency** | The three-letter code, such as EUR or USD; the currency's name shows under it |
| **Currency sign** | Such as $ or лв. Empty: the code is shown. |
| **Where the sign goes** | Before or after the amount, with or without a space |
| **Price decimals** | The currency's own, or fewer, for shops that price in whole amounts |

Every price you enter, every report and every invoice of the shop's own is in this currency.

### Offering other currencies

Under **Other currencies**, **Add a currency**:

| Field | Says |
| --- | --- |
| **Offered currency** | The currency shoppers may choose |
| **1** *(your currency)* **is …** | Your rate |
| **Round prices** | **To the cent**, **Up to whole units** (37), or **Just under the next unit** (36.99) |

Then put the **Currency switcher** block where shoppers will find it, usually in the header. It shows nothing
while the shop offers only its own currency.

What happens then, as the screen says:

- **Your prices stay in your currency.** You enter and manage one set of prices.
- A shopper who chooses another currency **sees prices converted at your rate, and orders and pays in it**.
- **Orders keep the prices they were placed at.** A later change of the rate changes nothing that was sold.

### Things to know

- **The rate is yours.** The shop does not fetch rates. Set a rate that covers your payment provider's
  conversion cost, and review it on a schedule: weekly is typical.
- **Rounding is presentation.** *36.99* reads better than *36.71*; the difference is yours to keep or lose.
- **Reports are in the shop's own currency**, and say which orders they left out because they were paid in
  another (Chapter 11). The orders list can be filtered by currency.
- **Check that each way of paying takes each currency.** Stripe and PayPal do not support every currency for
  every account.
- **Gift cards and store credit** are worth an amount in the shop's own currency.

## Languages

There are two ways to run a shop in several languages. Both work, and they suit different businesses.

### One site in several languages

Use **Polylang** or **WPML**, the plugins WordPress sites use for this. The shop works with either and brings
no language system of its own.

The rule that explains everything else: **a product is one product. Its translations are text.**

| Belongs to the product, once | Translated |
| --- | --- |
| Price, sale, SKU | Name |
| Stock, stockrooms | Description and short description |
| Variations | The address of its page |
| Orders, reports, coupons | |

So stock never splits between languages, a sale applies everywhere at once, and the reports count one
product. When you open a translation in the editor, the shop's **Product data** box edits the original's
price, stock and variations, and says so.

What lives in the shop's own screens is translated on those screens, in a field per language beside the
original:

- attribute names and their options, and attribute sets;
- the names of carriers, rates and payment methods;
- form questions and their choices;
- the names of shop filters;
- email templates, which can have a template for a single language (Chapter 16).

Categories, brands and tags are translated by Polylang or WPML, as for any WordPress site.

**What the shopper gets:** pages, search, filters and checkout in their language, and **emails, the invoice
and the receipt in the language they ordered in**, whenever they are sent.

**What you get:** the admin in your own language, whatever the customer's. An order keeps both sets of words:
the customer's, as it was placed, and the shop's own beside them. The order's screen says which language it
was placed in.

**A product not yet translated** into the language shown is still listed, in its own words. If you would
rather hide such products until they are translated, switch off *List products not translated into the
language shown* under **Settings › Storefront**; the setting appears on a site in several languages.

**With WPML's translation services,** the shop's own words (carriers, payment methods, forms, filters,
attributes, email templates) are offered to WPML's translators, and what they finish comes back by itself.
With Polylang, you type the translations on the shop's screens.

**Words of other plugins**, such as the services of a bookings plugin, are under **Settings › Advanced › Words of
plugins** when a plugin has any: choose one, type its translations and save. WPML's translators get them too.

Extensions' words are translated in each extension's **Translations** section (Part III, Lesson 15).

### A site for each language

On a WordPress network, each site can be a shop of its own, in its own language, with its own catalogue,
stock, prices and settings. That suits a business that sells different things, at different prices, from
different warehouses in each country.

It is more work: every product exists once per site. Choose it when the countries are truly separate
businesses, not only to translate.

### Which one?

| Your situation | Choose |
| --- | --- |
| The same goods, the same stock, several languages | One site, with Polylang or WPML |
| Different goods or prices or warehouses per country | A site for each |
| Not sure | One site. You can split later; merging is harder. |

## Good practice

- **Translate the whole path before announcing a language**: product, cart, checkout, the emails, the legal
  pages. A shop that turns English at the checkout loses the order there.
- **Legal pages need a translator who knows the law**, not only the language.
- **Do not offer a currency you cannot be paid in.**
- **Put the currency switcher and the language switcher side by side**, and do not tie one to the other. A
  German speaker in Switzerland wants German and francs.

Next: Chapter 19, *The AI assistant*.
