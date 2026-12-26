# 94 · Erasing a person is exact

Status: built (2026-12-26). PLAN items 1431–1436, 1438–1440.

Until now the shop looked for a person's email in whatever the add-ons keep: in the texts of their records, in jobs, in
logs and caches, as written, as JSON, a URL or base64 writes it. However well it looked, it could only guess: a phone
number, a name or a key made of the email it never found, and nobody could say what it had missed. So it no longer looks.

## Decisions

**Who keeps it, erases it.** The shop erases what it can name: its own data, and what an add-on declares as a customer's
or an order's (a reference of a record, a field on them). Everything else is erased by the add-on that wrote it, since
nobody else knows what it means.

**Every add-on says what it keeps.** A plugin calls `personalData()` or `keepsNoPersonalData()` when it registers; one that
calls neither is left out, whole, and the log says what to add. A script extension has `on person_erased`, or it is not
enabled: with the event it forgets and answers "erased" (or "nothing"), without the event it says that it keeps nothing of
anybody. Whoever writes one, a person or an agent, has to think about it once. One enabled before this was asked does not
start after the update either: its failure shows on it, and it holds erasures up until its files say it and are approved.

**Code that is switched off never runs, so it holds the erasure up.** What it keeps is still there and only it could
forget it. While a plugin or an extension that keeps something of people is switched off, left out for a mistake, or on
but unable to start (its script no longer compiles), the export and the erasure are refused, and the message names it. The owner switches it on, or deletes it with its data. The
shop remembers which plugins keep something, by their folder, for as long as they are installed
(`SwitchedOffHolders`); an extension is judged by the files it last ran with, not by a draft written since.

**Deleting an account asks too.** Before WordPress deletes a user, the add-ons forget the person; one that cannot stops the
deletion, and whoever deletes reads why. On a network the shops are asked in turn before the account goes; one that stops
it leaves the account, and deleting it again asks them all again. A shop that no request reached since an update is
updated first, and one that cannot be stops the deletion. A plugin on for one site alone is not loaded where a network's
account is deleted from, so it holds the deletion up until it is on for the whole network.

**What the shop writes down of the extensions' runs is emptied, for everybody.** The words of the run log, the debugger's
recordings and what `cache.set` keeps are in the extensions' own words: whom they name nobody can tell. They are kept for a
short while and for convenience, so any erasure empties them all. That a run took place, and how it ended, stays.

**Jobs say whom they are about.** The shop's own job types that carry an email say where in the payload it is
(`NamesPeople`), and a failed one is found by that. An add-on takes its own back: `Jobs::forget()` and `forgetWith()`, in a
script `jobs.forget(name, { email: event.person })`, waiting and failed ones alike.

## Left as they were

The change log and the problems log of the shop itself still look for the exact address in what they hold; they are the
shop's own texts, not an add-on's. PLAN 1437.

A script's handler runs in the background, after the shop's erasure is saved. One that fails for good is written to the
shop's log and does not undo the erasure.
