# 81. Extensions and OrillaScript as a companion plugin

Status: planned, not now (PLAN 1240–1259). Asked for on 2026-12-22; deferred.

## Why

The plugin directory's Plugin Developer FAQ (last modified 10 November 2026), under "Are there plugins you don't
accept?", says: "We also do not accept new plugins that allow arbitrary code insertion or execution. Examples
include PHP or JavaScript editors, file managers, and AI tools that generate code intended to be executed on the
site." OrillaCart as one plugin falls under it three ways: the extension editor takes code that the shop compiles
and runs (sandboxed, but code all the same, and extensions may serve JavaScript to browsers); an AI agent over the
MCP server can write that code through the extension routes; and the shell is a PHP console. The same page asks
for a plugin "without development tools", which the shell is. The Detailed Plugin Guidelines and Common Issues do
not say this; the FAQ does.

Moving the script language, extensions, their routes and the shell into a plugin of their own leaves the core
with none of these, and the core can go to the directory while the companion is hosted elsewhere. The FAQ and
guideline 8 then hold the core to naming the companion, never downloading or installing it.

With the companion installed, everything works as it does today: same screens, routes, tables, behaviour.

## What moves

- `src/Scripting`, `src/Packages` (about 26 000 lines, 274 files), `src/Platform/Scripting` (the compiled
  scripts' store, which loads them with `eval`) and `src/Platform/Shell` with PsySH.
- The host functions (16 namespaces, all already inside the two modules), 37 REST routes, 2 hooks.
- The admin screens `extensions` and `extension-frame`.
- The tables `packages`, `package_versions`, `package_files`, `extension_runs`, `extension_recordings`,
  `extension_values`, `extension_objects`: created by the companion's own migrations. There are no production
  shops, so no data moves; the core's migrations stop creating them.
- The extension parts of the template engine and its WordPress side (`Platform/Twig`: templates replaced by
  extensions, extension words, extension assets; `Platform/WordPress/Extensions`: the frames and their HTML
  cleaning), 14 files.
- The MCP server's script tools (`ScriptGuide`, `ScriptReference`), which become a tool source the companion adds.
- The guide, the reference, the book's script course, the VS Code extension and 95 test files.

## Open: the core's template editor

The admin edits the shop's Twig templates (emails, storefront), which run sandboxed. That is template code
written in the admin, closer to HTML output (which the FAQ permits "provided it is properly escaped") than to a
PHP editor, but a reviewer may read it as code insertion. Ask the review team before deciding whether it stays.

## How: a companion from the same repository

The companion is built from this repository and released with the core, at the same version. It refuses to run
unless the core's version is exactly its own, and says so in the admin. It plugs into the core as it boots: its
services into the core's container, its entities into the core's Doctrine, its migrations into the core's
migrator, its routes and admin screens into the core's. It uses the core's renamed libraries, and keeps using the
48 classes of other modules it uses today (order and customer services, jobs, mail, translations, search, the
assistant's tool contracts), so its behaviour does not change.

The core gains one private way to load such a module, for its own companions only: not the add-on API, which
stays what third parties use and changes only by adding.

Rejected: an add-on on the public API alone. Each of the 48 internal uses and the template hooks would need a new
public, versioned API, far more work, and the behaviour would drift from today's.

## Checks

- The core alone builds, installs and passes its tests with no trace of the companion: no script, no `eval` of
  its own, no console; Twig's compiled templates stay, as other directory plugins have them.
- With the companion, every test passes as today.
- A layer rule refuses a core module that names the companion's.
