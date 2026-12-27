# Solution 4. Selling downloads

**The need:** to sell files (an e-book, a pattern, software, music) that the buyer receives once they have
paid, without the files being passed around for free.

## The ways

| Way | What it gives | When |
| --- | --- | --- |
| **A product with download files** | The buyer gets links on their order page and in their emails. The shop checks each link, counts downloads, and can limit both number and time. | Almost always |
| A link to a file kept elsewhere, put in the order email | No limits, no check. The link is the product. | Never for something you charge for |
| **A product with files, and an extension that issues a licence key** | As the first, plus a key per order that your software can check | Software that must be activated |

**We recommend a product with download files.** The shop is built for it, and nothing else is needed for
books, patterns, music and the like.

## Steps

1. **Products › Add new product.** Name, description, picture, as for any product.
2. **Product data › Price and tax › Product type: Not shipped.** Checkout then asks for no delivery address
   and no shipping method.
3. **Stock: Always available.** A file does not run out.
4. **Downloads › Add a file**, for each file.
5. Decide the two limits:

| Limit | Says | A sensible start |
| --- | --- | --- |
| **Downloads per file** | How often each file may be fetched | 5. Enough for a phone, a laptop and a mistake. |
| **Downloads work for (days)** | Counted from payment | 30, or empty for something the buyer should always be able to fetch again |

6. Check the **Tax group**. Digital goods are often taxed where the *buyer* is. In **Settings › Tax**, *Tax is
   based on* should suit that for your shop (Manual, Chapter 14).

A product can be both: a printed book that also comes with a file. Leave the type as **Shipped** and add the
file.

For several editions (PDF, EPUB, both), use variations, or separate products where the files differ.

## How the buyer gets the files

Once the order is **paid**, not before:

- on the order's page, which the order's emails link to, with what is left of each file's downloads.

A buyer who paid by bank transfer gets the files when you press **Mark as paid**.

On the order's screen you see each file with how often it was downloaded.

## Keeping the files yours

- The files are kept privately. A link is checked each time it is used: the order, that it is paid, the
  number of downloads and the days. A link passed to a friend counts against the buyer's own downloads.
- **Shop › System › Status** has a check, *The shop's download files are private*. If it is not good, the web
  server would hand the files to anyone who guessed their address. Fix that before selling.
- For large files, **Settings › Advanced › Sending downloads** lets the web server send the file once the
  shop has checked the link, which keeps the site quick while someone downloads a gigabyte.

No shop can stop a buyer from copying a file they have legitimately downloaded. The limits make sharing a
*link* pointless. That is the part a shop can control.

## A refund

Refund the order as usual (Chapter 6). The law on withdrawing from digital purchases is particular: in the EU
a consumer loses the right of withdrawal once the download has begun only *if* they agreed to that before
buying. Turn on **Settings › Pages and legal › At checkout › Buyers of downloads agree to lose the right to withdraw
once they start one**: checkout then asks for it, and the shop keeps the answer and confirms it by email (Manual,
Chapter 17).

## Licence keys

The shop sends files. It does not issue licence keys by itself. Where software must be activated, an
extension does it in three small parts (Part III):

1. a record kind, *licence*, with the key, the order and the product (Lesson 11);
2. `on order_paid`, make one for each licensed item, once per order (Lesson 12);
3. show the key on the receipt and in the email through a slot (Lesson 10), and offer a route that your
   software calls to check a key (Lesson 9).

## Check it works

- A test order: the links appear only after it is marked paid.
- Download a file more often than the limit allows: the shop refuses, with a clear message.
- Open a link in a browser where you are not logged in, with a wrong order: refused.
