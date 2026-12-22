<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Infrastructure;

use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Translations\Application\HeldWordType;
use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslatableTypes;
use OrillaCart\Translations\Application\WordLists;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Every area's translatable types, as the container found them by their tag, and what add-ons hold. */
final readonly class TaggedTranslatableTypes implements TranslatableTypes
{
    /**
     * @param iterable<TranslatableType> $types
     */
    public function __construct(
        #[AutowireIterator(TranslatableType::TAG)]
        private iterable $types,
        private InstalledExtensions $extensions,
    ) {}

    public function get(string $type): ?TranslatableType
    {
        foreach ($this->types as $candidate) {
            if ($candidate->type() === $type) {
                return $candidate;
            }
        }

        foreach ($this->extensions->heldWords() as $held) {
            if (WordLists::type($held->holder) === $type) {
                return new HeldWordType($held->holder);
            }
        }

        return null;
    }
}
