# The OrillaCart Book

A manual for the whole shop, a collection of worked solutions, and a course in the shop's script language. It is
written for someone who has never seen OrillaCart: every chapter starts from what you want to do, says where to
click or what to write, and says what the shop does in return.

The book has three parts. Read the one you need; none assumes the others.

| Part | For | It answers |
| --- | --- | --- |
| I. Running your shop | The owner and the staff | "What is this screen, and how do I do my work with it?" |
| II. Solutions | The owner, and whoever sets the shop up | "How do shops usually solve this, and which way is best?" |
| III. Learning OrillaScript | Whoever extends the shop, with no programming asked for | "How do I make the shop do something it does not do yet?" |

## How the book is kept true

- **Screens are named as the admin names them**, in bold, with their place in the menu: **Settings › Extensions**.
- **Every script in the book compiles.** `tests/Unit/Platform/ScriptGuideTest.php` reads each chapter, takes out
  the examples and checks them against the shop, as it does for the reference guide. A lesson that no longer
  matches the language fails the build.
- **The book teaches; the references list.** For the one-line catalogue of everything a script can call, see
  [extension-scripts.md](../extension-scripts.md); for every rule of the language,
  [extension-scripts-guide.md](../../companions/orillacart-extensions/docs/extension-scripts-guide.md); for the REST API, [rest-api.md](../rest-api.md).
  The book links to them instead of repeating them.

## Contents

Every chapter is written.

### Part I. Running your shop

