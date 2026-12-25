<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * An extension's screen in the admin, or its part of a page of the shop, in a frame of its own (design 83): its scripts run in a worker there, with no
 * page and no origin of the site's, and reach the page only through the bridge, whose every message the page's side
 * checks.
 */
interface ExtensionFrames
{
    /** Loads the admin's side of the frames on the screen being shown. */
    public function enqueue(): void;

    /**
     * The frame, ready to print.
     *
     * @param string       $html  the screen, as the extension's template printed it (Views::screen()): text for the frame, not cleaned for a page
     * @param string       $title what the frame is called for a screen reader
     * @param string       $name  the extension's name, which the admin puts before the screen's notices
     * @param list<string> $files the extension's files under assets/ the frame loads: its scripts and stylesheets
     */
    public function render(string $extension, string $html, string $title, string $name, array $files = []): string;

    /**
     * A frame on one of the shop's pages, ready to print: started when the shopper comes near it. Nothing on a
     * payment or an account page, where a frame could ask for what those pages ask for; on the checkout only for an
     * extension granted it, under its name (design 87); in the editor, its name in its place.
     *
     * @param string       $html  as render()'s
     * @param list<string> $files as render()'s
     * @param bool         $themed whether it looks as the page around it does: the theme's styles, colours and fonts
     */
    public function shown(string $extension, string $html, string $title, string $name, array $files, bool $themed = true): string;

    /** Where a view stands, for its preview: a page of the shop, a screen of the admin, an email. */
    public const string ON_THE_SHOP = 'shop';
    public const string IN_THE_ADMIN = 'admin';
    public const string IN_AN_EMAIL = 'email';

    /**
     * The document of a preview's frame: a view drawn from files nobody has enabled yet (FilesUnderTest), its scripts and
     * stylesheets in it, as none of them is on the web. It looks as near to where it stands as can be told without a
     * page of the shop around it.
     *
     * @param list<string>       $files  as render()'s
     * @param self::ON_THE_SHOP|self::IN_THE_ADMIN|self::IN_AN_EMAIL $place
     * @param list<string>       $embeds the other sites it may load pictures from: those a manager has granted, not those the files name
     */
    public function previewed(string $extension, string $html, array $files, string $place, bool $themed, array $embeds): string;

    /**
     * The document a frame of the admin holds: the admin's styles, the extension's stylesheets, the shop's script with the HTML and
     * the extension's scripts as data for the worker it starts, and the policy that holds it all.
     *
     * @param list<string> $files as render()'s
     */
    public function document(string $extension, string $html, array $files = []): string;
}
