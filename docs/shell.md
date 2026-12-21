# The shop's shell

`wp orillacart shell` opens a prompt inside the shop, as Laravel's Tinker does: PHP with WordPress and OrillaCart
loaded, the shop's REST API through `$shop`, and OrillaScript a line at a time. It is built on
[PsySH](https://psysh.org) and ships with the plugin; it is reached only through WP-CLI, by someone who can already
run PHP on the server. Design: [80](designs/80-shop-shell.md).

```
wp orillacart shell
wp --user=admin orillacart shell --extension=loyalty --read-only
```

## At the prompt

| Type | Does |
| --- | --- |
| `get_option('blogname')`, `new WP_Query([...])` | WordPress, as PHP |
| `$shop->rest('GET', '/orders', ['status' => 'processing'])` | the shop's REST API ([reference](rest-api.md)) as the shell's user: `['status' => 200, 'data' => …]` |
| `$shop->rest('PUT', '/orders/1042/status', ['status' => 'completed'])` | the same for changes: the body is the parameters, as JSON, with the user's nonce; the route checks the user's rights and the request as for the admin screens |
| `$shop->run(fn() => …)` | work in one of the shop's transactions: all of it is kept, or none |
| `$app->get('OrderRepository')->find(173)` | any service of the plugin, by its class's short name or its id; Tab after `$app->get('` lists them, `$app` alone says how many there are, `$app->container()` is the container itself |
| `$em->getRepository(Order::class)->findBy([], ['id' => 'DESC'], 10)` | Doctrine's entity manager: entities, repositories, DQL (`$em->createQuery('SELECT COUNT(o.id) FROM OrillaCart\Ordering\Domain\Order o')`) |
| `$shop->run(fn() => $em->find(Order::class, 173)->…)` | a change to entities: inside `run()`, which saves it (flushes) and keeps all of it or none |
| `$wpdb->get_results('SELECT …')` | WordPress' database, as SQL |
| `ocs let total = money("9.90") * 3` | a line of OrillaScript; what it declares (`let`, `fn name(…) { … }`) is kept for the next |
| `ocs total\|amount` | a value worked out is shown |
| `ocs` | the variables kept |
| `$shop->ocs('total * 2')` | a line of OrillaScript from PHP, its value as PHP data |
| `help`, `doc`, `show`, `ls`, `history` | PsySH's own commands |

Tab completes PHP (variables, functions, classes and their methods) and, after `ocs`, the script's names: the
variables and functions kept, the extension's functions, the host's functions (`shop.orders.search`, `http.get`…),
the filters and the keywords. Input is coloured as you type and completions show in a menu; `--basic` gives
PsySH's plain line editor instead.

A value at the end of a line with no semicolon is shown; with a semicolon it is not.

## OrillaScript lines

Each line runs as an extension's console run does: compiled, sandboxed, within the same budget (2 seconds,
16 MB, 100 000 steps). The compiled lines are kept in memory, never in the site's cache folder.

- Without `--extension`, lines may use every permission (orders, products, customers, email…) but `http`, which
  needs hosts an extension declares.
- With `--extension=<id>`, lines have that extension's functions and the permissions it was granted, as its
  Console does: an enabled one's files as enabled, a draft's as saved with nothing granted.
- With `--read-only`, what would change the shop, send mail, call out or push a job is refused, as in a preview.

## Its container

The site runs on a container that keeps only each area's services and folds the rest (repositories, adapters,
helpers) into them. For `wp orillacart shell`, and only for it, the plugin boots on a container built as the shell
starts, about half a second, in which every working service is reachable by its id: the site's hooks, `$shop`,
`$em` and `$app` all use that one container, so there is never a second copy of a service or of the database
connection. Nothing else runs on it, and it is never kept.

## What guards it

- It opens only from WP-CLI on the command line. Nothing else (a web request, another script that reaches the
  class) can start it, and opening its files in a browser runs nothing: no PHP file the plugin ships does anything
  when opened that way (a test reads them all).
- It runs no PsySH config file: not a `.psysh.php` in the folder it starts in (anyone who can write there could
  otherwise run code as you), not your `~/.config/psysh/config.php`, not one named by `PSYSH_CONFIG`.
- What you type is kept in PsySH's history (`~/.config/psysh`), unless that folder is inside the site's, where the
  web server could serve it: then it is kept only for the session, and the shell says so.
- WP-CLI's own rules hold: it refuses to run as root without `--allow-root`. Run it as the user the site's files
  belong to.

## What to keep in mind

PHP at this prompt is the whole site. What it changes is not rate-limited, not checked by the admin screens' rules
and not written in the change log, unless it goes through `$shop->rest()`. Orders and customers it makes are real:
they mail, invoice and count, as they would from the admin. That is the point when troubleshooting a live shop; to
try things out without it, run the shell on a local copy (`npx wp-env run cli wp orillacart shell`).

The user is the one named with WP-CLI's `--user`, or else the first user who manages the shop (a super admin on a
network). The shell raises PHP's memory limit as WordPress does for its own heavy work (`WP_MAX_MEMORY_LIMIT`,
256 MB by default): PsySH's parser and completion take more than 128 MB.
