<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Storefront;

/**
 * The page of the site this request shows (Registry::page()). WordPress knows it once its "wp" action ran: ask in
 * wp_enqueue_scripts, a block or a slot, not when the plugin loads. Since version 42.
 */
interface Page
{
    /** The handle of the storefront's script and its stylesheet: name it among the dependencies of your own. */
    public const string SCRIPT = 'orillacart-storefront';

    /** The product whose page it is, the original where the page is a translation; null on any other page. */
    public function product(): ?int;

    /** The product category whose page it is; null on any other page. */
    public function category(): ?int;

    /**
     * Whether the page may ask for or show what is private: the checkout, the account, an order's receipt, a
     * withdrawal. A safeguard for what must not run there, such as others' scripts or a full-page cache: it is also
     * true when the shop cannot tell, as before WordPress knows the page, in the admin and in the REST API.
     */
    public function isPrivate(): bool;

    /**
     * Whether it is the page that takes an order from the shopper's cart, and nothing else that is private: not a
     * receipt, nor an order paid later. Since version 45.
     */
    public function isCheckout(): bool;
}
