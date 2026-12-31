# 96 · Product safety: who made it, who answers for it, what to watch for

Status: built (2026-12-31). PLAN item 1531; recalls are PLAN item 1536.

The EU's General Product Safety Regulation ([(EU) 2023/988](https://eur-lex.europa.eu/eli/reg/2023/988/oj/eng), GPSR)
says in article 19 what an online offer to consumers in the EU must show "clearly and visibly":

| The offer must show | The shop today |
| --- | --- |
| (a) the maker's name or trade mark, postal address and electronic address | nothing |
| (b) if the maker is not in the EU, the same of the responsible person in the EU | nothing |
| (c) what identifies the product: a picture, its type, any other identifier | picture, name, SKU; barcode and part number are kept and not shown |
| (d) warnings and safety information, in a language the buyer's country accepts | only what the owner writes into the description |

It covers new and used goods. It does not cover medicines, food, feed, living plants and animals, animal by-products,
plant protection products and antiques, among others (article 2). A shop outside the EU that sells to it is covered too
(article 4). It also applies in Northern Ireland.

## Decision

**1. A maker is a record, kept once.** Name, postal address, country, and an email or web address. A product points at
it, so a changed address is changed in one place. The same kind of record serves for the responsible person: a company
is what it is, and what it does for a product follows from where it is named. There is no "role" to fill in.

**2. The responsible person belongs to the maker.** The record of a maker outside the EU names its responsible person in
the EU; saved without one, it is shown as lacking it. A product may name another, for goods of one maker brought in by
two importers.

This is why: were the two inherited apart, a product that changes its maker would keep the responsible person of the
maker before, and the page would name a company that has nothing to do with it.

**3. Only the maker is inherited.** A maker's record says which brands and categories it makes, and whether it makes the
rest; no two makers can name the same one. The first that answers wins: the product, its brand, its category (the nearest one
above it that answers), the shop. The shop's answer is for one that makes everything it sells; it is empty until the
owner fills it. Where two brands or two categories of one product name different makers, the shop does not guess: the
product counts as having none, and the check says why. The product's screen says where its maker comes from.

**4. Warnings are text, in each language.** They are written on the product, and on its translation where the site has
several languages, beside the title and description. A missing translation shows the original's words, since a warning in
the wrong language is better than none, and the check lists it. Instructions and safety sheets are PDF files from the
media library, and add to the text, never replace it. A product with no warnings is not a fault: the shop cannot know
whether one is needed.

**5. A new block, "Product safety".** `orillacart/product-safety` is in the product page's layout from the start: the
maker, the responsible person where there is one, the part number and barcode, the warnings, the files. Nothing of it is
folded away. It shows what is known for every shop and every visitor, and nothing at all for a product with none of it.
A bundle with no maker of its own shows those of its parts.

**6. What is missing is found, and the owner says what then happens.** A physical product lacks something when it has no
maker, a maker outside the EU without a responsible person, no picture, or a warning not translated. It shows:

- in the readiness check, with the number of products, once the shop sells to the EU or Northern Ireland; so does a product
  page whose layout lost the block;
- in the products list, as the filter "Missing safety details";
- on the product's own screen.

A setting says whether a product without its maker, or without the responsible person that maker needs, may be
published: **warn only** (the default), or **refuse**. A missing picture or translation is only listed, since both often
come after the first save. Refusing holds for the editor, the import, REST, add-ons and the assistant alike. Products already published stay.

**7. "Not covered" is said with a reason**, from the regulation's own list, on the product. It only quiets the check:
what is filled in still shows. A category is marked by filtering the list by it and using the bulk edit, so each
product shows its own answer.

## Where it is kept and reached

- `product_makers`: a table of the Catalog module, with the brands and categories each makes, as price rules keep
  theirs. A maker in use cannot be deleted. The product keeps its own maker, the other responsible person and the
  reason it is not covered.
- One owner answers for a product: `ProductSafety::of()`. The block, the check, the list, the import and the APIs all ask
  it. What is missing is worked out when asked and never stored, so it cannot be out of date.
- The admin: a Makers screen in Products, with a button that fills in the shop's own details from its invoices; a Safety panel in the
  product editor; the maker in the bulk edit. All of it under the catalog right.
- The products file: columns for maker, responsible person, warnings, files and the reason not covered. A maker is
  named; a name the shop does not know refuses the row rather than making a maker without an address.
- Add-ons, scripts and the assistant read all of this and set it on products they may already write. Making or changing
  a maker is for add-ons and the assistant, which asks first; scripts only choose among those there are.
- A maker may be one person at home. The address is published on purpose and is no customer's, so it is outside a
  customer's export and erasure; the owner removes it by hand, and the screen says that it is public.

## How it is built

1. Makers, the product's fields, inheritance and `ProductSafety`, with the admin screens.
2. The block, warnings in each language, the files.
3. The readiness check, the filter, the setting, the bulk edit, the products file.
4. The extension API, scripts and the assistant; the manual's chapters.

Done when a product with a maker in China and no responsible person is in the readiness check, and once that is filled
in, the block shows on the product's page in every language of the site.

## Considered and left

- **Recalls** (articles 35 and 36): the shop must write to every buyer it can identify, with a notice of set content.
  That is a tool of its own, with a mail to many people in it: PLAN 1536.
- **Details of each variation.** One product has one maker. Two makers are two products.
- **Warnings of a category.** They would be added to the product's own, and an owner could not see on the product
  why a warning is there. The bulk edit and the import do the same work in the open.
- **Keeping the details on each order.** The regulation is about the offer, and a recall goes by the product.
- **Using the brand as the maker.** A brand is a name shoppers filter by; its owner is often another company, and one
  company owns many brands.

## Not settled

- Whether a product card with a buy button is an offer that must show all this itself. The design takes the product's
  page, one click away, as the offer. A lawyer should confirm it for shops that sell from lists.
- Which language a country accepts is each country's to say. The shop lists missing translations of its own languages; it
  does not know that a country it sells to needs one the site does not have.
- The text read is the one published in 2023. Its one listed amendment, Regulation (EU) 2024/2748, is about
  emergency procedures, so article 19 most likely did not change. The consolidated text of 29 May 2026 was not read.
- For Northern Ireland the responsible person may be established there too. The shop takes only one in the EU, which is
  right for both.
