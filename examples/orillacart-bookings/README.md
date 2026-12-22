# Acme Bookings: a starter plugin for OrillaCart

A small plugin another company could ship: customers book an appointment with a paid order, staff see and cancel
them, and a reminder goes out the day before. It shows how the parts of the shop's public API fit together. Copy the
folder, rename `Acme\Bookings`, `acmebookings`, `acme_bookings` and `acme-bookings` to your own, and change what it does.
The reference is [Writing an add-on](../../docs/extensions.md).

| File | Shows |
| --- | --- |
| `orillacart-bookings.php` | The plugin's header, and the one action it hooks |
| `src/Plugin.php` | Everything it tells the shop of itself, in one place |
| `src/Services.php`, `config/services.php` | A container of its own, with the shop's parts in it |
| `src/Appointments.php` | The shop's store, a transaction, a job and an event of its own, kept together |
| `src/Slots.php` | A table of its own, for the one rule the store does not have: no two alike |
| `src/Routes.php` | Routes for visitors, customers and staff, and one the AI assistant may use |
| `src/Upkeep.php` | The reminder, the shop's events, and a daily clean-up |
| `src/HeldSlots.php` | What to do when a person asks to be forgotten |
| `admin/appointments.js` | A screen in the Shop menu, without a build step |

It has no page for shoppers: the routes are there for one (`GET …/times/{day}`, `POST …/appointments`), as a block or in a
theme.

## Working on it

```
composer install
wp plugin activate orillacart-bookings
```

The container is built on each request while there is no `generated/` folder, so a change shows at once.

## Releasing it

1. `composer install --no-dev --optimize-autoloader`
2. `bin/compile <folder of the OrillaCart plugin>` writes the container, so that a site builds nothing. The shop's
   folder is needed for its public classes only.
3. Rename the libraries you ship (Symfony here) under a namespace of your own, with a tool such as
   [PHP-Scoper](https://github.com/humbug/php-scoper): two plugins that ship one library in two versions break each other.
   Leave `OrillaCart\Extension` as it is.

Small plugins need none of this: without a container, `new` in `Plugin::register()` does.
