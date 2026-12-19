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
     * @param string|null $overrides the shop's template this file overrides, when it does
     * @param bool        $stale     whether a release changed that template since this override was saved
     */
    public function __construct(
        public string $path,
        public ?string $content,
        public string $updatedAt,
        public ?string $overrides = null,
        public bool $stale = false,
    ) {}

    /**
     * @param string|null $currentHash the hash of the shop's template the file overrides, as it is now
     */
    public static function fromFile(PackageFile $file, ?string $currentHash = null, bool $withContent = true): self
    {
        $overrides = $file->overrides();

        return new self($file->path(), $withContent ? $file->content() : null, $file->updatedAt()->format(\DATE_ATOM), $overrides, $overrides !== null && $currentHash !== null && $currentHash !== $file->originalHash());
    }
}
