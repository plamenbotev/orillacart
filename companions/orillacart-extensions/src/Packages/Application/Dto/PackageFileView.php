<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Dto;

use OrillaCart\Packages\Domain\PackageFile;
use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PackageFileView
{
    /**
     * @param string|null $content   null in an answer that leaves it out (a save answers with the file it saved
     *                               only): as it was when last read
     */
    public function __construct(
        public string $path,
        public ?string $content,
        public string $updatedAt,
    ) {}

    public static function fromFile(PackageFile $file, bool $withContent = true): self
    {
        return new self($file->path(), $withContent ? $file->content() : null, $file->updatedAt()->format(\DATE_ATOM));
    }
}
