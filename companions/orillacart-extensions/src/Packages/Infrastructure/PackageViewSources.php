<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure;

use OrillaCartExtensions\Packages\Application\ExtensionTranslations;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\ViewSources;

/**
 * An enabled extension's templates, from the files it runs (Package::runningFile, under templates/), or those of the
 * files its tests run over; and their words from its translations. Only its own: a path is one ViewParser::PATH allows, checked by Views first.
 */
final readonly class PackageViewSources implements ViewSources
{
    public function __construct(private PackageRepository $packages, private ExtensionTranslations $translations, private FilesUnderTest $tested) {}

    public function source(string $extension, string $path): ?string
    {
        if ($this->tested->has($extension)) {
            return $this->tested->file($extension, 'templates/' . $path);
        }
        $package = $this->packages->find($extension);

        return $package !== null && $package->state() === PackageState::Enabled ? $package->runningFile('templates/' . $path) : null;
    }

    public function word(string $extension, string $words): string
    {
        return $this->translations->word($extension, $words);
    }
}
