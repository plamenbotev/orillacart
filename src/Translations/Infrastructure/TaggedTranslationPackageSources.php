<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Infrastructure;

use OrillaCart\Shared\Extension\HeldWords;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Translations\Application\HeldWordPackages;
use OrillaCart\Translations\Application\TranslationPackageSource;
use OrillaCart\Translations\Application\TranslationPackageSources;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Every area's package sources, as the container found them by their tag, and what add-ons hold. */
final readonly class TaggedTranslationPackageSources implements TranslationPackageSources
{
    /**
     * @param iterable<TranslationPackageSource> $sources
     */
    public function __construct(
        #[AutowireIterator(TranslationPackageSource::TAG)]
        private iterable $sources,
        private InstalledExtensions $extensions,
    ) {}

    public function all(): array
    {
        return array_values([...$this->sources, ...array_map(static fn(HeldWords $held): HeldWordPackages => new HeldWordPackages($held->holder), $this->extensions->heldWords())]);
    }

    public function get(string $kind): ?TranslationPackageSource
    {
        foreach ($this->all() as $source) {
            if ($source->kind() === $kind) {
                return $source;
            }
        }

        return null;
    }
}
