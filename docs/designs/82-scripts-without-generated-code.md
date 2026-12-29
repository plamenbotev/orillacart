# 82. Scripts without generated code

Status: built 2026-12-22 (PLAN 1261–1269), after the companion split (design 81). What was built differs from the
plan in two places, both said below: the nodes are small objects rather than closures, and variables are cells by
name rather than numbered slots.

## Why

Security. Today a script is compiled to PHP source; `GeneratedCodeGate` allow-lists what that source may call, and
the source is signed, written to a cache file and included, or loaded with `eval`. Every safeguard there guards
against one risk: a compiler bug, or a script the compiler did not foresee, that becomes PHP code running on the
site. The gate makes that unlikely; it cannot make it impossible, as a deny-list cannot (AGENTS.md: allow what is
known, refuse the rest).

The aim is to make it impossible by construction: no PHP source is ever made from a script, so there is nothing
to escape into. A bug then gives a wrong value or a refused run, never code.

Not the aim: the plugin directory. Its FAQ refuses plugins that "allow arbitrary code insertion or execution",
which an interpreter is as much as a compiler; the extensions stay in the companion (design 81) either way.

## How: a tree of known operations

The lexer, parser, syntax tree, declaration checks, the editor's and VS Code's tooling stay. Only the last step
changes: instead of writing PHP, the Compiler writes the checked program as plain data (lists, maps and scalars:
`["binary", "+", ["var", "total"], ["value", 1]]`), and the `Engine` makes that data into a tree of objects, one per
node, each calling its children's (`Scripting\Application\Nodes`). Nothing is evaluated or included; an operation
is one of the node kinds, a filter or a test one of the language's, an operator one of `Engine::OPERATORS`, a name
one the language allows. Anything else in the data is refused whole (`\UnexpectedValueException`), so a stored
program edited past its signature, or a bug, gives a refusal, never code.

The tree is made when a function of the program is first called, all of its functions together. Every request reads
what each enabled extension declares, and most run none or one of them: an extension that only declares costs the
reading of its data. All together, because a program is refused before any of it runs, not as far as it goes
(PLAN 1448).

- *Planned as closures, built as objects.* A PHP closure took about 780 bytes and a tree of them three times the
  memory of the compiled classes; a small readonly object with a `value()` or `run()` method takes a tenth of
  that, is as quick to call, and its class says what it is. A program now keeps less memory than the compiled
  class did (236 KB against 277 KB for a 3.6 KB source).
- *Planned as numbered slots, built as cells by name.* Each call's variables are `Cell` objects in its `Frame`,
  by name; a function made as a value shares its maker's cells, so it sees later changes as the compiled closures
  did by reference. Only a function that makes functions makes a block's variables new on each pass (so each
  pass's function keeps its own); others reuse their cells.
- A script function made as a value is a PHP closure, registered with `Ops::made()` with how many arguments it
  takes, so a host function that calls back into the script (`cache.remember`, a list's `fn`) calls it as before.
- The semantics stay where they are: `Ops` for values, money and comparisons, `Context` for the budget, the
  debugger and the recordings. The engine calls them at the same points the generated code calls them now.

## What it guarantees

- **No generated code.** No PHP source is made from a script; nothing written to disk is included; no `eval`. A
  PHPStan rule holds the plugin to it: no `eval`, no include of a file the plugin wrote, no call of a callable made
  from a value (a string or an array naming a function).
- **Only known calls.** A host function is called through the context by the name the checked script wrote, which
  reaches only the host catalog's own entries; the engine never calls something a script's value names. Members of host values are read through `Ops`, as now.
- **Rights checked when used.** A host function checks the extension's permission when it is called, not only when
  the declaration was checked, so a tree changed after its check still cannot reach what the extension may not.
- **A sealed cache of data only.** The prepared tree is cached as plain data (JSON decoded to arrays, never
  objects), sealed (encrypted, and refused when changed) with the site's key for its build and its key; an entry
  edited, moved or from another build does not open and is prepared again from the source. A copy of the folder tells
  nobody what an extension does.
- **Only what a manager enabled runs.** The files and the permissions of an enabled extension are signed with the site's
  key when it is enabled, and so is the list of extensions a start reads. A row changed past the shop, or signed with
  other keys, is read as `unapproved`: it runs nothing until a manager enables it again. Its source is not encrypted: what
  matters is that it is not changed, and a change of the site's keys must not lose it.
- **The same limits.** Steps are counted at exactly today's points (each loop pass and call), time every 64 steps,
  memory as values are made and handed over; a limit stops the run and no `try` of the script catches it.

## How we know it is the same

Before the compiler goes, every script test, every example of the guide and the book, and a fuzz suite of
generated scripts run through both engines: the same results, errors and their lines, step counts and limit stops.
Benchmarks: the checkout's adjusters, a product listing that runs a price adjuster for each product, a loop of
50 000 steps, and preparing a large extension from its cached tree.

## What was measured

The old and the new engine ran the same 3 091 sources (the conformance file, every example of the docs and 3 000
generated programs), 13 355 calls: the same values, errors, stacks and step counts. They differ only where a deep
recursion meets the memory limit, which is measured from PHP's own memory use and so stops a few calls apart.

| On the developer's machine (PHP 8.5, no OPcache) | Compiled PHP | Engine |
| --- | --- | --- |
| Compiling a 300-function source | 55 ms | 29 ms |
| Preparing it from the store, once a request | (an include) | 6 ms |
| One adjuster call | 6 µs | 7 µs |
| A loop of 50 000 passes | 17 ms | 36 ms |
| 200 items through `filter` and `map` with functions | 0.6 ms | 1.0 ms |

Loops run about twice as slowly, at 0.7 µs a pass, which the step limit bounds; the calls the shop makes per
request (an adjuster, a quote) cost the same.

## What goes

The compiler's PHP writer, `GeneratedCodeGate`, `CompiledScriptStore` and its `eval`, the signed PHP files and the
`scripts` cache folder, and the AGENTS.md rule on the gate, replaced by the rule above.
