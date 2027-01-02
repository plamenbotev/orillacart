# 5. Import and export

**This chapter:** changing many products at once with a file, taking orders out for the accountant, and moving
the shop's settings to another site.

## The products file

**Products › Import and export** has two halves.

**Export products** downloads a CSV file with a row for each product and a row for each of its variations. Its
first row names the columns.

**Import products** reads such a file back. The rules are few, and worth knowing by heart:

- **A row finds its product** by `variation_id`, by `id`, or by SKU, in that order.
- **Makers are named, never made.** The columns **Maker** and **Responsible person in the EU** take a name from
  **Products › Makers** (Chapter 3); a name that is not there refuses the row. **Safety warnings** is plain text, and
  **Safety files** takes addresses of PDF files in the media library.
- **Customs code**, **Made in** (a country's two letters), **Customs description** and **Has no barcode** are the
  product's (Chapter 3). **Barcode** and **Part number** on a variation's row are the variation's. A spreadsheet may drop
  the zero a code starts with: format that column as text.
- **A row changes only the columns the file has.** A file with `sku` and `price` changes prices and nothing
  else. This is what makes a file safe: leave out what you do not mean to touch.
- **An empty cell clears the value**, where the value may be empty. An empty `sale_price` ends the sale.
- **A row that finds nothing adds a product.**
- **Descriptions are cleaned** of scripts and of HTML that is not safe, as a shop manager's own writing is. They are
  kept as written only when whoever uploads the file may write raw HTML on the site, which is an administrator
  logged in, and still may when the rows are written. A file sent with an API key is always cleaned.
- Variations are *made* on the product's screen; the file *changes* them.
- **Amounts** are written as `1299`, `1299.50` or `1299,50`. A comma before exactly three digits (`1,299`)
  could be a thousands separator or a decimal comma, so such a row is refused rather than guessed: write
  `1299` or `1.299`. Thousands separators (`1.299,00`, `1 299`) are refused too.
- **Categories, brands and tags** are listed with ` | ` between them, and a category with its parents as
  `Lighting > Desk lamps`. A name that holds one of these characters is written with a backslash before it:
  the tag *A | B* is `A \| B`, and a backslash itself is `\\`. The export writes them so, and an exported file
  imported again keeps every name as it was.

### An import, step by step

1. Press **Choose a products file** and pick the file.
2. The shop reads it and tells you what it would do, before doing anything:
   *import.csv has 2 rows. It changes: SKU, Name, Price, Status.* Read that list. If it names a column you did
   not mean to change, press **Choose another file**.
3. Press **Start the import**. The rows are worked through in the background (*Importing: 0 of 2 rows*); you
   may leave the screen.
4. The result shows how many rows were added, updated and refused. It lists the line number and reason for
   each of the first 200 refused rows.

   > import.csv is imported: 1 added, 0 updated, 1 refused.
   > Row 3: price: "abc" is not an amount such as 19.90.

If more than 200 rows were refused, the result tells you how many reasons you can see out of the total.
If the import stopped early, the reason it stopped appears separately above the list.

When the result includes a message, choose **Download error summary** to save `product-import-errors.txt`.
This UTF-8 text file contains the totals, any reason the import stopped and the same row numbers and reasons
you see on screen. If the list is incomplete, the file says how many reasons are shown out of the total.
Your browser saves the summary without running the import again or downloading the original CSV.

A refused row changes nothing, and the other rows are not held up by it. Correct the row in the file and
import the file again: rows already done find their products and are simply updated.

### Recipes

**Change many prices.** Export, keep the columns `sku` and `price`, change the prices in a spreadsheet, import.

**Start a sale and end it.** A file with `sku`, `sale_price`, `sale_from` and `sale_until` sets a sale that
begins and ends by itself.

**Add a supplier's catalogue.** Give every row a SKU that is not in the shop yet. Import with `status` set to
`draft`, look at a few of the new products, then publish them.

**Set stock after a count.** The stock sheet (Chapter 4) is usually quicker. For a count taken in a
spreadsheet, export, fill in the stock columns (there is one for each stockroom), and import.

**Move products to another shop.** Tax groups and shipping classes are written by name: make those with the same names in
the other shop first. A name it does not have is refused, and the row changes nothing.

### Good practice

- **Give every product and variation a SKU** before you rely on files. A row without one can only be found by
  its id, and ids differ from site to site.
- **Export first, and keep that file.** It is your way back.
- **Import the fewest columns that do the job.**
- **Write amounts with a point and no currency sign:** `19.90`.
- **Try a new kind of file on three rows first.**

## Orders

**Shop › Orders** has **Export** at the top. It opens **Export the orders listed**: the file holds the orders
the list shows, so filter the list first: a month for the accountant, one status, one customer (Chapter 6).
Test orders are left out.

In the same dialog you choose which columns the file holds and in which order. Besides the usual ones (number,
status, dates, customer, addresses, items, the amounts, payment, shipping method) there are columns that are
off until you ask for them, such as the answers customers gave at checkout, and columns that extensions add.

## The settings file

At the bottom of **Settings › General**, **Settings file** downloads what the settings screens save, and
imports such a file. Use it to keep a copy before a large change, or to give a second site the same setup.

It carries settings only. As the screen says: the shop's pages, its folders and its secrets, such as
passwords and payment keys, stay with each site, and payment methods, carriers and tax rates are made on
their own screens.

The whole file is checked before any of it is kept. A part the shop cannot use is listed as refused and the
rest is imported; if the import fails on the way, nothing of it is kept. A download method in the file is
tested with your web server first, as the Downloads screen does, and kept only if it works.

Next: Chapter 6, *Orders*.
