# 95 · An order's notes at an erasure

Status: proposed (2026-12-29), waits for the owner. PLAN item 1510.

Erasing a person empties their order of its details but keeps its history, as the books and the shop need it: placed,
paid, refunded, sent. A note may name the person: staff write "Ada called, leave it with the neighbour at 12", and the
shop itself writes to whom it sent a gift card. Today the erasure looks through the notes for the order's email, names,
phone and street and puts "[erased]" in their place (`OrderNote::redact()`).

That is the last place where the shop searches for a person, and it fails as every search does ([design
94](94-erasing-a-person-is-exact.md)). It misses "Ada" alone, the neighbour, a second phone number or a name spelled
otherwise. And it harms: a customer named "Paid" would take the word out of "Paid by bank transfer".

## Decision

**A note has two parts: the shop's sentence and somebody's words.** The sentence is written in the plugin's code and
holds only what stays with the order anyway: amounts, states, numbers of shipments and refunds. The words are
everything else. An erasure empties the words of every note of the order and keeps the sentences. Nothing is searched.

| Note | The shop's sentence, kept | Words, emptied |
| --- | --- | --- |
| Staff wrote on the order | – | all of it |
| An add-on's or a script's note | – | all of it |
| Refund with a reason | "Refunded 10.00 EUR." | the reason typed |
| Status changed, marked paid or handled, with a remark | "Status changed from paid to sent." | the remark |
| Gift card sent | "1 gift card made and sent." | the address it went to |
| What a payment service or courier answered | "The payment failed." | its answer |
| Customer's account deleted, details changed | all of it | – |

**What is not said to be a sentence is words.** The mistake to fear is a new note that names somebody and stays. So the
door everybody outside the order uses (`AddOrderNote`: the REST route, add-ons, scripts, the assistant) gives words,
always. Only the plugin's own code can give a sentence, and it passes what it was told as words beside it.

**The note stays, with its date and its author.** One that was only words reads "[erased]", so the order's history shows
that something was noted and when. Notes the customer was sent are treated the same.

## What changes

- `order_notes` gets one column, `words`; `text` may be empty when there are words.
- `Order::addNote()` takes the words beside the sentence. `OrderNote::text()` gives both together, so the admin, the
  receipt, the emails, the API and the add-ons' events read what they read today.
- About fifteen calls that now put a reason or an address into the sentence pass it as words, and the shop's own notes
  that go through `AddOrderNote` today (shipping, returns, editing an order) go through the order's own door.
- `redact()` and the list of names it searched for go.
- Notes written before this count as words: there are no shops in production, and emptying one too many is the safe
  mistake.

A test makes an order with a note of each kind, each naming the person, erases it and finds them in none; another
finds the amounts and states still there.

## Considered and left

- **Empty every note.** The least code, but the shop loses why an order was refunded and when it was sent, which the
  orders are kept for.
- **Keep or empty by who wrote it** (the `author` there is). A refund's note is staff's by its author and the shop's by
  its text; the reason typed is in the same line. It would either lose the amount or keep the reason.
- **Search better.** It stays a guess.

## For the owner to decide

One thing is a matter of taste: the reason of a refund goes too, with the amount and date staying. A reason such as
"arrived broken" is useful later and names nobody, but the shop cannot tell it from "Ada's husband returned it".
Suggested: empty it.
