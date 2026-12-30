<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/** What the shop's settings and this request say of money and language (Registry::shop()). Since version 42. */
interface Shop
{
    /** The shop's own currency, which its prices are kept in: "EUR". */
    public function currency(): string;

    /**
     * The decimals the shop prices and charges in: in its own currency, or in another.
     *
     * @throws \InvalidArgumentException for a text that is no currency code
     */
    public function decimals(?string $currency = null): int;

    /** The currency this request's shopper sees and pays: the one they chose of those the shop offers, or the shop's own. */
    public function shopperCurrency(): string;

    /** The language this request shows, WPML's and Polylang's included, as a WordPress locale: "de_DE". */
    public function language(): string;

    /**
     * Does the work with the shop's words, and those of your own (Translation\Words), in another language, such as that
     * of who an email goes to; then the language is what it was, also when the work throws. A language the site has no
     * translations of shows the words as written. Since version 61.
     *
     * @template T
     *
     * @param string       $language a WordPress locale, as "de_DE"
     * @param \Closure(): T $work
     *
     * @return T
     *
     * @throws \InvalidArgumentException for a text that is no locale
     */
    public function inLanguage(string $language, \Closure $work): mixed;

    /**
     * An amount written as the shop writes prices, as plain text: escape it in HTML. It is never converted.
     *
     * @param string      $amount   "12.50", as every amount of this API
     * @param string|null $currency what it is in; null for the shop's own
     *
     * @throws \InvalidArgumentException for a text that is no amount or no currency code
     */
    public function money(string $amount, ?string $currency = null): string;

    /** For how many days the owner keeps history: forget your own logs of what happened after as many. */
    public function historyDays(): int;

    /**
     * Another text each time a product or category shoppers find has changed: put it in the key of what you keep in a
     * cache about products. Compare it only with itself.
     */
    public function catalogVersion(): string;

    /**
     * Whether this request came with an API key that may only read: change nothing in it, whatever it asks. A route is told
     * the same (Rest\Request::$readOnly); this is for work reached another way, such as by a tool of the assistant.
     */
    public function isReadOnly(): bool;

    /**
     * Whether this request came with an API key or an app's token, an assistant's among them, and not from a person logged
     * in: what it does nobody looked at yet, unless it is among what the owner is asked. Since version 53.
     */
    public function isByKey(): bool;
}
