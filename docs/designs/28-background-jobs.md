# 28 · Background jobs, with an overview for the shop

Status: built (2026-10-18), 28a–28c. Decided without answers, to keep going: emails moved onto jobs with the
indexing (28b), and done jobs are kept only as hourly counts; failed jobs keep their details.

## Why

Item 21 built a queue for one kind of work, search indexing: claimed with `FOR UPDATE SKIP LOCKED`, run by
WP-Cron, the end of requests or long-running workers, with retries and a heartbeat. Other work belongs off the
shopper's request too, and today runs inside it:

- **Order emails**: every status change sends mail synchronously, so a slow SMTP server slows checkout, and a
  mail that fails is logged and lost.
- **Shipment tracking**: the courier is asked hourly from cron, with no retry or record.
- **Later**: webhooks to other systems, exports, image work, abandoned-cart reminders.

The shop also needs to see this work: what is waiting, what failed and why, whether workers run, and to retry or
drop what failed. Laravel's queue with Horizon is the model.

## The job system (Shared)

One queue for all background work, in `jobs`:

| column | |
|---|---|
| id | made of the type and the key (`JobKey::id()`), so the primary key keeps one job of each; a random one without a key |
| place | the order jobs due at the same second run in: as they were pushed |
| queue | a lane: `default`, `search`, `mail`; workers can serve some lanes only |
| type | what to do: `search.index`, `mail.order` |
| unique_key | one pending job per key and type (a product to index): a second push only counts up its version. Compared byte by byte; a longer one than 150 bytes is kept as its hash |
| payload | JSON the handler reads: `{"order": 1042, "kind": "order_received"}`; ids and amounts, never personal data |
| version | starts at a random number and counts up with each push, so the same work queued again later is not taken for what was done before (PLAN 1571) |
| available_at, attempts, locked_until | as the index queue has them |
| locked_by, claimed_version | the claim that has the job (its worker and a word of its own) and the version it took |
| last_error, created_at | a done job is deleted, so it has no finish time |

- **Handlers**: one class per type implements `JobHandler` (`type()`, `handle(Job)`), and `BatchHandler` where many
  are done in one write, as indexing does; found by the container like scheduled tasks.
- **Pushing**: `Jobs::push(type, payload, uniqueKey?, at?)` from application services; the handler names the
  lane (`queue()`). Emails become a job pushed after the order's transaction commits, with five attempts and a
  growing delay between them. A keyed push again gives the waiting job its payload; `Jobs::pushUnlessQueued()`
  adds one only when none of its key waits or runs, so a job that walks pages keeps its page (PLAN 1098).
- **Claims**: a worker takes the one job it starts now, and the rest stay in the queue for any other (PLAN 1558); a
  `BatchHandler`'s jobs of a first attempt start together, and one tried before runs alone. A lock ends by time, so a
  worker slower than its lock can find its job taken over: each claim has a name of its own, and only it settles or frees
  the job (PLAN 1553). Run twice at once is then only the one job that outran its own lock: a handler's `lockSeconds()`
  is longer than its slowest job.
- **Locks** (PLAN 1559, 1570): what is due is looked for without a lock; then the job is locked by its id, with `FOR UPDATE
  SKIP LOCKED`, and nothing beside it. The keyed jobs a transaction pushes are written at its very end, sorted by id
  (`Transactions::last()`), so a checkout keeps no product's job from the others while it is saved. Every statement finds
  its jobs by the primary key: a push that finds one by another unique index locks the gap next to it as well, and two
  orders could end in a deadlock. A failure is never waited for while a job is locked; a retry has the failures first.
- **Steps**: a job that walks pages answers `JobOutcome::next(payload)`. It goes on with that payload unless it was pushed
  meanwhile, which starts it over (PLAN 1560).
- **Done once**: a handler marked `DoneInATransaction` has its work and its job's end in one transaction, so a worker that
  dies between the two leaves neither (PLAN 1568). Mail cannot be undone: `MailedOnce`, the one place that decides
  whether to send, marks it sent as soon as the mail system took it, and a job run again sends nothing (PLAN 1564). The
  mark is of what was pushed (`QueuedJob::pushed()`, the id and the version), so the same email asked for again is sent.
- **People**: a handler whose payload names someone says where (`NamesPeople`), and an erasure takes those jobs, waiting
  and failed; one whose work must still be done, as a withdrawal the law asks for, says so (`KeptAtErasure`, PLAN 1563).
- **Pushed while it runs**: the job runs again after, at the time given, or sooner when the run failed and its retry is
  due before. Its attempts start over once the run is settled, not at the push, so one that pushes itself and then stops
  its worker is given up in the end (PLAN 1557).
- **Retries**: each type has its attempts and back-off; a job that used them up is **failed**, kept in
  `failed_jobs` under its own id, so one for each work, with its payload and error until the shop retries or deletes it, or for 30 days.
- **Done jobs** are deleted; per type and hour, a counter row (`job_stats`: done, retried, failed, run time)
  keeps the history for charts, trimmed after 90 days.
- **Runners**: the same as the index has now, for every lane: WP-Cron every minute, the end of a request that
  pushed something, and `wp orillacart jobs work --loop [--queue=search,mail] [--max-jobs …]` with
  `jobs restart`, `jobs status`, `jobs failed`, `jobs retry <id|all>`, `jobs forget <id|all>`.
- **Workers** record their heartbeat with what they serve, the job they are on and until when it may take, how many they did and their
  memory, so the overview lists them.

The search index moves onto it: its queue becomes the `search.index` type with the product as unique key, so the
index code keeps its behaviour and gains the overview for free.

## The overview (Shop → Background jobs)

A React screen, refreshed every few seconds:

- **Now**: per lane, how many are due, are running, failed and will be tried again, or are scheduled, and the oldest waiting one's age; workers running, each
  with its lanes, current job, done count, memory and last sign of life; a warning when nothing runs the queue
  (no worker, and WP-Cron last ran more than five minutes ago).
- **Failed**: a list with type, what it was for (order #1042, product "Desk Lamp"), the error and when; retry or
  delete one or all; the payload on demand.
- **History**: done and failed per hour for the last day and per day for the last month, per type, and average
  run time.
- **Waiting later**: jobs scheduled ahead, such as sale boundaries.
- The search settings card keeps its short status and links here.

Permissions: shop managers (`manage_orillacart`).

## Not in scope

Priorities within a lane, job chains and batches of different types, and a public API for add-ons to push jobs
(it can be added to the extension API later).
