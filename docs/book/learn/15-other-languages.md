# Lesson 15. Other languages

**You will:** mark the words your extension shows so that they can be translated, handle "1 parcel" and
"3 parcels" properly, and learn where the translations are entered.

**You need:** Lessons 9 and 10.

## Why mark words at all

A shop in two languages shows each visitor the page in theirs. The shop's own words are translated already. Your
extension's words are not, and the shop cannot guess which pieces of text in your files are meant for people and
which are a setting's key or a courier's code.

So you tell it. You wrap each text a person will read in a function, and the shop does the rest: it collects
those texts, lets someone translate them, and prints the right one for each visitor.

On a shop with one language, marking changes nothing you can see. **Mark the words anyway, from the first
line.** Marking later means finding every sentence again.

## Four functions

```
extension "post" {
  name: "The Post"
  version: "0.6.0"
}

fn greeting(name) {
  return __("Hello %s")|replace({ "%s": name })
}

fn waiting(count) {
  return _n("%d parcel waits", "%d parcels wait", count)|replace({ "%d": count })
}

fn verb() {
  return _x("Post", "a verb") ~ " / " ~ _x("Post", "the company") ~ " (" ~ language() ~ ")"
}
```

| Function | For |
| --- | --- |
| `__("words")` | a text. The name is two underscores. |
| `_n("one", "many", count)` | a text that depends on a number |
| `_x("words", "context")` | a word that means two things, with a note saying which |
| `_nx("one", "many", count, "context")` | both at once |

In the **Console** of our test shop, which is in English:

| Run | Answers |
| --- | --- |
| `greeting` with `["Ada"]` | `"Hello Ada"` |
| `waiting` with `[1]` | `"1 parcel waits"` |
| `waiting` with `[3]` | `"3 parcels wait"` |
| `verb` | `"Post / Post (en_US)"` |

In the shop's own language the words come out as you wrote them. `language()` gives the language being shown, as
a code such as `en_US` or `de_DE`.

### Whole sentences, values put in afterwards

Look at how `greeting` is built: the *whole sentence* is marked, with `%s` standing where the name goes, and the
name is put in afterwards with `|replace`.

Never do it the other way round:

| Write | Not |
| --- | --- |
| `__("Hello %s")\|replace({ "%s": name })` | `__("Hello") ~ " " ~ name` |
| `__("%s of %s delivered")` with both put in | `done ~ " " ~ __("of") ~ " " ~ all ~ " " ~ __("delivered")` |

A translator who gets "of" alone cannot translate it: the word depends on the sentence. And many languages put
the parts in another order. Give the translator the sentence; they will move the `%s` to where it belongs.

### The words must be written in the call

`__(name)`, with a variable inside, does not compile:

> "__" takes the words themselves, written as a string, so they can be listed for translators: put the values in
> after, as __("%s left")|replace({"%s": count})

The shop finds your words by reading your files, not by running them. A text it cannot see in the file cannot be
listed for anyone to translate.

### One and many

English has two forms: one parcel, two parcels. Polish has three, Arabic six, Japanese one. `_n` takes the
English pair and the number, and the shop picks the form the visitor's language needs for that number. Never
write `count == 1 ? … : …` for a text: that is English grammar written into the code.

### The same word, two meanings

"Post" is a verb and a company. In German they are different words. `_x("Post", "a verb")` tells the translator
which one this is. The second argument is never shown to visitors; it is a note for the translator. Use `_x`
whenever a short text could be read two ways: "Order" (the thing, or the command), "Open" (a state, or a button).

## In templates

A template writes its words in double quotes (you have been doing so since Lesson 9), and the script hands it
whatever has a value in it, a plural above all:

```
slot "cart_before" { template: "hello.html" } fn(context) {
  let count = 3
  return { days: _n("%d day", "%d days", count)|replace({ "%d": count }) }
}
```

```html
<p id="x-post-hello">{{ "Delivered by the Post" }}: {{ days }}</p>
```

This prints *Delivered by the Post: 3 days*. Both words are listed for the translator: the template's by its
line, the script's by its own.

## What needs no marking

Everything a *declaration* says to people is translatable by itself:

- the extension's `name`;
- a setting's `label`, `help` and choices;
- the `name` of a shipping method or a payment method;
- a checkout field's `label`, `help` and choices;
- the `label` and `help` of a field on a product, an order or a customer;
- the `label` of a column, a filter or an order action, and a block's `title` and `description`.

So `shipping_method "post" { name: "The Post" }` is already complete.

Two things stay as written: the `title` and `description` of a route or an assistant tool, because they are read
by an AI model and not by a visitor.

## Where the translations are entered

Open the extension on **Settings › Extensions**. Its **Translations** section lists every word the shop found,
with where it stands:

| Word | Where |
| --- | --- |
| The Post | extension: name |
| Hello %s | main.ocs, line 7 |
| %d parcel waits / %d parcels wait | main.ocs, line 11 |
| Post *(a verb)* | main.ocs, line 15 |
| Post *(the company)* | main.ocs, line 15 |
| Delivered by the Post | templates/hello.html, line 1 |

On a shop with several languages (set up with Polylang or WPML; Part I, *Several currencies and languages*),
each word has a field per language, and a plural has a field for each form the language has. Fill them in and
press **Save translations**. On a shop with one language the section lists the words and there is nothing to
fill.

Things worth knowing:

- **A word your extension has no translation for takes the shop's own**, when the shop has the same text.
  `__("Free shipping")` needs nothing in a language OrillaCart is translated into.
- **A word is its text.** The same text with the same context is one word, wherever it stands; translate it
  once. Change the English, even by a comma, and it is a new word with no translations. Settle the wording
  before the translators start.
- **Translations travel with the extension.** An export (Lesson 17) carries them beside the files.
- **Which language is shown** is the page's for a visitor, the reader's for an email, and the manager's own in
  the admin.

## Money and dates are not words

Do not translate a price by hand. Hand the template the money, and `{{ amount }}` prints it as the shop prints
prices; in a sentence the script makes, `price.text(amount)` writes it the same way. A date is written in the
script, in the form the sentence needs.

## What you have learned

- Mark every text people read: `__`, `_n` for numbers, `_x` for a word with two meanings.
- Mark whole sentences and put the values in afterwards with `|replace`.
- The words stand in the call as written; a variable there is refused.
- What declarations say (`name`, `label`, `help`, choices) needs no marking.
- Translations are entered in the extension's **Translations** section and travel with its export.
- `language()` gives the language being shown.

## Exercises

1. Find every text in your `post` extension that a shopper or the owner can read and that is not yet marked. Do
   not forget the messages of `fail refused(…)`.
2. Rewrite `"At most " ~ most ~ " of " ~ line.name ~ " in one order."` from Lesson 8 as one marked sentence with
   two values put in.
3. Mark "Booked" twice with `_x`: once as a parcel's state, once as a button. Look at the **Translations**
   section. How many words appear?
4. Change "Hello %s" to "Hello, %s!" and look at the section again. What happened to the old word, and what does
   that tell you about when to fix wording?
5. A colleague writes `__("You have ") ~ count ~ __(" parcels")`. Give two different reasons why a translator
   cannot do good work with it, and write it properly.

Next: Lesson 16, *Testing and debugging*.
