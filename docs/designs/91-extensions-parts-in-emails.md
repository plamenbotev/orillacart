# 91. Extensions' parts in the emails

Status: built 2026-12-24. PLAN 1377–1380.

The owner asked whether extensions should add blocks to the email editor ([design 90](90-emails-in-blocks.md)), or whether
that is a security concern. They should, but not as blocks: a block of the editor brings scripts that run in the admin with
the rights of whoever has it open.

## A part, of pieces

**An extension brings a part**: a name, a sentence on what it shows, which emails it is for, and a function that answers
what it says. The owner puts it where they want it, or leaves it out. It is one more of the parts the editor has, drawn by
the server, so nothing of the extension runs in the browser.

**It answers pieces, not HTML**: the texts, buttons, pictures, lists and columns the shop's own emails are made of, read by
the same rules. So there is no HTML to clean, a part wears the look the owner chose, and it is right in Outlook without the
extension knowing how. Words in braces stay words: a part fills no values, and names no place or part of the shop's.

## What it may not do

| Concern | Answer |
| --- | --- |
| Code in the admin or the email | None is taken: pieces are data, and a text keeps bold, italic, line breaks and links |
| Phishing in the shop's name, and pictures that tell who reads | Links and pictures only of the shop's site and of the hosts the part names; for a script, those the manager granted (`needs: { embed }`). One other address leaves out the whole part |
| Reading more than it should | It is told the number or id of what it says it is about, and no more; a script asks for `customers: read` to be given the customer's |
| Changing the shop when the owner looks at a preview | A script's part only reads |
| An email that waits or fails for it | What throws or breaks a rule is left out and logged; up to 30 pieces and 32 KB. A script's run has its budget |
| Posing as the shop or as another extension | The editor names the extension beside the part. A script's part has the extension's id in its name, so none takes the place of another's in an email |
| Taking away what the law asks for | Parts only add; what an email cannot be without is put back as before |

An add-on that is a WordPress plugin runs its own PHP and could do any of this without asking. For it the rules catch
mistakes; for a script, which has no other way, they are the boundary.

**The slot `email_after_order` is gone for scripts**: its HTML followed none of the rules above. An extension has one way into
the emails, with one set of rules. The script language is frozen, and this is the one thing taken back from it: no shop
ran an extension yet. Plugins keep the WordPress action.

**An email that names a part no longer there** can still be saved and sent: an extension switched off for a while leaves a
gap and comes back.

## Not chosen

- **Blocks of the editor** by extensions: their scripts would run as the admin.
- **HTML cleaned by an allow-list**: another cleaner to keep right, and each extension would have to know how mail programs
  show a button.
- **Values of the email in a part's words**: a name a customer typed could then name one.
