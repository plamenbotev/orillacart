<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Dto;

use OrillaCart\Packages\Application\ExtensionTranslations;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Scripting\Application\CompiledScript;

/**
 * An enabled extension ready to run: its id, name and state as the list of extensions has them, its compiled
 * class, the manifest read from it, and its words in the language shown (design 57), for what its declarations
 * say to people. Its row is read when `package` is first asked for (PLAN 1027): registering what an extension
 * declares needs none of it, running it does.
 */
final class LoadedPackage
{
    private ?Package $found = null;

    /** The extension's row, read on first use. */
    public Package $package {
        get => $this->found ??= ($this->find)();
    }

    /**
     * @param class-string<CompiledScript> $className
     * @param \Closure(): Package          $find      reads the row
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly PackageState $state,
        public readonly string $className,
        public readonly PackageManifest $manifest,
        private readonly \Closure $find,
        public readonly ?ExtensionTranslations $translations = null,
    ) {}

    /**
     * Of a row already read.
     *
     * @param class-string<CompiledScript> $className
     */
    public static function of(Package $package, string $className, PackageManifest $manifest, ?ExtensionTranslations $translations = null): self
    {
        return new self($package->slug(), $package->name(), $package->state(), $className, $manifest, static fn(): Package => $package, $translations);
    }

    /** One of the words its declarations hold, in the language shown; the words as written without translations. */
    public function word(string $text): string
    {
        return $this->translations?->word($this->slug, $text) ?? $text;
    }
}
