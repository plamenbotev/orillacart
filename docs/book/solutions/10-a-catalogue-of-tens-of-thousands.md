# Solution 10. A catalogue of tens of thousands

**The need:** the shop holds tens of thousands of products, or takes many orders an hour, and must stay
quick for shoppers and manageable for staff.

## What changes with size

A small shop does everything at the moment it is asked. A large one cannot: indexing 40 000 products,
sending 500 emails or importing a supplier's file would each make someone wait. So the shop does slow work in
the background, and at size the question becomes **who does the background work, and how fast**.

| Symptom | Cause | Step |
| --- | --- | --- |
| Emails arrive late; **longest wait** grows | Background work is done only when visitors come | 1. Workers |
| Category pages are slow under traffic | Every visitor's page counts the same things again | 2. An object cache |
| Search is slow, or shoppers' typos find nothing | The database is searching words | 3. OpenSearch |
| An import takes hours | It shares the queue with everything else | 1, and a lane of its own |
| The database grows without end | History is kept for ever | 5. History |

## The steps, in the order they pay off

Take them one at a time and measure between them. Most shops need the first two and nothing more.

### 1. Run workers

Out of the box WordPress runs the shop's background jobs when someone visits. Replace that with workers:
processes that take jobs the moment they are due.

```text
wp orillacart jobs work --loop
```

- Run several; each takes different jobs.
- Give slow work its own: `--queue=search` while the catalogue is being indexed, `--queue=mail` so that
  emails never wait behind an import.
- Keep them alive with Supervisor or systemd, and restart them hourly and after each deploy
  (`wp orillacart jobs restart`).

**System › Background jobs** shows each lane, its wait, and which workers serve it. While workers serve a
lane, visitors' requests leave it alone, so the storefront gets faster too.

### 2. Add a persistent object cache

Redis or Memcached behind WordPress. The storefront's listings then share their totals and filter counts
between visitors, and are refreshed when the catalogue changes. Of all the steps this helps shoppers most.

### 3. Search with OpenSearch

**Products › Attributes and filters › Filters and search › Search with: OpenSearch.** It needs a search server of your own. In return:
typos are forgiven, words are matched as their language forms them (*lamps* finds *lamp*), and search stays
quick at any size.

A search server on the web server's own network is saved by whoever runs the server; on a network of sites that
is the network's administrator, and a site's administrator names a public address only.

After switching, **Rebuild the index** and let the workers finish it. The screen counts what is still
waiting.

### 4. Let the web server send downloads

If you sell large files: **Settings › Advanced › Sending downloads** (Solution 4).

### 5. Limit history

**Settings › General › Keep history for (days).** Stock movements, past prices and abandoned carts older
than this are deleted daily. With frequent stock updates across a large catalogue this table is the one that
grows. A year is plenty for most shops; orders are kept regardless.

### 6. A network

For several shops on one WordPress network, one worker can serve them all (`--network`), each site in turn.
Give a very busy site its own workers.

## Managing a large catalogue

Size is also a problem of work, not only of speed.

**Change products with files, not by hand** (Manual, Chapter 5).

- Import changes only the columns in the file. A nightly file from your supplier with `sku`, `price` and the
  stock columns updates those and nothing else.
- Rows are worked through in the background. The shop counts every refusal, lists the first 200 reasons
  and goes on to the next row.
- From the command line or a script, the same import runs through the shop's API (Chapter 21).

**Use attribute sets** (Chapter 3). Ten thousand products with their own "Size" are ten thousand things to
correct. One set is one.

**Keep filters few and specific to categories.** A filter shows only where products have values for it; even
so, each one is counted for every listing. Let categories choose their own.

**Find problems with the list's filters**: *What is missing*, *Stock*, *What is shown*. At this size nobody
finds a product without a weight by looking.

**Think before making variations.** A product with four attributes of five options each is 625 variations.
Where options only change the price, use attributes with a price change instead (Chapter 3).

## Keep extensions cheap

Every extension that runs at checkout or on a listing runs for every shopper.

- An extension has a budget of time and of reads for each run, and **Recent runs** shows how much each run
  used. Look at it before a sale, not during.
- Prefer extensions that do their work **in the background** (after an order is paid) over ones that work
  while the shopper waits.
- An extension that calls an outside service at checkout makes your checkout as fast as that service.

## Check it works

- **System › Background jobs**: *longest wait* stays in seconds through your busiest hour.
- **System › Status**: nothing marked *Needs fixing*.
- A category page and a search, timed logged out, at a busy time.
- An import of a full supplier file, started in the afternoon: shoppers notice nothing.

## Good practice

- **Measure before and after each step.** Do not take step 3 because it sounds serious.
- **Test on a copy with the real catalogue**, not with twenty products.
- **Watch the failed jobs.** At volume, a failing job is hundreds of failing jobs by morning.
