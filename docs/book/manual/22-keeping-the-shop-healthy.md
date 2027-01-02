# 22. Keeping the shop healthy

**This chapter:** the two screens that tell you how the shop is, what to do when they complain, and what
changes when the shop grows.

## Status

**Shop › System › Status** checks the shop. What needs a look comes first, what is broken before the rest; the
checks that found nothing wrong are folded under them. Each says what it looked at, in plain words, and carries
one of three marks:

| Mark | Means |
| --- | --- |
| **Good** | Nothing to do |
| **Worth a look** | Not broken, but it will cost you if left |
| **Needs fixing** | Something is wrong now |

Each check that is not good says what to do, and often links to the place. **Home** counts the ones that
need you (Chapter 2).

Some of what it checks:

| Check | Why it matters |
| --- | --- |
| **Problems the shop logged** | A payment or refund it could not record, an email that did not go, a courier or extension that failed. Each says what to do. |
| **The shop's download files are private** | Otherwise anyone who guesses an address gets what you sell |
| **Files shoppers send** | That uploads from forms are checked and kept privately |
| **The shop's background jobs** | Whether any have failed |
| **Stripe**, **PayPal** | Whether each is ready for live payments, webhook included |
| **Letters in the invoice PDFs** | Whether every letter an invoice printed had a font |
| **The shop's database tables** | Whether they are up to date |
| **Visitors behind a proxy or CDN** | Whether the shop can tell its visitors apart, which its limits against abuse depend on |
| **The shop's cache folder** | Whether other users on the server could change what the shop runs |
| **The key of the shop's credentials** | Whether stored secrets are sealed with the current key |

**Copy the report for support** copies the whole list as text, to send to whoever helps you.

Below the checks, the same screen holds:

- **Problems**: what went wrong that you should hear of, each once, with how often; kept for a month;
- **Test data**: how many test orders and test customers the shop has, and **Remove the test data**
  (Chapter 6);
- **Changes**: what shop managers changed in the shop's screens and through its API; kept for a year.
  Passwords and keys are not kept in it;
- **What the shop runs on**: the versions of the shop, WordPress and the server, folded until you ask to see them.

Look at this screen after installing, after moving to a new server, after every update, and whenever
something feels wrong.

## Background jobs

Some work is too slow to do while a customer waits: sending emails, building the search index, asking
couriers where parcels are, importing a file, running an extension's scheduled tasks. The shop queues such
work as **jobs** and does it in the background.

**Shop › System › Background jobs** shows the queue.

**Now**: for each kind of work (each *lane*), how many jobs are **waiting**, **running**, **to retry** (they failed
and will be tried again) and **scheduled**, the **longest wait**, and how many **workers** serve it.

**Workers**: who is doing the work. Out of the box it is WordPress itself, after each request and every
minute. The screen says when it last ran.

**Failed**: jobs that failed every attempt. Each is kept with its error for 30 days.

**History**: what was done, retried and failed in the last 24 hours and 30 days, with the average time.

### Reading it

| You see | It means | Do |
| --- | --- | --- |
| Nothing waiting, nothing failed | All is well | Nothing |
| A long **longest wait** | Work is arriving faster than it is done | Run workers (below) |
| Failed emails | The mail server refused them | Fix the mail, then **Retry all** |
| Failed jobs of an extension | The extension has a fault, or was changed while its jobs waited | Read the error; fix or disable the extension; retry or delete |
| The same job failing again after a retry | The cause is still there | Read the error before retrying again |

A failed job is not lost. **Retry** runs it again once the cause is fixed; **Delete** gives it up. Filter the
list by **Type** to deal with one kind at a time.

Opening a failed job shows its error and, for most kinds, the ids it works on. For jobs that may carry a
customer's details or codes (an email, a confirmation link, a newsletter address) that part is not shown, so staff
who may only see the settings never read them; what the job was for is always shown.

A job is tried several times before it counts as failed, with a longer wait each time. A refused email, for
example, is tried again after 1, 4, 16 and 64 minutes. So a short outage heals by itself, and what reaches
**Failed** really needs you. An email that went out but could not be marked as sent is failed straight away
rather than sent twice: ask the customer whether it arrived before you send it again.

