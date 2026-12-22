<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Packages\Application\ErasureNotices;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\ScriptRunner;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Records\Application\NamesOwners;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Shared\Privacy\PersonalRows;

/**
 * What only an extension knows it keeps of a person, in the personal data export; and the extensions' names, for what
 * their records keep, which the store exports and erases itself (Records\Infrastructure\Privacy\RecordsOfPeople).
 */
final readonly class ExtensionPersonalData implements PersonalDataSource, NamesOwners
{
    /** The records one extension's `personal_data` adds to an export. */
    private const int MOST_TOLD = 200;

    public function __construct(
        private PackageService $packages,
        private ScriptRunner $runner,
    ) {}

    /**
     * `personal_data fn(person)`: what an extension says it keeps of the person, which the shop cannot find by a
     * reference or their email. One that fails adds nothing; the failure counts against the extension.
     *
     * @return list<array{group: string, label: string, id: string, data: list<array{name: string, value: string}>}>
     */
    public function personalData(string $email, ?int $customerId): array
    {
        $items = [];
        foreach ($this->packages->loaded() as $loaded) {
            $slug = $loaded->slug;
            if (!\in_array(ErasureNotices::NEEDS, $loaded->package->granted(), true)) {
                continue;
            }
            foreach ($loaded->manifest->ofKind('personal_data') as $declaration) {
                if ($declaration['handler'] === null) {
                    continue;
                }
                try {
                    $records = Ops::plain($this->runner->run($loaded, $declaration['handler'], [['email' => $email, 'customer_id' => $customerId]]));
                } catch (HandlerFailed) {
                    continue;
                }
                foreach (\array_slice(\is_array($records) && array_is_list($records) ? $records : [], 0, self::MOST_TOLD) as $at => $record) {
                    if (\is_array($record) && $record !== []) {
                        $items[] = ['group' => 'orillacart-extension-' . $slug, 'label' => $loaded->name, 'id' => \sprintf('orillacart-extension-%s-told-%d', $slug, $at), 'data' => PersonalRows::of($record)];
                    }
                }
            }
        }

        return $items;
    }

    public function names(): array
    {
        $names = [];
        foreach ($this->packages->all() as $package) {
            $names[RecordOwner::script($package->id)->key()] = $package->name;
        }

        return $names;
    }
}
