<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** What of an extension's a frame on one of the shop's pages shows, and what stands there until it does. */
final readonly class ShownFrame
{
    /**
     * @param string       $html      the screen, as the extension's template printed it for a frame: not cleaned for a page
     * @param string       $title     what the frame is called for a screen reader
     * @param string       $name      the extension's name
     * @param list<string> $files     the extension's files under assets/ the frame loads
     * @param bool         $themed    whether it looks as the page around it does: the theme's styles, colours and fonts
     * @param ?int         $height    the pixels it takes before it says how tall it is
     * @param string       $meanwhile HTML of the page, cleaned, that stands in its place until its scripts ran
     */
    public function __construct(
        public string $html,
        public string $title,
        public string $name,
        public array $files,
        public bool $themed = true,
        public ?int $height = null,
        public string $meanwhile = '',
    ) {}
}
