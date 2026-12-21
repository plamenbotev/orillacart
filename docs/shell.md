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
| `$shop->rest('PUT', '/orders/1042/status', ['status' => 'completed'])` | the same for changes: the body is the parameters, as JSON |
| `$shop->run(fn() => …)` | work in one of the shop's transactions: all of it is kept, or none |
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

## What to keep in mind

PHP at this prompt is the whole site. What it changes is not rate-limited, not checked by the admin screens' rules
and not written in the change log, unless it goes through `$shop->rest()`. Orders and customers it makes are real:
they mail, invoice and count, as they would from the admin. That is the point when troubleshooting a live shop; to
try things out without it, run the shell on a local copy (`npx wp-env run cli wp orillacart shell`).

The user is the one named with WP-CLI's `--user`, or else the first user who manages the shop (a super admin on a
network). The shell raises PHP's memory limit as WordPress does for its own heavy work (`WP_MAX_MEMORY_LIMIT`,
256 MB by default): PsySH's parser and completion take more than 128 MB.
