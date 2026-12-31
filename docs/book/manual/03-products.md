# 3. Products

**This chapter:** everything a product can be and have: a price and a sale, choices for the customer,
variations, pictures, files to download, bundles, and the shelves you sort products onto.

## Where products are

**Products › All products** lists the catalogue; **Add new product** makes one. A product is edited in the
WordPress editor you know from pages: name and description at the top, pictures, categories and tags in the
sidebar. What makes it a product is the **Product data** box below the editor. It has seven tabs:

| Tab | Holds |
| --- | --- |
| **Price and tax** | Type, price, sale, SKU, tax, whether it can be bought |
| **Weight and size** | Shipping class, weight and dimensions |
| **Stock** | How it is stocked (Chapter 4) |
| **Attributes** | The choices and properties it has |
| **Downloads** | Files the buyer receives |
| **Bundle** | Other products it is made of |
| **Variations** | Its versions, each with a price and stock of its own |

The box saves by itself with **Save product details**. The editor's own **Save** or **Publish** saves the
name, the description and the sidebar, and the details you changed in the box first: when the shop refuses
them (a SKU another product has), the post is not saved either, and the editor says why at the top.

If someone else saved the product while you were editing it, the shop does not overwrite their work. It tells
you, and offers **Load it as it is now** or **Save mine over it**.

## Price and tax

| Field | Says |
| --- | --- |
| **Product type** | **Shipped** or **Not shipped**. A product that is not shipped asks for no delivery address and no shipping method. |
| **Price** | The ordinary price. Whether it includes tax is a shop setting (Chapter 14). |
| **Sale price**, **Sale starts**, **Sale ends** | A lower price, and optionally when it begins and ends by itself |
| **SKU** | Your own code for the item. Give every product one: files, the stock sheet and the search all use it. |
| **Taxable**, **Tax group** | Whether tax is charged, and at which group's rate (Chapter 14) |
| **Can be bought** | Off: the product is shown and cannot be ordered |
| **Featured** | Marks it for blocks and lists that show featured products |
| **Show the price** | **As the shop's setting says**, **Always show it**, or **Hide it**. A product with a hidden price is not sold online; shoppers ask for it. |

A sale needs only the sale price. With dates, it starts and ends without you. If the shop shows *the lowest
price of the last 30 days* next to sale prices (**Settings › General › Selling**, as EU law asks), it keeps
each product's past prices to know it.

## Weight and size

**Weight**, **Length**, **Width** and **Height** are in the shop's units (**Settings › General › Currency and
units**). Fill in the weight of everything you ship: rates by weight and couriers' prices depend on it, and
the products list can filter what is *Missing a weight*.

A **Shipping class** groups products that ship alike, such as bulky furniture. A shipping rate can be limited
to classes (Chapter 13).

## Attributes: properties and choices

An attribute is something a product *has*, with a list of options: a colour, a size, a material.

Each attribute can be:

- **Shown in the product's specifications**: a table of facts on the product page.
- **A choice for the customer**: tick **Customers must choose one**. Each option may carry a **Price change**,
  as an **Amount** or as **% of the price**: *engraving, +5.00*; *large, +10%*. **Hide the option prices**
  keeps those amounts out of the list of options.

### Attribute sets

When many products share attributes, do not type them again on each. **Products › Attributes and filters › Attribute sets** holds
them once: a set named *Clothing* with the attribute *Size* and its options. On a product's **Attributes** tab
you tick the sets it uses. Change the set, and every product using it follows.

A set has an **Active** switch. Products offer the attributes of active sets only, so you can prepare a set
before using it, or retire one without touching the products.

## Variations

Use variations when the versions of a product differ in more than the price: each has its **own SKU, its own
stock, its own picture**. A T-shirt in three sizes and two colours, each counted separately, is a product with
variations.

On the **Variations** tab, **New variation** asks for one option of each attribute (or **— Any —**) and then
for what this version has of its own:

| Field | Empty means |
| --- | --- |
| **Price**, **Sale price** | (give every variation its price) |
| **SKU** | none |
| **Stock**, **When out of stock**, **Owe at most**, **Low stock at** | as the product |
| **Weight**, **Length**, **Width**, **Height** | the product's |
| **Name** | the product's name with the options |
| **Description** | nothing more. It is shown on the product page when this variation is chosen. |
| **Image**, **Gallery** | the product's pictures |

Each saved variation shows its stockrooms with the pieces available, and **Save stock**.

A product with variations shows its price as *From …*, and its own **Price** field says *Variations have their
own prices*.

### Options or variations?

| You need | Use |
| --- | --- |
| A choice that only changes the price (gift wrap, engraving) | An attribute the customer chooses, with a price change |
| Versions you count and reorder separately | Variations |
| Versions with their own pictures or SKUs | Variations |
| Many independent choices (size × colour × fabric × fit) | Attributes. As variations they would be hundreds of rows. |

Start with attributes. Move to variations when you find yourself needing a stock count per version.

## Pictures

The **Featured image** in the sidebar is the product's main picture. The **Gallery** panel holds the *images
besides the featured one*. A variation can have its own image and gallery, shown when it is chosen.

## Downloads

On the **Downloads** tab, **Add a file** attaches a file the buyer receives once the order is paid. Two limits
are yours to set:

- **Downloads per file**: how often each file may be fetched. Empty for no limit.
- **Downloads work for (days)**: counted from payment. Empty for always.

A product that is only a download should have the type **Not shipped** and the stock choice **Always
available**.

The files are kept privately. A buyer's link is checked each time, and **Shop › System** tells you if the web
server would hand the files to anyone who guessed their address.

