<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Packages\Application\ExtensionAssets;
use OrillaCart\Packages\Application\ExtensionTranslations;
use Twig\Loader\LoaderInterface;

/** The scripted extensions' templates in the storefront's Twig (design 56), with their words (57) and files (59). */
final readonly class ExtensionTemplates implements SandboxedTemplates
{
    public function __construct(
        private PackageTemplateLoader $loader,
        private ?ExtensionTranslations $words = null,
        private ?ExtensionAssets $assets = null,
    ) {}

    public function loader(): LoaderInterface
    {
        return $this->loader;
    }

    public function extensions(): array
    {
        $extensions = [];
        if ($this->words !== null) {
            // Their __() calls read the extension's words first.
            $extensions[] = new ExtensionWordsExtension($this->words);
        }
        if ($this->assets !== null) {
            // Their asset() calls print the extension's scripts and stylesheets, served.
            $extensions[] = new ExtensionAssetsExtension($this->assets);
        }

        return $extensions;
    }
}
