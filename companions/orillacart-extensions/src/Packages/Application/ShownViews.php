<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * How an extension's slot, page or block shows on the shop's pages (design 83): its template with what its handler
 * answered. One that names files of its own under `assets` shows in a frame, where its scripts run in a worker and
 * its styles are its own; one that names none is HTML of the page, cleaned as such.
 */
final readonly class ShownViews
{
    public function __construct(private Views $views, private ExtensionFrames $frames) {}

    /**
     * The files of its own a declaration's frame loads; none for one that shows in the page.
     *
     * @param array{props: array<string, mixed>} $declaration
     *
     * @return list<string>
     */
    public static function files(array $declaration): array
    {
        $files = $declaration['props']['assets'] ?? null;

        return \is_array($files) ? array_values(array_filter($files, \is_string(...))) : [];
    }

    /**
     * What a handler answered, as the values a template prints.
     *
     * @return array<string, mixed>
     */
    public static function data(mixed $answer): array
    {
        $data = [];
        $plain = \is_array($answer) ? Ops::plain($answer) : [];
        foreach (\is_array($plain) ? $plain : [] as $key => $value) {
            $data[(string) $key] = $value;
        }

        return $data;
    }

    /**
     * The declaration's template as its frame reads it, or as the page may hold it.
     *
     * @param array{props: array<string, mixed>} $declaration
     * @param array<string, mixed>               $data
     */
    public function html(string $extension, array $declaration, array $data): string
    {
        $template = $declaration['props']['template'] ?? null;
        $template = \is_string($template) ? $template : '';

        return self::files($declaration) === [] ? $this->views->render($extension, $template, $data) : $this->views->screen($extension, $template, $data);
    }

    /**
     * Ready to print in the page, in the shop's box.
     *
     * @param array{props: array<string, mixed>} $declaration
     * @param array<string, mixed>               $data
     */
    public function show(LoadedPackage $loaded, array $declaration, array $data): string
    {
        $html = $this->html($loaded->slug, $declaration, $data);
        $files = self::files($declaration);
        if ($files !== []) {
            $title = $declaration['props']['title'] ?? null;
            $html = $this->frames->shown($loaded->slug, $html, \is_string($title) && trim($title) !== '' ? $loaded->word($title) : $loaded->name, $loaded->name, $files, ($declaration['props']['theme'] ?? true) !== false);
        }

        return ExtensionBox::around($html, $loaded->slug);
    }
}