## Bundles

Tick **This product is a bundle of others** on the **Bundle** tab, and add the products it is made of. For
each item you say how many, and whether it is **Optional**.

The bundle's price is one of:

| Choice | The bundle costs |
| --- | --- |
| **Its own price, set above** | what you typed in **Price** |
| **Its items' prices added up** | the sum, following every later price change |
| **Percentage off the sum** | the sum less a percentage |

A bundle has no stock of its own. It sells while every one of its items does, and each sale takes the items'
stock. A product with variations cannot be a bundle; make a separate product for the bundle and put one of the
variations in it.

## Linked products

The **Linked products** panel in the sidebar has two lists:

- **Upsells**: better or bigger products that the product's page offers instead.
- **Cross-sells**: products the cart offers with this one.

Related products, by category and tag, show by themselves; you list nothing for those.

## Barcode and part number

The **Barcode and part number** panel takes a **Barcode (GTIN, EAN, UPC, ISBN)** of 8, 12, 13 or 14 digits and
a **Manufacturer part number (MPN)**. Search engines and marketplaces use them to recognise the product, and customs
asks for them (below). The barcode's last digit is worked out from the others, so one mistyped is refused.

A variation has its own: every size and colour has another barcode. Its part number is the product's until you give it
one; its barcode never is.

## Safety: who made it, and its warnings

Every offer to consumers in the EU and Northern Ireland must show who made the product, with a postal address and an
email or web page. If the maker is outside the EU, it must show the same of a **responsible person** in the EU. It
must show the product's warnings too, in the buyer's language. The rules (GPSR) cover new and used goods.

**Products › Makers** keeps each company once. **We make it: fill in our own details** copies your own from the invoice
settings. Everyone who opens a product page sees the address. For a maker outside the EU, first add the importer, or
whoever the maker appointed, as a maker of their own, then choose them as **Responsible person in the EU**.

A maker says what it makes: **everything of these brands**, **everything in these categories**, or **every product no
other maker is named for**. The nearest answer counts: the product's own, its brand's, its category's, the shop's. Two
brands of one product with different makers leave it with none, and the shop asks you to choose on the product.

On the product:

- **Product data › Safety** shows which maker it has and what is missing, and lets you choose another. It also takes
  the reason why the rules do not cover it, such as food or medicine, which have rules of their own.
- The **Warnings and instructions** panel takes the warnings as text, and instructions as PDF files. In a shop with
  several languages, write the warnings on each translation; until then its page shows the original's.

The product page shows all of it in the block **Product safety** (Chapter 15). To find what is missing, filter the
products list by **Missing safety details**; to put many right at once, use **Bulk edit** or the products file. The
**Status** screen counts them. **Settings › General › Publish a product only once its maker is named** refuses to
publish one without, or one whose maker needs a responsible person and has none; products already published stay.

## Customs: parcels to other countries

A parcel that crosses a customs border, such as from Serbia to Germany or from Bulgaria to Switzerland, is declared by
the courier from what your shop tells it. **Product data › Customs** takes what it asks, for the product and all its
variations:

- **Customs code (HS)**: 6 to 10 digits that say what kind of goods it is. Countries share the first six. Your supplier
  usually knows it.
- **Made in**: where it was made, not where you send it from.
- **Description for customs**: what it is, in English. "USB-C wall charger, 65 W" passes; "gift" or "accessories" is
  held.
- **No barcode exists for it**: tick it for what has none, such as something you make yourself. An empty barcode alone
  does not say so.

Its weight, barcode and part number go along. The SKU is your own number for it. A bundle is declared as the products
in it, so fill in theirs.

Nothing stops you selling a product that lacks some of this. Filter the products list by **Missing customs details
(ships)** to find them; **Bulk edit** sets the code and the country for many, and the products file has every field. The
**Status** screen counts them once you sell to a country across a customs border, and an order's **Shipments** say what
its parcel lacks before you send it (Chapter 13).

## Brands, categories and tags

Three ways to sort products, all in the sidebar and under the **Products** menu:

- **Categories** are the shelves of the shop, and can be nested: *Clothing › T-shirts*.
- **Brands** say who made it.
- **Tags** are loose labels for anything else.

Shoppers browse by category and brand and can filter by them (Chapter 15).

## Finding products

The products list shows each product's price and what is left of it: how many, **Partly out of stock** when
some of its variations are gone, or **Out of stock**. Its order in the shop, its tags and its comments are columns
too, left out until you tick them under **Screen Options** at the top of the page.

It filters by category and by stock. **More filters** holds the rest: brand and tag, the price, the shipping class,
the attribute set, and what matters when you tidy a catalogue:

| Filter | Finds |
| --- | --- |
| **Kind** | Ships, does not ship, with variations, bundle, with download files |
| **Stock** | In stock, low, partly or wholly out, sold below zero, always available, not for sale |
| **What is shown** | On sale now, featured, price hidden, not purchasable |
| **What is missing** | A SKU, a picture, a category, a price, a weight, safety details, customs details |

**Duplicate**, under a
product's name, makes a copy to start a similar product from. **Bulk edit** changes many at once.

## Good practice

- **Run "What is missing" before opening**, and now and then afterwards. A product without a picture or a
  weight costs sales or money quietly.
- **A SKU for everything that can be ordered**, including each variation.
- **Put shared attributes in a set** the first time you type one twice.
- **End sales with a date**, not from memory.
- **Use "Can be bought" off, not the trash,** for a product that is gone for now. Its page, its links and its
  history stay.

Next: Chapter 4, *Stock*.
