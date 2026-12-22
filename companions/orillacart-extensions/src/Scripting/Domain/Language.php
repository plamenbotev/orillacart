<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Domain;

/**
 * The version of the script language. It is frozen: a script written for a version reads the same, means the same
 * and is given the same on every later one. The language changes only by adding: a function of the shop, an
 * optional argument or a key of a map it takes, a filter, a test, a declaration, an option or a function of one,
 * an event, a slot, a permission, a higher limit. What goes or changes (a function, what it needs, a keyword, a
 * lower limit, a function a declaration cannot do without) breaks scripts and is not done.
 *
 * tests/Fixtures/Scripting/language.txt keeps what a script can use, a line each; `bin/script-docs` writes it,
 * refuses a line that goes or changes, and asks for a higher VERSION, with a line here on what it adds, for
 * anything new. An extension says the version it was written for (`extension "id" { language: 1 }`); a shop that
 * reads an older one refuses it and says so.
 */
final class Language
{
    /**
     * 1: the language as frozen on 2026-12-13 (PLAN 883): maps that stay maps, texts that are no numbers, money in
     * its currency, flags that are true or false, searches that answer { products, next }, { customers, next } or { orders, next }.
     * 2: what only an extension knows of a person, under a privacy request (PLAN 899): `on person_erased` tells
     * it they were erased, `personal_data fn(person)` asks it what it keeps of them for the export.
     * 3: orders that AI agents prepared (PLAN 693): `on agent_checkout_completed` when a buyer places one, and the
     * order map's `source`.
     * 4: staff rights (PLAN 1050): `right:` on a route, an admin_page and an assistant_tool names the right its
     * caller needs, and the request's `user.rights` lists the rights the caller holds.
     * 5: the categories and attribute sets a page at a time (PLAN 1187): `shop.categories.list({ limit, page })`
     * answers { categories, next }, `shop.attributes.sets({ limit, page })` { sets, next }; without a map, all of
     * them as before.
     */
    public const int VERSION = 5;
}
