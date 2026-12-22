# 81. Extensions and OrillaScript as a companion plugin

Status: being built (PLAN 1240–1259), from 2026-12-22. The mechanism is in place (PLAN 1240); the move is next.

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

The companion is built from this repository and released with the core. It plugs into the core as it boots: its
services into the core's container, its entities into the core's Doctrine, its migrations into the core's
migrator, its routes and admin screens into the core's. It uses the core's renamed libraries, and keeps using the
48 classes of other modules it uses today (order and customer services, jobs, mail, translations, search, the
assistant's tool contracts), so its behaviour does not change.

The core gains one private way to load such a module, for its own companions only: not the add-on API, which
stays what third parties use and changes only by adding. Other companions can use it the same way later.

Rejected: an add-on on the public API alone. Each of the 48 internal uses and the template hooks would need a new
public, versioned API, far more work, and the behaviour would drift from today's.

### Staying in step with core updates

An exact version match would switch the extensions off after every core update from WordPress.org, often
automatic, until the companion caught up; with them any checkout part an extension adds, such as a shipping method.
So:

- A companion declares the core's minor series it runs on (`'core' => '2.0'`: 2.0.0 up to, not including, 2.1).
- Within a minor series the core keeps what companions use unchanged; a check will refuse a change to it in a
  patch release, as `bin/extension-api` does for the add-on API.
- The core holds back its own automatic update to a version outside an active companion's series
  (`auto_update_plugin`), and says so in the admin: update the companion first. It only waits; it installs nothing.
- The companion updates itself from its own server: guideline 8 binds the core, which never downloads it.
- Both are released together for each minor series, so a matching companion exists before the core's update is
  offered.
- A core updated by hand outside the series leaves the companion off, with a notice naming the version to install.
  Its extensions stop as a stopped extension does now: their parts drop out, and checkout keeps working.

### The mechanism (built: PLAN 1240)

- **Finding them.** A companion is an ordinary plugin (`Requires Plugins: orillacart`) whose folder holds
  `orillacart-companion.php`, a manifest that returns literals only: its name, its module class, the core's series
  it runs on, its namespaces and folders, the namespace of its migrations and its text domain. Its plugin file does
  nothing: WordPress includes `orillacart-extensions/` before `orillacart/`, so the core, while WordPress includes
  it, reads the active plugins and loads each companion itself (`ActiveCompanions`). A manifest that says anything
  else is refused, as is a companion for another series, one active twice, and, on a network, one active on a
  single site: there only a companion active for the whole network counts, so every shop of it runs one build.
- **One list.** `Companions` (on the `PluginContext`, made once per process) lists those loaded, sorted by name,
  and those refused with why; everything below asks it for a companion's files, never a path of its own.
- **The build.** The core's build names its companions (`2.0.0+20261220130000 extensions-2.0.0+20261222090000`):
  one added, removed or updated is a new build, so the upgrade on the next request runs its migrations, and the
  caches made for the old build go.
- **Services.** The companion's `Module::configure()` adds its services after the core's, typically by loading its
  own `config/services.php`. Routes, hooks, jobs, commands, admin pages, assistant tools and the rest join as the
  core's do, by the interfaces and attributes they carry. The release's own container is compiled for the core
  alone; with companions one is compiled on the site once per build and cached as the development one is.
- **Database.** Its `src/*/Domain` folders join the core's Doctrine mapping; its `migrations/` join the core's in
  the same table of versions run, after the core's, each plugin's by date (`CoreMigrationsFirst`).
- **Screens, templates, words.** An admin page names its script; it is found in the core's `build/admin`, else in
  the companion's that built it, translated in the companion's text domain. Its `templates/` folder follows the
  core's. Its words load from its `languages/` folder.
- **The admin.** `CompanionPlugins` shows each refusal with what to do, and holds back the core's automatic update
  as above.
- **Proven** by an example companion in `tests/Fixtures/Companions/example`: a service, a route, a table and its
  migration, a screen and a template (`CompanionPluginTest`, `KernelTest`, `ActiveCompanionsTest`).

## Checks

- The core alone builds, installs and passes its tests with no trace of the companion: no script, no `eval` of
  its own, no console; Twig's compiled templates stay, as other directory plugins have them.
- With the companion, every test passes as today.
- A layer rule refuses a core module that names the companion's.
