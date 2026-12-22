# Design 80: a shell for the shop

Status: built 2026-12-21 (PLAN 1228–1233), removed 2026-12-22 (PLAN 1247): it brought more risk than use for now.
Kept as the record of the design.

As built, against this design: script lines are `ocs <line>`, a PsySH command, rather than a mode switched with
`:ocs`; whose rights the shell has is WP-CLI's own `--user` (and the first shop manager otherwise), not `--as`;
`$shop` has `rest()`, `run()` and `ocs()`, and the prompt has `$app` (any service, by its id or short name, on a
container built for the shell with every working service reachable: PLAN 1238), `$em` (Doctrine's entity manager,
for entities, repositories and DQL) and `$wpdb`; without `--extension`, script lines are
compiled under an extension declaration that needs every permission but `http`, since the prompt can run any PHP. It opens only under WP-CLI on the command
line, runs no PsySH config file but its own settings, and keeps no history inside the site's folder (PLAN 1235).

Laravel has Tinker: a prompt inside the running application where a developer types PHP and sees the answer. This
is the same for OrillaCart: `wp orillacart shell`, a prompt inside a booted WordPress with the plugin's container,
where one can use the shop's classes and REST API, WordPress's functions, and the script language, with
completion and colours.

## What it is

- **A WP-CLI command.** `wp orillacart shell` starts it. The plugin already has WP-CLI commands (jobs, reports,
  export, search index); this is one more. It opens no route and no page: only someone with a shell on the server
  reaches it, and they could run any PHP there already. So it ships in the release, as Tinker ships with Laravel.
- **Built on PsySH**, the library Tinker uses: a read-eval-print loop with history, colours, `doc` and `show`,
  and tab completion of PHP (variables, functions, classes, methods by reflection).
- **Two modes.** PHP, the default; and OrillaScript, entered with `:ocs` and left with `:php`, or one script line
  at a time with `ocs> `.

## PHP mode

- WordPress is plain PHP: `get_option('blogname')`, `new WP_Query([...])`, `wp_insert_post([...])`.
- `$shop` is a small helper over the plugin:
  - `$shop->get(OrderView::class)`: a service from the container (completion lists the services by id);
  - `$shop->orders->find(1042)`, `$shop->products->find(…)`, `$shop->customers->find(…)`: the repositories most
    often looked at, read through the same Application classes the screens use;
  - `$shop->rest('GET', '/orders', ['status' => 'processing'])`: the REST API as the shell's user, with the same
    rights, nonce-free (a CLI request), answering the decoded body and the status;
  - `$shop->run(fn() => …)`: work inside `Transactions::run()`, as every change in the plugin must be.
- Answers are shown by PsySH's dumper; entities show their fields, money as money.

## OrillaScript mode

- Each line is compiled and run as a console run is, in the sandbox, with the usual budget per line.
- Variables carry from line to line: the session keeps them and hands them to the next line's run as its values,
  held to the run's 16 MB.
- An extension is chosen with `--extension=<id>` (or `:use <id>`): its functions, settings and granted
  permissions are then those of the running files; without one, a run has no permission, as a draft's console.
- Completion and colours come from what the admin editor and the VS Code language server already use: the script
  reference (host functions, filters, declarations) and the extension's own top-level functions. One source of
  that list, shared, not a third copy.

## Options

- `--as=<user>`: whose rights the shell has. The default is the first administrator, said on start; never "no
  user", since the REST API and the abilities check rights.
- `--read-only`: script lines run as a preview does (writes, mail, outbound calls and jobs refused), and PHP mode
  says it cannot keep that promise, so it is script mode only.
- ~~`--test`~~: dropped (decided 2026-12-21). The shell is for troubleshooting a real shop, so what it makes is
  real; to try things out without that, a developer runs it on a local copy, as Tinker is used.

## Issues

- **Scoping.** The release renames its libraries with PHP-Scoper. PsySH must be scoped too, but code typed at the
  prompt names classes by their real names: the scoper config leaves PsySH's own namespace and the plugin's alone,
  and a check starts the shell from the built zip (`bin/check site`).
- **Size and audit.** About 1–2 MB more in the zip; PsySH and nikic/php-parser move from require-dev to require and
  `composer audit` watches them.
- **No safeguards in PHP mode.** PHP mode is the whole site: nothing it does is rate-limited, logged in the change
  log or checked by the plugin's rules, unless it goes through `$shop->rest()` or `$shop->run()`. The docs say so
  plainly, at the top.
- **Completion in PHP mode** knows types by reflection; a repository's generic return types are known less well
  than in an IDE.
- **Windows** works through WP-CLI; colours depend on the terminal.
- **An admin version** (a prompt in the Extensions screen) is possible later, script mode only and for the full
  extensions right; not part of this design.

## Steps

1. PsySH and nikic/php-parser shipped and scoped; the command starts from the built zip.
2. The `$shop` helper: the container, the repositories, `rest()` and `run()`, with completion.
3. Script mode: a session that keeps variables between lines, each line a budgeted run, `--extension`.
4. Completion and colours for script mode from the shared script reference.
5. `--as`, `--read-only` and `--test`.
6. A docs page (`docs/shell.md`), a chapter in the book's developer part, and tests of the helper and the modes.
