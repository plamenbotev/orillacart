# 82. Scripts without generated code

Status: planned, not now (PLAN 1261–1269). Agreed on 2026-12-22, to build after the companion split (design 81).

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

## How: closure compilation

The lexer, parser, syntax tree, declaration checks, the editor's and VS Code's tooling stay. Only the last step
changes: instead of writing PHP, the engine turns the checked tree into a tree of PHP closures, one per node, each
calling its children's. PHP does the dispatch, so it runs near the speed of the compiled code; a bytecode loop
written in PHP is several times slower and more code.

- Variables and functions are numbered slots, resolved when the tree is prepared; a script function is a closure,
  so a host function that calls back into the script (`cache.remember`, a list's `fn`) calls it as any closure.
- The semantics stay where they are: `Ops` for values, money and comparisons, `Context` for the budget, the
  debugger and the recordings. The engine calls them at the same points the generated code calls them now.

## What it guarantees

- **No generated code.** No PHP source is made from a script; nothing written to disk is included; no `eval`. A
  PHPStan rule holds the plugin to it: no `eval`, no include of a file the plugin wrote, no call of a callable made
  from a value (a string or an array naming a function).
- **Only known calls.** A host function is bound when the tree is prepared, from the host catalog's own entries;
  the engine never calls something a script's value names. Members of host values are read through `Ops`, as now.
- **Rights checked when used.** A host function checks the extension's permission when it is called, not only when
  the declaration was checked, so a tree changed after its check still cannot reach what the extension may not.
- **A signed cache of data only.** The prepared tree is cached as plain data (JSON decoded to arrays, never
  objects), signed with the site's key and its build; an entry edited, moved or from another build is refused and
  prepared again from the source.
- **The same limits.** Steps are counted at exactly today's points (each loop pass and call), time every 64 steps,
  memory as values are made and handed over; a limit stops the run and no `try` of the script catches it.

## How we know it is the same

Before the compiler goes, every script test, every example of the guide and the book, and a fuzz suite of
generated scripts run through both engines: the same results, errors and their lines, step counts and limit stops.
Benchmarks: the checkout's adjusters, a product listing that runs a price adjuster for each product, a loop of
50 000 steps, and preparing a large extension from its cached tree.

## What goes

The compiler's PHP writer, `GeneratedCodeGate`, `CompiledScriptStore` and its `eval`, the signed PHP files and the
`scripts` cache folder, and the AGENTS.md rule on the gate, replaced by the rule above.
