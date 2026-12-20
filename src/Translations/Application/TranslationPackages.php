<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\Dto\SyncStep;
use OrillaCart\Translations\Application\Dto\TranslationPackage;
use OrillaCart\Translations\Domain\TranslationRuleViolation;

/**
 * The shop's objects in the site's translation service, such as WPML's translation management (design 51): each
 * object's words as a package, registered when the object is saved and removed with it; what translators finish
 * comes back into the translations table, which stays the truth the shop reads. The service's word is taken only
 * when it changed since the service last gave it, so a translation fixed in the shop's own screens stays until
 * the service's translators change theirs.
 *
 * What the shop keeps of an exchange (the service's copies, the words taken back) is written in a transaction of
 * its own, after the service answered: never with the service asked inside one (PLAN 1190).
 */
final readonly class TranslationPackages
{
    /** Up to this many strings are sent as the object is saved; more go to the service in the background. */
    public const int SENT_NOW = 10;
    /** Objects registered or pulled in one background job: a page each, so a job ends well within its lock. */
    public const int PAGE = 100;

    public function __construct(
        private TranslationPackageSources $sources,
        private TranslationService $service,
        private ContentTranslations $translations,
        private Transactions $transactions,
        private ?Jobs $jobs = null,
    ) {}

    public function active(): bool
    {
        return $this->service->active();
    }

    /** The object was saved: its package gets its words as they are now. */
    public function changed(string $kind, int $id): void
    {
        $source = $this->sources->get($kind);
        if ($source === null || !$this->service->active()) {
            return;
        }
        $package = $source->package($id);
        if ($package === null || $package->strings === []) {
            $this->service->remove($kind, $id, $source->title());

            return;
        }
        $this->service->register($package, $source->title());
        // A package of many strings (a product with its attributes' options) is a query per string at the service:
        // more than a save should wait for.
        if ($this->jobs !== null && \count($package->strings) > self::SENT_NOW) {
            $this->jobs->push(SyncTranslationPackages::TYPE, ['kind' => $kind, 'id' => $id], SyncTranslationPackages::sendKey($kind, $id));

            return;
        }
        $this->send($package, $source);
    }

    /** The object's translations to the service, in the background (SyncTranslationPackages). */
    public function sendChanged(string $kind, int $id): void
    {
        $source = $this->sources->get($kind);
        $package = $source === null || !$this->service->active() ? null : $source->package($id);
        if ($source !== null && $package !== null && $package->strings !== []) {
            $this->send($package, $source);
        }
    }

    /**
     * Gives the service the translations the shop's screens changed: a word the shop has that differs from what
     * the service last gave, where the service's own has not changed since. One its translators changed since
     * is theirs, taken at the next pull, never overwritten. The shop's words and the service's copies are read
     * once per type, not once per string.
     */
    private function send(TranslationPackage $package, TranslationPackageSource $source): void
    {
        $kindTitle = $source->title();
        $theirs = $this->service->translated($package, $kindTitle);
        $kept = $source instanceof KeepsItsTranslations ? $source->translationsOf($package) : null;
        $idsByType = [];
        foreach ($package->strings as $string) {
            $idsByType[$string->type][] = $string->id;
        }
        $oursByType = [];
        $copiesByType = [];
        foreach ($idsByType as $type => $ids) {
            $oursByType[$type] = $kept === null ? $this->translations->of($type, array_values(array_unique($ids))) : [];
            $copiesByType[$type] = $this->translations->serviceCopiesOf($type, $ids);
        }
        foreach ($package->strings as $string) {
            $ours = $kept === null ? ($oursByType[$string->type][$string->id][$string->field] ?? []) : ($kept[$string->key()] ?? []);
            $copies = $copiesByType[$string->type][$string->id][$string->field] ?? [];
            $sent = [];
            foreach ($ours as $locale => $value) {
                $their = $theirs[$string->key()][$locale] ?? null;
                $copy = $copies[$locale] ?? null;
                if ($value === $their || ($their !== null && $their !== $copy)) {
                    continue;
                }
                $this->service->translate($package, $string, $locale, $value, $kindTitle);
                $sent[$locale] = $value;
            }
            if ($sent !== []) {
                $this->transactions->run(fn() => $this->translations->keepServiceCopies($string->type, $string->id, [$string->field => $sent]));
            }
        }
    }

    public function removed(string $kind, int $id): void
    {
        $source = $this->sources->get($kind);
        if ($source !== null && $this->service->active()) {
            $this->service->remove($kind, $id, $source->title());
        }
    }

    /**
     * Registers every object of every kind, as when the service was added to a shop that has them: page after page,
     * as the command line runs it. The background job does a page at a time (registerPage()).
     *
     * @return int how many packages
     */
    public function registerAll(): int
    {
        $count = 0;
        $step = new SyncStep(0, 0);
        do {
            $step = $this->registerPage($step->nextKind, $step->nextAfter);
            $count += $step->changed;
        } while (!$step->done());

        return $count;
    }

    /**
     * Registers one page of objects: of the kind (the first when null), after the cursor (PLAN 1098). A whole
     * catalogue in one job outlived its lock and started over each time.
     */
    public function registerPage(?string $kind, int $after): SyncStep
    {
        return $this->step($kind, $after, function (TranslationPackageSource $source, int $id): array {
            $package = $source->package($id);
            if ($package === null || $package->strings === []) {
                return [0, 0];
            }
            $this->service->register($package, $source->title());

            return [1, 0];
        });
    }

    /**
     * Takes what the service's translators finished into the translations table, for every object, page after
     * page as the command line runs it; the background job does a page at a time (pullPage()). A translation the
     * shop would refuse (too long, a language the site does not offer) is left out, with the rest of the object's.
     *
     * @return array{int, int} the objects whose translations changed, and those refused
     */
    public function pull(): array
    {
        $changed = 0;
        $refused = 0;
        $step = new SyncStep(0, 0);
        do {
            $step = $this->pullPage($step->nextKind, $step->nextAfter);
            $changed += $step->changed;
            $refused += $step->refused;
        } while (!$step->done());

        return [$changed, $refused];
    }

    /** Takes back one page of objects' translations: of the kind (the first when null), after the cursor. */
    public function pullPage(?string $kind, int $after): SyncStep
    {
        return $this->step($kind, $after, $this->pullObject(...));
    }

    /**
     * Takes back one object's translations: what the service finished for its package alone (WPML's finished job).
     *
     * @return array{int, int} the objects (or kept words) whose translations changed, and those refused
     */
    public function pullOne(string $kind, int $id): array
    {
        $source = $this->sources->get($kind);

        return $source === null || !$this->service->active() ? [0, 0] : $this->pullObject($source, $id);
    }

    /**
     * One page of a kind's objects, each done by $each; the next step is the kind's next page, or the next kind's
     * first.
     *
     * @param \Closure(TranslationPackageSource, int): array{int, int} $each what it changed and refused of the object
     */
    private function step(?string $kind, int $after, \Closure $each): SyncStep
    {
        if (!$this->service->active()) {
            return new SyncStep(0, 0);
        }
        $sources = $this->sources->all();
        $index = 0;
        if ($kind !== null) {
            $index = array_find_key($sources, static fn(TranslationPackageSource $source): bool => $source->kind() === $kind);
            if (!\is_int($index)) {
                return new SyncStep(0, 0);
            }
        }
        $source = $sources[$index] ?? null;
        if ($source === null) {
            return new SyncStep(0, 0);
        }
        [$ids, $next] = self::page($source, $after);
        $changed = 0;
        $refused = 0;
        foreach ($ids as $id) {
            [$took, $refusedHere] = $each($source, $id);
            $changed += $took;
            $refused += $refusedHere;
        }
        if ($next !== null) {
            return new SyncStep($changed, $refused, $source->kind(), $next);
        }

        return new SyncStep($changed, $refused, ($sources[$index + 1] ?? null)?->kind());
    }

    /**
     * A page of the source's ids after the cursor, and the cursor of the next page; null when it was the last. A
     * source that pages its ids goes on after the last id done; another, which has few, after as many as were done.
     *
     * @return array{list<int>, ?int}
     */
    private static function page(TranslationPackageSource $source, int $after): array
    {
        if ($source instanceof PagesItsIds) {
            $ids = $source->idsAfter($after, self::PAGE);

            return [$ids, \count($ids) === self::PAGE ? $ids[self::PAGE - 1] : null];
        }
        $ids = [];
        $at = 0;
        foreach ($source->ids() as $id) {
            if ($at++ < $after) {
                continue;
            }
            if (\count($ids) === self::PAGE) {
                return [$ids, $after + self::PAGE];
            }
            $ids[] = $id;
        }

        return [$ids, null];
    }

    /**
     * @return array{int, int} the objects (or kept words) whose translations changed, and those refused
     */
    private function pullObject(TranslationPackageSource $source, int $id): array
    {
        $package = $source->package($id);
        if ($package === null || $package->strings === []) {
            return [0, 0];
        }
        $found = $this->service->translated($package, $source->title());
        if ($source instanceof KeepsItsTranslations) {
            return $this->keep($source, $package, $found);
        }
        // By type, id, field and locale: an attribute set's package has its options' words too.
        $objects = [];
        foreach ($package->strings as $string) {
            if (isset($found[$string->key()])) {
                $objects[$string->type][$string->id][$string->field] = $found[$string->key()];
            }
        }
        $changed = 0;
        $refused = 0;
        foreach ($objects as $type => $byId) {
            foreach ($byId as $objectId => $fields) {
                $outcome = $this->take($type, $objectId, $fields);
                $changed += (int) ($outcome === true);
                $refused += (int) ($outcome === null);
            }
        }

        return [$changed, $refused];
    }

    /**
     * The service's words a source keeps itself, those changed since the service last gave them.
     *
     * @param array<string, array<string, string>> $found by key and locale
     *
     * @return array{int, int} the words taken, and those the shop refused
     */
    private function keep(KeepsItsTranslations $source, TranslationPackage $package, array $found): array
    {
        $took = 0;
        $refused = 0;
        foreach ($package->strings as $string) {
            $copies = $this->translations->serviceCopies($string->type, $string->id)[$string->field] ?? [];
            foreach ($found[$string->key()] ?? [] as $locale => $value) {
                if (($copies[$locale] ?? null) === $value) {
                    continue;
                }
                $kept = $this->transactions->run(function () use ($source, $package, $string, $locale, $value): bool {
                    if (!$source->keep($package, $string, $locale, $value)) {
                        return false;
                    }
                    $this->translations->keepServiceCopies($string->type, $string->id, [$string->field => [$locale => $value]]);

                    return true;
                });
                if (!$kept) {
                    ++$refused;
                    continue;
                }
                ++$took;
            }
        }

        return [$took, $refused];
    }

    /**
     * @param array<string, array<string, string>> $fields by field and locale, from the service
     *
     * @return bool|null whether the object's translations changed; null when the shop refused them
     */
    private function take(string $type, int $id, array $fields): ?bool
    {
        return $this->transactions->run(fn(): ?bool => $this->taken($type, $id, $fields));
    }

    /**
     * @param array<string, array<string, string>> $fields by field and locale, from the service
     *
     * @return bool|null whether the object's translations changed; null when the shop refused them
     */
    private function taken(string $type, int $id, array $fields): ?bool
    {
        // Only what the service changed since it last gave it: the rest may have been fixed in the shop since.
        $copies = $this->translations->serviceCopies($type, $id);
        $given = [];
        foreach ($fields as $field => $locales) {
            foreach ($locales as $locale => $value) {
                if (($copies[$field][$locale] ?? null) !== $value) {
                    $given[$field][$locale] = $value;
                }
            }
        }
        $existing = $this->translations->of($type, [$id])[$id] ?? [];
        $merged = [];
        foreach ($given as $field => $locales) {
            $now = [...($existing[$field] ?? []), ...$locales];
            ksort($now);
            $before = $existing[$field] ?? [];
            ksort($before);
            if ($now !== $before) {
                $merged[$field] = $now;
            }
        }
        if ($merged !== []) {
            try {
                $this->translations->write($type, $id, $this->translations->check($type, $merged));
            } catch (TranslationRuleViolation) {
                return null;
            }
        }
        if ($given !== []) {
            $this->translations->keepServiceCopies($type, $id, $given);
        }

        return $merged !== [];
    }
}
