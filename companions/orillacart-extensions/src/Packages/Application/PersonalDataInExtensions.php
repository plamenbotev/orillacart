<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Privacy\ErasesFirst;
use OrillaCart\Extension\Privacy\NotErased;
use OrillaCart\Extension\Privacy\NotExported;
use OrillaCart\Extension\Privacy\PersonalRecord;
use OrillaCart\Extension\Privacy\SwitchedOff;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What the extensions keep of a person apart from the records and fields that name them or an order of theirs, which the
 * shop's store gives out and forgets itself. Each extension forgets its own (ErasureNotices), and while one that keeps
 * something is switched off or cannot start nobody is erased.
 *
 * What this plugin writes down of the extensions' runs is in their words, and nobody can tell whom those name: so it all
 * goes, whoever is erased. The words of the run log, the recordings (kept a day), and what was kept for a while.
 */
final class PersonalDataInExtensions implements ErasesFirst
{
    /** The records one extension's `personal_data` adds to an export. */
    private const int MOST_TOLD = 200;
    private const string GIVES = 'personal_data answers a list of maps, one for each record it keeps of the person, or [] for none';

    public function __construct(
        private readonly PackageService $packages,
        private readonly ScriptRunner $runner,
        private readonly RunLog $runs,
        private readonly Recordings $recordings,
        private readonly ExtensionCache $cache,
        private readonly PackageRepository $kept,
        private readonly ErasureNotices $notices,
    ) {}

    public function id(): string
    {
        return 'extensions';
    }

    /**
     * `personal_data fn(person)`: what an extension says it keeps of the person besides what the shop finds by a
     * reference. An export is whole or it is not made: one that fails is named, and nothing it gave is left out.
     */
    public function export(string $email, ?int $customerId, array $orders): array
    {
        $this->mustAllRun();
        $told = [];
        $failed = [];
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('personal_data') as $declaration) {
                if ($declaration['handler'] === null) {
                    continue;
                }
                if (!\in_array(ErasureNotices::NEEDS, $loaded->package->granted(), true)) {
                    $failed[] = $loaded->name;
                    continue;
                }
                try {
                    foreach ($this->runner->run($loaded, $declaration['handler'], [['email' => $email, 'customer_id' => $customerId]], self::records(...)) as $record) {
                        $told[] = new PersonalRecord($loaded->name, $record);
                    }
                } catch (HandlerFailed) {
                    $failed[] = $loaded->name;
                }
            }
        }
        if ($failed !== []) {
            throw new NotExported(implode('", "', $failed));
        }

        return $told;
    }

    /** Every extension forgets first, each in a run of its own, which may ask a service elsewhere to forget too. */
    public function eraseFirst(string $email, ?int $customerId): void
    {
        if (trim($email) === '') {
            return;
        }
        $this->mustAllRun();
        $failed = $this->notices->tell($email, $customerId);
        if ($failed !== []) {
            throw new NotErased(implode('", "', $failed));
        }
    }

    public function erasePerson(string $email, ?int $customerId): void
    {
        if (trim($email) === '') {
            return;
        }
        $this->mustAllRun();
        $this->runs->forgetWords();
        $this->recordings->forgetAll();
        $this->cache->forgetAll();
    }

    /** The records that refer to the order are the shop's to forget, and an extension is told of the person. */
    public function eraseOrder(int $order, string $email): void {}

    /** @throws SwitchedOff for an extension that ran, keeps something of people by the files it ran with, and is off or cannot start */
    private function mustAllRun(): void
    {
        $running = array_map(static fn(LoadedPackage $loaded): string => $loaded->slug, $this->packages->loaded());
        $off = [];
        foreach ($this->kept->all() as $package) {
            $ran = \in_array($package->slug(), $running, true) ? null : $package->approvedSource();
            if ($ran !== null && KeptOfPeople::in($ran) !== KeptOfPeople::Nothing) {
                $off[] = $package->name();
            }
        }
        if ($off !== []) {
            throw new SwitchedOff(implode('", "', $off));
        }
    }

    /**
     * What it gave, or the extension's failure: a record left out would be missing from the export without a word.
     *
     * @return list<array<string, string>>
     */
    private static function records(mixed $answer): array
    {
        $given = Ops::plain($answer);
        if (!\is_array($given) || !array_is_list($given)) {
            throw new ScriptError(self::GIVES);
        }
        if (\count($given) > self::MOST_TOLD) {
            throw new ScriptError(\sprintf('personal_data gave %d records and an export takes %d of an extension: put what belongs together in one map', \count($given), self::MOST_TOLD));
        }
        $records = [];
        foreach ($given as $record) {
            if (!\is_array($record)) {
                throw new ScriptError(self::GIVES);
            }
            if ($record !== []) {
                $records[] = self::values($record);
            }
        }

        return $records;
    }

    /**
     * @param array<array-key, mixed> $record values by name; a script's map may have numbers for names
     *
     * @return array<string, string>
     */
    private static function values(array $record): array
    {
        $values = [];
        foreach ($record as $name => $value) {
            $values[(string) $name] = \is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value, \JSON_UNESCAPED_UNICODE);
        }

        return $values;
    }
}
