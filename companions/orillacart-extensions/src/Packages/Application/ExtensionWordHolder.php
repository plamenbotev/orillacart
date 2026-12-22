<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Extension\Translation\Word;
use OrillaCart\Extension\Translation\WordList;
use OrillaCart\Extension\Translation\Words;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Extension\Registrant;

/**
 * The extensions as things whose words the owner translates (design 57): given to the shop, which keeps the
 * translations and tells the site's translation service. Registered before the extensions themselves, whose names and
 * labels are read translated as they register (config/services.php).
 */
final class ExtensionWordHolder implements HoldsWords, Registrant
{
    private ?Words $kept = null;
    /** @var array<string, int> the extensions' ids by slug, once a request */
    private array $ids = [];

    public function __construct(
        private readonly PackageRepository $packages,
        private readonly ExtensionWords $words,
        private readonly InstalledExtensions $shop,
    ) {}

    public function register(Registry $registry): void
    {
        $this->kept = $registry->words($this, ownScreen: true);
    }

    /** The translations the shop keeps. */
    public function kept(): Words
    {
        if ($this->kept === null) {
            // Asking for one thing registered has the shop read them all.
            $this->shop->heldWords();
        }

        return $this->kept ?? throw new \LogicException('The extensions\' words are asked for before the shop knows of them.');
    }

    /** The extension's id, which its translations are kept under; 0 for one there is not. */
    public function idOf(string $slug): int
    {
        $id = $this->ids[$slug] ?? $this->packages->find($slug)?->id() ?? 0;
        if ($id !== 0) {
            $this->ids[$slug] = $id;
        }

        return $id;
    }

    /** The extension goes, and its translations with it. */
    public function forget(Package $package): void
    {
        unset($this->ids[$package->slug()]);
        $this->kept()->forget($package->id());
    }

    public function name(): string
    {
        return 'extension';
    }

    public function label(): string
    {
        return 'OrillaCart extension';
    }

    public function words(int $id): ?WordList
    {
        $package = array_find($this->packages->all(), static fn(Package $package): bool => $package->id() === $id);
        if ($package === null) {
            return null;
        }
        $words = [];
        foreach ($this->words->of($package) as $word) {
            $words[] = new Word($word->key(), $word->text, $word->where[0] ?? $word->text, $word->plural);
        }

        return new WordList($package->name(), ...$words);
    }

    public function ids(int $after, int $limit): array
    {
        $ids = array_filter(array_map(static fn(Package $package): int => $package->id(), $this->packages->all()), static fn(int $id): bool => $id > $after);
        sort($ids);

        return \array_slice($ids, 0, $limit);
    }
}
