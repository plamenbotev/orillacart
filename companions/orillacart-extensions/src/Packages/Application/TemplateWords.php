<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * An extension's templates read as the shop renders them (design 83): the words they write for translation
 * (`{{ "Add to cart" }}`, design 57), and what stops one reading.
 */
interface TemplateWords
{
    /**
     * The words of a template, by the line they are on; none for a template that does not read.
     *
     * @return list<array{text: string, plural: ?string, context: string, line: int}>
     */
    public function of(string $path, string $source): array;

    /**
     * Why the template does not read, and on which line; null when it does.
     *
     * @return array{line: int, message: string}|null
     */
    public function problem(string $extension, string $path, string $source): ?array;

    /**
     * What the template's own text would run in the browser (design 73): an inline script, an `on…` attribute, a
     * `javascript:` address, and any element or attribute an extension's HTML may not hold, with the line of each.
     * What it prints is cleaned of these anyway; this says so first. `$extension` is whose template it is; a `$screen`'s shows in a
     * frame (design 83), where a form, a canvas or an id of any name may be: only what runs nowhere is said of it.
     *
     * @param list<string> $sites the other sites the extension's files name, which its links and pictures may be of
     *
     * @return list<array{line: int, message: string}>
     */
    public function code(string $path, string $source, string $extension, bool $screen = false, array $sites = []): array;
}
