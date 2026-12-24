<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Markup;

/**
 * HTML and SVG as the shop lets them reach a page (Registry::markup()): what is known to show something stays, anything
 * else is taken out, and what is left is written anew, balanced and with no shortcode in it. Of ids, field names and data
 * attributes only the owner's own stay: `x-<id>-…` and `data-x-<id>-…`, which nothing else on the page reads. Since
 * version 42.
 */
interface Markup
{
    /**
     * HTML from elsewhere, such as a service's answer or what a customer wrote: what a post may hold. Fields to choose or
     * type in and drawings (`<svg>`) go too.
     *
     * @param bool $part it is put into other HTML, and that is cleaned as well: a list's items may stand alone in it
     */
    public function html(string $html, bool $part = false): string;

    /**
     * HTML of the owner's own making: a `<svg>`, fields and data scripts (`<script type="application/json">`) stay too. What
     * somebody else gave goes through html() before it is put in.
     *
     * @param bool $part as for html()
     */
    public function template(string $html, bool $part = false): string;

    /**
     * What template() takes out of the HTML and why, by line, for whoever writes it. It is read as text, tag by tag: a help
     * while writing, and no answer to whether HTML is safe, which is template()'s and html()'s to make it.
     *
     * @return list<TakenOut>
     */
    public function takenOut(string $html): array;

    /**
     * The same cleaning, which keeps a link, a picture, a film or a sound only when it is of the shop's own site or of one
     * of these: what is shown to people then tells no other site who they are. takenOut() says which go. Since version 47.
     *
     * @param \Closure(): list<string> $sites the hosts somebody agreed to (`tiles.example.org`); asked only when the HTML
     *                                        names a site that is not the shop's
     */
    public function within(\Closure $sites): self;

    /** An SVG file that only draws, to serve at an address of its own. */
    public function svg(string $svg): CleanSvg;
}
