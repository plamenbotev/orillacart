# 95 · An order's notes at an erasure

Status: built (2026-12-29). PLAN item 1510.

Erasing a person empties their order of its details but keeps its history, as the books and the shop need it: placed,
paid, refunded, sent. A note may name the person: staff write "Ada called, leave it with the neighbour at 12". The
erasure used to look through the notes for the order's email, names, phone and street and put "[erased]" in their place.

That was the last place where the shop searched for a person, and it failed as every search does ([design
94](94-erasing-a-person-is-exact.md)). It missed "Ada" alone, the neighbour, a second phone number or a name spelled
otherwise. And it harmed: a customer named "Paid" would take the word out of "Paid by bank transfer".

## Decision

**A note is either the shop's own sentence or somebody's words, never both.** The sentence is written in the plugin's
code and holds only what stays with the order anyway: amounts, states, items, numbers of shipments and refunds. The
words are everything else. An erasure deletes the words, the whole note, and keeps the sentences. Nothing is searched.

What used to be one line of both is two:

| What happened | The shop's sentence, kept | Somebody's words, deleted |
| --- | --- | --- |
| Staff, an add-on, a script or the assistant noted something | – | the note |
| Refund with a reason | "Refunded 10 EUR outside the shop." | the reason typed |
| Price changed, with a reason | "Gift wrap: 2 EUR on the whole order." | the reason typed |
| Status changed or marked paid, with a remark | "Status changed from paid to sent." | the remark |
| The order needed attention, and was handled | "Marked as handled." | what it needed attention for |
| A courier brings a parcel back | "The courier is bringing shipment 12 back." | the courier's reason |
| A return approved or refused | the return itself keeps its state | the message to the customer |

A note about a gift card says it was sent "to the customer"; the address is the order's.

**What is not said to be a sentence is words.** The mistake to fear is a new note that names somebody and stays. So the
door everybody outside uses (`AddOrderNote`: the REST route, add-ons, scripts, the assistant) gives words, always. Only
the plugin's own code can give a sentence (`Order::record()`), and it passes what it was told beside it.

**A reason goes wherever it is kept.** The refund and the price change hold the reason typed too, so the erasure empties
it there as well. One exception waits: a refund still open at the provider keeps its reason until it settles, since
the provider must be asked for it again in the same words; then it goes by itself.

**What waits for the shop still waits.** An order that needs attention when it is erased keeps the mark, with a sentence
that says to look at its payments and returns in place of the reasons.

## How it is made

- `order_notes.kept` says that a note stays; it is false unless the code said so. Notes written before this count as
  words: there are no shops in production, and deleting one too many is the safe mistake.
- `Order::anonymise()` deletes the notes not kept, and the reasons of price changes. `ForgetErasedRefunds` does the
  refunds.
- `OrderService::note()` takes the shop's sentence and the words apart; `addNote()` takes words.

`PersonalDataTest` erases an order with notes of every kind of writer, finds what they wrote nowhere in it, and finds
each of the shop's sentences still there.

## Considered and left

- **One note of two parts**, the words emptied at an erasure. It keeps the note's date, at the price of a second text
  column, of notes that read "[erased]", and of every reader putting the two together. A line deleted is simpler.
- **Delete every note.** The least code, but the shop loses when an order was refunded and sent, which the orders are
  kept for.
- **Keep or delete by who wrote it** (the `author` there is). A refund's note is staff's by its author and the shop's by
  its text.
- **Keep harmless reasons.** "Arrived broken" is useful later and names nobody, but the shop cannot tell it from "Ada's
  husband returned it".
- **Search better.** It stays a guess.

A note written on an order after its erasure stays: whoever writes it knows that the customer was erased.
