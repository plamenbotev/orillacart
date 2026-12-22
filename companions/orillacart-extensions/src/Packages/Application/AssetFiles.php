<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * Where an extension's scripts, stylesheets and SVGs are served from (design 59): files the web server hands out
 * itself, under a URL that changes with the content. Only what changes what an extension serves writes them
 * (enabling, switching off, stopping, uninstalling, the plugin's own lifecycle); a page only reads them (PLAN 978).
 */
interface AssetFiles
{
    /**
     * Makes the extension's folder hold exactly these files, and nothing else: missing ones written, others
     * removed. $files is asked under the lock every change of the folder takes; null leaves the folder as it is.
     *
     * @param \Closure(): (array<string, string>|null) $files name under assets/ ("icons/star.svg") → content
     *
     * @return list<string> what could not be made right (a file or folder PHP may not change); also the folder
     *                      itself when the lock could not be had, and then nothing was changed
     */
    public function sync(string $extension, \Closure $files): array;

    /**
     * Removes the folders of extensions the shop does not have, the plugin's or the probe's files left aside.
     *
     * @param \Closure(): list<string> $extensions the extensions the shop has, asked under the lock
     *
     * @return list<string> what could not be removed
     */
    public function prune(\Closure $extensions): array;

    /**
     * Removes every extension's files and writes none until switched on again: the plugin is switched off or
     * deleted. A request still running then changes nothing (PLAN 995).
     *
     * @return list<string> what could not be removed
     */
    public function clear(): array;

    /** The URL of the file as it was written, or null when it is not there. Reads only. */
    public function url(string $extension, string $name, string $content): ?string;

    /** The URL the extension's files are served under, ending in a slash: what a frame's policy lets load (design 73). */
    public function folderUrl(string $extension): string;
}