## When the shop grows

A small shop needs none of this section. These are the steps, in the order they usually become worth taking.

### 1. Workers

WordPress runs the jobs when someone visits, for a few seconds at a time. A busy shop runs **workers**
instead: processes that take jobs as soon as they are due.

```text
wp orillacart jobs work --loop
```

Run as many as you need; each takes different jobs. Keep them running with your server's supervisor
(Supervisor, systemd), and after deploying a new version run `wp orillacart jobs restart` so that they start
again on the new code.

While workers serve a lane, visitors' requests leave it to them, and the site is faster for shoppers.

The first sign that you need workers: emails arrive minutes late, or **longest wait** keeps growing.

### 2. A persistent object cache

With Redis or Memcached behind WordPress, the storefront's listings share their totals and filter counts
between visitors. It is the single largest gain for a shop with real traffic.

### 3. Search

For a large catalogue, or when shoppers' typos should be forgiven, switch **Search with** to OpenSearch
(Chapter 15). You need a search server of your own; one on the web server's own network is saved by whoever
runs the server (on a network of sites, the network's administrator).

### 4. Sending large downloads

**Settings › Advanced › Sending downloads** lets the web server send bought files itself, once the shop has
checked the link, which frees the shop during long downloads. Choose the way your server supports and press
**Test and use**: a way is kept only after a test file went through it.

### 5. Staff roles

**Settings › Advanced › Staff roles** lists what each role may do in the shop, and is shown to full shop
managers only. **Change** opens a role: its name, and for each area of work (orders, refunds, customers,
catalog, marketing, reports, settings, extensions and keys) whether the role may look, look and change, or
neither. **Add a role** makes one of your own. A role you made can be removed once nobody has it; a role the
shop ships can be **put back as shipped**. What you change applies at once to everyone who has the role and
to every API key and assistant held to it. Shop manager is not listed: it may do everything. Solution 11 says
how to choose.

Of WordPress, Shop manager holds pages, posts, media, comments and categories, and never raw HTML. This is a list
of the shop's own, given when the role is first made. It does not follow the site's Editor role: widening Editor
does not widen Shop manager, and what you take from Shop manager stays taken.

### 5. Old history

**Settings › General › Keep history for (days)** deletes stock movements, past prices and the record of
abandoned carts older than that, daily. Orders are kept. A shop with many products and frequent stock changes
should not keep this for ever.

### 6. What deleting the plugin removes

**Settings › General › More options › Remove all shop data when the plugin is deleted** decides what happens when
somebody deletes OrillaCart on the Plugins screen. Off, as it begins, the orders, products and settings stay in
the database for when the plugin comes back. On, they go with it, for good. Only a full shop manager changes
this: staff who may change the other settings see it greyed, and the API and the assistant leave it as it is
for them.

## A network of shops

On a WordPress network, each site is a shop of its own with its own queue. One worker can serve them all:

```text
wp orillacart jobs work --loop --network
```

A busy site cannot keep the others waiting for long: each site gets its turn. Give a very busy site workers of
its own.

## Updates

1. **Take a backup** of the database and the uploads.
2. Update on a copy of the site first, if you have one.
3. Update.
4. Open **System › Status**. *The shop's tables are up to date* should be good.
5. Restart the workers, if you run any.
6. Place a test order.

## A monthly routine

- **Status**: anything not good?
- **Background jobs**: anything failed?
- **Integrations**: keys never used, apps nobody remembers connecting.
- **Extensions**: any that *failed lately*?
- **Orders › Needs attention**: empty?
- **A backup you have actually restored once.** An untested backup is a hope.

## Getting help

When you ask for help, send **Copy the report for support** from the Status screen, say what you did and what
you expected, and quote the message exactly. The shop's messages are written to say what happened and what to
do; the exact words usually contain the answer.

This is the end of Part I. Part II, *Solutions*, takes whole needs of a business and shows how the pieces of
this manual, and where necessary an extension, meet them.