| | Chapter | What it covers |
| --- | --- | --- |
| ✅ | [1. A shop in an afternoon](manual/01-a-shop-in-an-afternoon.md) | Installing, the setup steps, test mode, the first product and the first test order |
| ✅ | [2. Home](manual/02-home.md) | What the first screen tells you each morning, and what it asks you to do |
| ✅ | [3. Products](manual/03-products.md) | Simple products and products with variations, prices, pictures, downloads, attribute sets |
| ✅ | [4. Stock](manual/04-stock.md) | Stock levels, stockrooms, the stock sheet, what "in stock" means to a shopper |
| ✅ | [5. Import and export](manual/05-import-and-export.md) | Changing many products with a file, taking orders out, moving the settings to another site |
| ✅ | [6. Orders](manual/06-orders.md) | The life of an order: placed, paid, shipped, completed; notes, refunds, returns |
| ✅ | [7. Invoices](manual/07-invoices.md) | Numbering, the PDF, credit notes, e-invoices |
| ✅ | [8. Customers](manual/08-customers.md) | Customers, accounts and groups, balances, a person's data and their right to erase it |
| ✅ | [9. Coupons, discounts and price rules](manual/09-coupons-discounts-and-price-rules.md) | Codes shoppers type, discounts that apply by themselves, prices by group or quantity |
| ✅ | [10. Gift cards](manual/10-gift-cards.md) | Selling them, paying with them, what is still owed on one |
| ✅ | [11. Reports](manual/11-reports.md) | Sales, products, categories, customers, taxes, coupons: what each figure counts |
| ✅ | [12. Payments](manual/12-payments.md) | Stripe, PayPal, offline ways of paying; what happens when a payment is late or disputed |
| ✅ | [13. Shipping](manual/13-shipping.md) | Zones, methods, rates by weight or total, free shipping, delivery estimates |
| ✅ | [14. Tax](manual/14-tax.md) | Rates, groups, prices with or without tax, selling across borders |
| ✅ | [15. The storefront](manual/15-the-storefront.md) | The shop's pages, its blocks, filters and search, sorting, the theme |
| ✅ | [16. Emails and forms](manual/16-emails-and-forms.md) | What the shop sends and when; forms and what shoppers may upload |
| ✅ | [17. Pages and legal](manual/17-pages-and-legal.md) | Terms, withdrawal, the notices the law asks for |
| ✅ | [18. Several currencies and languages](manual/18-several-currencies-and-languages.md) | Currencies and their rates; Polylang and WPML |
| ✅ | [19. The AI assistant](manual/19-the-ai-assistant.md) | Connecting an assistant to the shop and deciding what it may do |
| ✅ | [20. Shoppers' AI agents](manual/20-shoppers-ai-agents.md) | Letting a shopper's agent browse and prepare an order |
| ✅ | [21. Extensions and integrations](manual/21-extensions-and-integrations.md) | Installing, enabling, granting permissions, webhooks and keys |
| ✅ | [22. Keeping the shop healthy](manual/22-keeping-the-shop-healthy.md) | Background jobs, Status, workers, a large catalogue, a network of sites |

### Part II. Solutions

Each solution states the need, the ways to meet it, the one we recommend and why, and the steps.

| | Solution | The need |
| --- | --- | --- |
| ✅ | [1. Before you open](solutions/01-before-you-open.md) | A checklist: payments tried, taxes right, emails read, legal pages in place |
| ✅ | [2. Trying things without consequences](solutions/02-trying-things-without-consequences.md) | Test customers and test orders that never mail, invoice or count |
| ✅ | [3. Free shipping from an amount](solutions/03-free-shipping-from-an-amount.md) | And telling the shopper how far they are from it |
| ✅ | [4. Selling downloads](solutions/04-selling-downloads.md) | Files, how long a link lasts, and what a licence key takes |
| ✅ | [5. Trade customers](solutions/05-trade-customers.md) | A group with its own prices, tax treatment and ways of paying |
| ✅ | [6. A sale](solutions/06-a-sale.md) | Sale prices, a discount for a week, showing the earlier price as the law asks |
| ✅ | [7. Selling in the EU](solutions/07-selling-in-the-eu.md) | VAT by country, VAT numbers, the withdrawal right, e-invoices |
| ✅ | [8. A courier the shop does not know](solutions/08-a-courier-the-shop-does-not-know.md) | Rates and labels through an extension |
| ✅ | [9. A loyalty programme](solutions/09-a-loyalty-programme.md) | Points for orders, spent at checkout, as an extension |
| ✅ | [10. A catalogue of tens of thousands](solutions/10-a-catalogue-of-tens-of-thousands.md) | What to switch on, and what it costs |
| ✅ | [11. Staff with limited rights](solutions/11-staff-with-limited-rights.md) | What the shop manager role is, and what to do where it does not divide |
| ✅ | [12. Letting an assistant do the routine](solutions/12-letting-an-assistant-do-the-routine.md) | What to allow unasked, what to keep for yourself |

### Part III. Learning OrillaScript

A course of short lessons. Each builds something that works, ends with exercises, and takes about half an hour.

| | Lesson | You will be able to |
| --- | --- | --- |
| ✅ | [1. Your first extension](learn/01-your-first-extension.md) | Create an extension, write a function, run it, test it |
| ✅ | [2. Values: numbers, text and money](learn/02-values.md) | Work with prices without rounding surprises |
| ✅ | [3. Deciding and repeating](learn/03-deciding-and-repeating.md) | Use `if`, `for` and `while` |
| ✅ | [4. Lists, maps and filters](learn/04-lists-maps-and-filters.md) | Hold many things and reshape them |
| ✅ | [5. Settings and secrets](learn/05-settings-and-secrets.md) | Let the owner choose, and keep keys safe |
| ✅ | [6. When things go wrong](learn/06-when-things-go-wrong.md) | Fail on purpose, catch a failure, tell the shopper something useful |
| ✅ | [7. A shipping method](learn/07-a-shipping-method.md) | Offer a rate at checkout |
| ✅ | [8. Prices and the cart](learn/08-prices-and-the-cart.md) | Change a price, add a fee, refuse a cart |
| ✅ | [9. Routes and pages](learn/09-routes-and-pages.md) | Answer a web request and show a page |
| ✅ | [10. Templates and slots](learn/10-templates-and-slots.md) | Put your own HTML into the shop's pages, safely |
| ✅ | [11. Records and fields](learn/11-records-and-fields.md) | Keep data of your own, and add fields to products, orders and customers |
| ✅ | [12. Events and background work](learn/12-events-and-background-work.md) | React when an order is paid; do slow work later |
| ✅ | [13. Calling other services](learn/13-calling-other-services.md) | HTTP, credentials, what to do when the other side is down |
| ✅ | [14. Reading the shop](learn/14-reading-the-shop.md) | Orders, products and customers from a script |
| ✅ | [15. Other languages](learn/15-other-languages.md) | Words an extension shows, translated |
| ✅ | [16. Testing and debugging](learn/16-testing-and-debugging.md) | Tests with pretend services, recordings, stepping through a run |
| ✅ | [17. Releasing](learn/17-releasing.md) | Permissions, versions, export, installing on another shop |
| ✅ | [18. A whole project](learn/18-a-whole-project.md) | A courier integration from nothing to enabled |
| ✅ | [19. A frame of its own](learn/19-a-frame-of-its-own.md) | Run code of yours in the shopper's browser, in a frame that keeps it apart from the shop's page |
