# 94 · Erasing a person is exact

Status: built (2026-12-26). PLAN items 1431–1436, 1438–1442, 1446.

Until now the shop looked for a person's email in whatever the add-ons keep: in the texts of their records, in jobs, in
logs and caches, as written, as JSON, a URL or base64 writes it. However well it looked, it could only guess: a phone
number, a name or a key made of the email it never found, and nobody could say what it had missed. So it no longer looks.

## Decisions

**Who keeps it, erases it.** The shop erases what it can name: its own data, and what an add-on declares as a customer's
or an order's (a reference of a record, a field on them). Everything else is erased by the add-on that wrote it, since
nobody else knows what it means.

**Every add-on says what it keeps.** A plugin calls `personalData()` or `keepsNoPersonalData()` when it registers; one that
calls neither is left out, whole, and the log says what to add. A script extension has `on person_erased`, or it is not
enabled: `on person_erased nothing` says that it keeps nothing of anybody, and `on person_erased fn(event)` forgets and
answers true. Whoever writes one, a person or an agent, has to think about it once. One enabled before this was asked does not
start after the update either: its failure shows on it, and it holds erasures up until its files say it and are approved.

**Code that is switched off never runs, so it holds the erasure up.** What it keeps is still there and only it could
forget it. While a plugin or an extension that keeps something of people is switched off, left out for a mistake, or on
but unable to start (its script no longer compiles), the export and the erasure are refused, and the message names it. The owner switches it on, or deletes it with its data. The
shop remembers which plugins keep something, by their folder, for as long as they are installed
(`SwitchedOffHolders`); an extension is judged by the files it last ran with, not by a draft written since.

**The shop goes last.** A script extension, and a plugin that has asked a service to keep something (`ErasesFirst`), forgets
the person before the shop erases anything of its own, outside its transaction, as it may have to call another server. Every
one is asked, also after one failed. The shop's part follows only when each has said that it is done; otherwise the shop
erases nothing, and whoever asked reads who did not forget. One that forgot already finds nothing when it is asked again.

**An erasure is a job** (`FinishErasure`), done once everybody has forgotten the person. Whoever asks for one waits for its
first try, since WordPress marks a request done by the answer it gets. The job is in the queue before that try begins and is
taken back when it succeeds: a try that failed, or was cut off, is made again after ten minutes, forty, a few hours and then
daily, for several days. After that it is among the failed jobs, where the owner runs it again. It holds the email until the
person is erased. WordPress's own request stays open meanwhile: asked again once the job is done, it finds nothing and closes.

**No decision rests on a typo.** That an extension keeps nothing is a declaration, checked before it is enabled, not an answer
found out while somebody is being erased. A handler has one question to answer, whether it is done, so it answers true or
false; an answer it forgot to give is null, which is not true. (`void` would have been that same null: "I keep nothing" and
"I forgot to answer" would have looked alike.) What is written out as another answer is refused before it is enabled.

**An export is whole or it is not made.** An extension that fails, answers in another form or gives more than the export
takes stops it, and is named, as a plugin does. Left out without a word, its part would be missing from what the person is
told is everything.

**Deleting an account asks too.** Before WordPress deletes a user, the add-ons forget the person, in the same order; nothing
is tried again by itself there, as the account is still the owner's to delete or keep; one that cannot stops the
deletion, and whoever deletes reads why. On a network the shops are asked in turn before the account goes; one that stops
it leaves the account, and deleting it again asks them all again. A shop that no request reached since an update is
updated first, and one that cannot be stops the deletion. A plugin on for one site alone is not loaded where a network's
account is deleted from, so it holds the deletion up until it is on for the whole network.

**What the shop writes down of the extensions' runs is emptied, for everybody.** The words of the run log, the debugger's
recordings and what `cache.set` keeps are in the extensions' own words: whom they name nobody can tell. They are kept for a
short while and for convenience, so any erasure empties them all. That a run took place, and how it ended, stays.

**Jobs say whom they are about.** The shop's own job types that carry an email say where in the payload it is
(`NamesPeople`), and those waiting and failed are found by that and go (PLAN 1563). What must be done all the same, such
as a withdrawal the person declared or the erasure itself, says that it stays until it is done (`KeptAtErasure`). An add-on takes its own back: `Jobs::forget()` and `forgetWith()`, in a
script `jobs.forget(name, { email: event.person })`, waiting and failed ones alike.

## The shop's own logs hold nothing to search

The change log keeps the values sent only for areas named as about the shop alone; of a change about a person it keeps
who, when, where, which fields, and amounts and states. There is nothing in it to erase, so nothing looks through it. The problems log leaves
emails out of its words and marks each row with whom it was about (`LoggedText::aboutMark()`): an erasure removes the
rows with the person's mark, and no longer looks for their address in the words. PLAN 1437.
