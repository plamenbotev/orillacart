<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Doctrine;

use OrillaCart\Packages\Application\ExtensionTranslations;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Scripting\Application\ViewSources;

/**
 * An enabled extension's templates, from the files it runs (Package::runningFile, under templates/), and their
 * words from its translations. Only its own: a path is one ViewParser::PATH allows, checked by Views first.
 */
final readonly class PackageViewSources implements ViewSources
{
    public function __construct(private PackageRepository $packages, private ExtensionTranslations $translations) {}

    public function source(string $extension, string $path): ?string
    {
        $package = $this->packages->find($extension);

        return $package !== null && $package->state() === PackageState::Enabled ? $package->runningFile('templates/' . $path) : null;
    }

    public function word(string $extension, string $words): string
    {
        return $this->translations->word($extension, $words);
    }
}
