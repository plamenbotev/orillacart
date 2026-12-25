<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Privacy\HoldsPersonalData;
use OrillaCart\Extension\Privacy\PersonalRecord;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * What the extensions keep of a person apart from their records and fields, which the shop's store finds, gives out and
 * forgets itself, as the shop does their jobs.
 *
 * Forgotten: the runs whose message or logged lines hold their email, the recordings that do, and what was kept by a key
 * with it. The address is matched whole (HeldEmail). A run, a recording or a job that names them only by an id stays: the
 * runs for as long as the shop keeps its history, a recording a day, a job until it ran.
 */
final class PersonalDataInExtensions implements HoldsPersonalData
{
    /** The records one extension's `personal_data` adds to an export. */
    private const int MOST_TOLD = 200;

    /** @var array<string, true> The emails forgotten in this request: an erasure names the same one for every order of the person. */
    private array $forgotten = [];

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
     * `personal_data fn(person)`: what an extension says it keeps of the person, which the shop cannot find by a
     * reference or their email. One that fails adds nothing; the failure counts against the extension.
     */
    public function export(string $email, ?int $customerId, array $orders): array
    {
        $told = [];
        foreach ($this->packages->loaded() as $loaded) {
            if (!\in_array(ErasureNotices::NEEDS, $loaded->package->granted(), true)) {
                continue;
            }
            foreach ($loaded->manifest->ofKind('personal_data') as $declaration) {
                if ($declaration['handler'] === null) {
                    continue;
                }
                try {
                    $records = $this->runner->run($loaded, $declaration['handler'], [['email' => $email, 'customer_id' => $customerId]], static fn(mixed $answer): mixed => Ops::plain($answer));
                } catch (HandlerFailed) {
                    continue;
                }
                foreach (\array_slice(\is_array($records) && array_is_list($records) ? $records : [], 0, self::MOST_TOLD) as $record) {
                    if (\is_array($record) && $record !== []) {
                        $told[] = new PersonalRecord($loaded->name, self::values($record));
                    }
                }
            }
        }

        return $told;
    }

    public function erasePerson(string $email, ?int $customerId): void
    {
        $this->forget($email, $customerId);
    }

    public function eraseOrder(int $order, string $email): void
    {
        $this->forget($email, null);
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

    private function forget(string $email, ?int $customerId): void
    {
        $key = mb_strtolower(trim($email));
        if ($key === '' || isset($this->forgotten[$key])) {
            return;
        }
        $this->forgotten[$key] = true;
        $this->runs->forgetMentioning($email);
        $this->recordings->forgetMentioning($email);
        foreach ($this->kept->all() as $package) {
            $this->cache->forgetMentioning($package->slug(), $email);
        }
        // What only an extension knows of the person, and what it sent to a service outside, is its to forget (`on person_erased`).
        $this->notices->tell($email, $customerId);
    }
}
