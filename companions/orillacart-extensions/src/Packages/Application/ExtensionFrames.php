<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

/**
 * An extension's screen in the admin, in a frame of its own (design 73): its scripts run there with an origin of
 * their own, and reach the admin only through the bridge, whose every message the admin's side checks.
 */
interface ExtensionFrames
{
    /** Loads the admin's side of the frames on the screen being shown. */
    public function enqueue(): void;

    /**
     * The frame, ready to print.
     *
     * @param string       $html  the screen, as the extension's template printed it (cleaned already)
     * @param string       $title what the frame is called for a screen reader
     * @param string       $name  the extension's name, which the admin puts before the screen's notices
     * @param list<string> $files the extension's files under assets/ the frame loads: its scripts and stylesheets
     */
    public function render(string $extension, string $html, string $title, string $name, array $files = []): string;

    /**
     * The document a frame holds: the HTML with the admin's styles, the bridge, the extension's files it names, and
     * the policy that holds it. Only the shop writes it: no extension's code is part of what is cleaned.
     *
     * @param list<string> $files as render()'s
     */
    public function document(string $extension, string $html, array $files = []): string;
}
