# 81. Extensions and OrillaScript as a companion plugin

Status: replaced in part by [design 84](84-plugins-on-the-public-api.md) (PLAN 1305, 2026-12-22): Extensions is a plugin of its
own still, but on the public API with a container of its own; the manifest, the module and the joined containers
described here are gone. What follows is as it was built first (PLAN 1240–1274), from 2026-12-22.
into `companions/orillacart-extensions` (PLAN 1241–1246, 1251), and the release makes both zips (PLAN 1249, 1270).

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
  scripts' store, which loads them with `eval`); the shell (`src/Platform/Shell`, PsySH) was removed instead (PLAN 1247).
- The host functions (16 namespaces, all already inside the two modules), 37 REST routes, 2 hooks.
- The admin screens `extensions` and `extension-frame`.
- The tables `packages`, `package_versions`, `package_files`, `extension_runs`, `extension_recordings`,
  `extension_values`, `extension_objects` (since PLAN 1308 the shop's own `addon_fields` and `addon_records`): made by the steps of a plugin's own tables since
  PLAN 1314. There are no production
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

- **Finding them.** A companion is an ordinary plugin whose folder holds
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

### The extensions companion (built: PLAN 1241–1246, 1251)

- **Where.** `companions/orillacart-extensions/` holds the companion as a plugin: `orillacart-extensions.php` (a
  header and nothing else), its manifest, `src/` with the moved code under the same folders and namespaces as the
  core's (`Scripting`, `Packages`, `Platform/Scripting`, the extension parts of `Platform/Twig` and
  `Platform/WordPress/Extensions`), `config/services.php` and `tests/`. Its module (`ExtensionsModule`) tags the host functions and loads
  its services.
- **Hooks the core gives it.** Template sources that run sandboxed (`SandboxedTemplates`, which `TwigFactory`
  gathers), resources of the MCP server (`McpResource`), and defaults it replaces: no extension fields
  (`NoExtensionFieldValues`) until it aliases its own. What both use about extension templates' names is the core's
  (`Shared\View\TemplateNames`), as are the HTML cleaner and the extensions' emails.
- **Loading its classes.** Only the core's companion loader loads them, from the folder WordPress has the
  companion in, never Composer: in the test site the same files are also inside the core's mount, and a class read
  from two paths is declared twice. Tools and unit tests load the companions the repository carries with
  `Companions::inSource()` (the tests' bootstrap, PHPStan's, the docs generators); integration tests take the site's
  own context (`SiteContext`).
- **Its tables.** Since PLAN 1314 they are a plugin's own ([design 84](84-plugins-on-the-public-api.md)):
  `ExtensionTables` gives the shop the steps that make them, and they are read and written in SQL, with no entity
  and no migration.
- **Its screens.** The Extensions screen and the frames' scripts build into its `build/admin`
  (`npm run build:extensions`); their sources stay in `assets/admin` until the second build, since the core's blocks
  screen shows extension blocks through the frames' host. Their words are still the core's (`orillacart`): the
  manifest names no text domain yet.
- **Not declared:** `Requires Plugins: orillacart`. WordPress reads that slug as the last plugin file of the
  `orillacart` folder by name, which was OrillaCart Network (`network.php`), and then refuses to activate the
  companion unless that one is on (PLAN 1271). Renamed "Network Updates for OrillaCart" (PLAN 1316), it comes first, and any plugin
  may say it needs `orillacart`; Extensions does from its own container on (1305).
- **The shell** went instead of moving (PLAN 1247).

### The release (built: PLAN 1249, 1270)

- `bin/build` stages each companion inside the core's folder, so PHP-Scoper prefixes its use of the libraries
  with the core's, then moves it out and zips it apart: `dist/orillacart-extensions-<version>.zip`.
- `bin/compile-container.php` compiles the core's container alone, as before, and the container of the core with
  the companions into each companion's `generated/<build key>/` (`Kernel::prebuiltFile()`), the key a hash of the
  build: the core's version and latest migration and each companion's. It ships in the companion's zip only.
- A request runs on one container, chosen at boot: the core's alone without companions; the companion's, found
  for this very build (`Kernel::prebuilt()`); else one the site builds for these versions, with the memory raised
  first, cached by build, or written to a private temporary folder for that request when nothing is writable.
  Installing, updating or removing a plugin changes the build, so the next request takes the right one.
- `bin/check-build.php` refuses a core build holding a companion's code, and loads each companion's container
  from the prefixed libraries, asking it for a service of each plugin.
- With two companions active, neither zip has their container: the site builds one. Design 83 (PLAN 1274) would
  give each plugin its own container instead, joined by a registry.

## Checks

- The core alone builds, installs and passes its tests with no trace of the companion: no script, no `eval` of
  its own, no console; Twig's compiled templates stay, as other directory plugins have them.
- With the companion, every test passes as today.
- A layer rule refuses a core module that names the companion's: `deptrac.companions.yaml`, in `bin/check`.
