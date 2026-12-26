# Lesson 17. Releasing

**You will:** get an extension ready for a shop that is not yours, give it a version, move it as a file, bring out
a new version without losing its settings, and undo a change that went wrong.

**You need:** an extension you are happy with.

## Before it leaves your hands

An extension that works on your shop is not yet one that works on any shop. Go through this list:

| Check | Why |
| --- | --- |
| The check shows no findings | It cannot be enabled otherwise |
| **Run tests** passes, on a shop that is not yours if you can | Tests that named your products or customers fail elsewhere (Lesson 14) |
| `needs` asks for exactly what is used | Every permission is a question the owner must answer |
| `on person_erased` forgets everything the extension keeps of a person, or says it keeps nothing | It cannot be enabled without it (Lesson 11) |
| Every setting has a `label` and a `help`; the ones it cannot work without say `required: true` | The owner will not read your code |
| A secret has `goes_with` | So the key is used only with the account it belongs to (Lesson 5) |
| Every text is marked for translation | Lesson 15 |
| Nothing of your shop is written in the code: no ids, no addresses, no keys | They belong in settings |
| The `extension` block has a `version` | Next section |

Then write one more file. Add `readme.md` to the extension and say in it, in plain words: what the extension
does, what the owner must set up (an account with the courier, a key, a carrier under **Settings › Shipping**),
and what each permission is used for. It travels with the extension, and it is what a careful owner reads before
pressing **Enable**.

## The `extension` block, complete

```
extension "post" {
  name: "The Post"
  version: "1.0.0"
  language: 1
  needs: { orders: read, http: ["api.post.example"], assets: serve }
}
```

- **`version`** is yours to choose. The custom is three numbers, `1.0.0`: raise the last for a repair, the middle
  one for something new, the first when owners must do something after updating. The shop shows it beside the
  name; it does not compare versions for you.
- **`language`** says which version of OrillaScript the extension was written for. The language only ever grows:
  what you learned in this course will mean the same in every later OrillaCart. If you use something that was
  added in a later version of the language, say that number here, and an older shop will tell its owner to update
  instead of failing halfway. The reference guide notes where a feature needs a higher number.
- **`needs`** is the complete list of what the extension may do.

## Moving it: export and import

On **Settings › Extensions**, **Export** downloads the extension as a zip. Inside are your files, as you wrote
them, and one file the shop adds:

```text
extension.json
main.ocs
templates/note.html
```

`extension.json` names the extension and carries its translations:

```json
{
  "format": "orillacart-extension/1",
  "id": "post",
  "name": "The Post",
  "version": "0.7.0",
  "translations": {}
}
```

What is **not** in the zip: the settings, the secrets, and the records. A zip is the extension, not a shop's use
of it. You can send it to anyone.

On the other shop, **Import** takes the zip. The extension arrives **as a draft**: it does nothing until a
manager there reads what it asks for and enables it. Nobody can enable an extension for somebody else's shop.

From the command line it is the same:

```text
wp orillacart extension export post
wp orillacart extension install post-1.0.0.zip
wp orillacart extension list
```

You may also build the zip yourself, from a folder of files kept under version control: it needs only the files,
at its top or in one folder. File names in an extension are lower case.

## A new version

You repair something and export `1.0.1`. On the shop that runs `1.0.0`, **Import** notices that an extension with
this id is installed, names it, and asks before doing anything; **Replace it** puts the new files in place. On the
command line the same question is a flag, and the shop explains itself when you forget it:

> An extension with the id "post" is installed: The Post. Add --replace to put the zip's files in its place; its
> secrets are forgotten unless you also add --keep-secrets, for a new version of the same extension.

Read the second half of that message. **Replacing forgets the secrets, unless you say the file is a new version
of the same extension.** The id is only a name that a file gives itself. A stranger's zip could call itself
`post` too, and would then be handed the Post's API key. So the shop asks: is this really the next version of
what is installed? On the screen that is a checkbox, on the command line `--keep-secrets`.

After the files are replaced, **the shop still runs the old ones**. You know this rule from Lesson 7: what runs
is what was enabled. The new files run when a manager presses **Enable the new files**, and if the new version
asks for a permission the old one did not have, that is when the manager is asked.

So an update has three separate steps, and each can be checked before the next:

1. the files arrive (nothing changes for shoppers);
2. someone runs the tests on the new files (still nothing changes);
3. a manager enables them.

## When an update goes wrong

Every save, import and restore keeps the files as they stood before. The extension's **Versions** section lists
the last thirty, with what changed in each. **Restore** brings any of them back.

A restore, too, only changes the *files*. The shop goes on running what was enabled until you enable again. That
makes it safe to try: restore, look, run the tests, and only then enable.

If an extension is misbehaving right now, the fastest remedy is **Disable**: everything it added leaves the shop
at once, and its files, settings and records stay. Enabling it again asks for its permissions again.

## Removing an extension

**Uninstall** removes the extension and what belongs to it: its files, settings, records and field values. The
shop offers you an export of the records first, because this cannot be undone. **Disable** instead when you only
want it to stop. One that keeps something of people and is disabled holds up every request to be forgotten, since only it can
forget its part: enable it again for that, or uninstall it.

## Keeping your sources

The Extensions screen is a fine place to write. For anything that will live long, also keep the files in a folder
on your computer, under version control:

- The VS Code extension that comes with OrillaCart highlights `.ocs` files, checks them as you type, and has
  commands to pull an extension's files from a shop into a folder and to push them back.
- `wp orillacart script check main.ocs` and `wp orillacart script test main.ocs` check and test a file from the
  command line, for instance before every commit.
- The shop's AI assistant can read, write, check and test extensions with the same rules you have learned, and
  asks the owner before anything is enabled.

Whatever tool wrote the files, the last step is always a person's: **enabling stays in the admin.**

## What you have learned

- Before releasing: no findings, tests pass elsewhere, the fewest permissions, labelled settings, marked texts,
  nothing of your own shop in the code, a readme.
- `version` is yours; `language` says which OrillaScript the file needs.
- **Export** gives a zip of the files and translations, without settings, secrets or records.
- **Import** brings an extension in as a draft; replacing an installed one is asked for, and keeps its secrets
  only when you say it is the same extension's new version.
- Files arriving, tests passing and enabling are three steps.
- **Versions** and **Restore** undo a change; **Disable** stops an extension at once; **Uninstall** removes it and
  its data.

## Exercises

1. Go through the checklist with your `post` extension. Write down every item it does not pass yet, and repair
   them.
2. Write its `readme.md`. Give it to someone who has not seen the extension. Can they set it up without asking
   you anything?
3. Export it, change one price in the editor, save, and import the zip again with **Replace it**. What is in
   **Versions** now? What does the shop run?
4. Break a function, save, enable the new files, and then bring the working version back with **Restore**. How
   many clicks was it, and at which of them did shoppers get the working version again?
5. Your next version needs `customers: read`, which the last one did not. Describe what the owner sees when they
   update, step by step.
6. Why is it right that a zip carries translations but not settings? Give one thing that would go wrong if it
   carried the settings.

Next: Lesson 18, *A whole project*.
