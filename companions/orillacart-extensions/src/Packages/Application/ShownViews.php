<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Markup\Markup;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\ShownFrame;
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
     * What a slot's handler and its template are given.
     *
     * @param list<mixed> $arguments what the shop hands the slot
     *
     * @return array<string, mixed>
     */
    public static function slot(string $name, array $arguments): array
    {
        return ['slot' => $name, 'arguments' => Ops::plain(array_map(static fn(mixed $argument): mixed => \is_object($argument) ? Values::record($argument) : $argument, $arguments))];
    }

    /**
     * What a block's render answered: the data of its template, or HTML of its own.
     *
     * @param array{props: array<string, mixed>} $declaration
     *
     * @return array<string, mixed>|string
     */
    public static function answered(array $declaration, mixed $answer): array|string
    {
        return isset($declaration['props']['template']) ? self::data($answer) : Values::text($answer);
    }

    /**
     * What a block's render answered, as HTML: the data of its template, or HTML of its own, which is cleaned.
     *
     * @param array{props: array<string, mixed>} $declaration
     * @param array<string, mixed>|string        $answer      as answered() reads it
     */
    public function block(string $extension, array $declaration, array|string $answer, Markup $markup): string
    {
        if (self::files($declaration) !== []) {
            return $this->html($extension, $declaration, \is_array($answer) ? $answer : []);
        }

        return $markup->html($this->written($extension, $declaration, $answer));
    }

    /**
     * What a block's render answered, as the HTML the extension wrote, not yet cleaned: its template with the data, or
     * the answer itself.
     *
     * @param array{props: array<string, mixed>} $declaration
     * @param array<string, mixed>|string        $answer      as answered() reads it
     */
    public function written(string $extension, array $declaration, array|string $answer): string
    {
        return \is_array($answer) ? $this->html($extension, $declaration, $answer) : $answer;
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
            $height = $declaration['props']['height'] ?? null;
            $meanwhile = $declaration['props']['meanwhile'] ?? null;
            $html = $this->frames->shown($loaded->slug, new ShownFrame(
                $html,
                \is_string($title) && trim($title) !== '' ? $loaded->word($title) : $loaded->name,
                $loaded->name,
                $files,
                ($declaration['props']['theme'] ?? true) !== false,
                \is_int($height) ? $height : null,
                \is_string($meanwhile) ? $this->views->render($loaded->slug, $meanwhile, $data) : '',
            ));
        }

        return ExtensionBox::around($html, $loaded->slug);
    }
}
