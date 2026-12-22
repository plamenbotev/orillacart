<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Application\Plugin\PluginStore;
use OrillaCart\Records\Application\Plugin\PluginValues;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Log\LoggerInterface;

/** The add-ons' part of the store: a store for each, and the fields they and their parts declare, for the shop to show and save. */
final readonly class PluginStores
{
    /** A moment as the screen's control sends one, or with its own zone. */
    private const string MOMENT = '/\A(\d{4}-\d{2}-\d{2})[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})?\z/';

    public function __construct(
        private InstalledExtensions $extensions,
        private ObjectStore $store,
        private RecordFieldWriting $writing,
        private Accounts $accounts,
        private Transactions $transactions,
        private ShopCalendar $calendar,
        private Currencies $currencies,
        private LoggerInterface $logger,
    ) {}

    /** @throws \LogicException for a mistake in the declaration */
    public function open(StoreDeclaration $declaration): Store
    {
        // A default that its field does not take is told of now, not when a person opens a record.
        array_map(self::spec(...), $declaration->fields);

        return new PluginStore(RecordOwner::plugin($declaration->name), new StorePart($declaration->name, $declaration->title, $declaration->fields, $declaration->objects), $this->store, $this->writing, $this->accounts, $this->transactions);
    }

    /** @return array<string, string> what people call each add-on and part that may keep records, by RecordOwner::key() */
    public function names(): array
    {
        $names = [];
        foreach ($this->extensions->stores() as $declaration) {
            $names[RecordOwner::plugin($declaration->name)->key()] = $declaration->title;
            foreach ($declaration->parts?->titles() ?? [] as $part => $title) {
                $names[RecordOwner::plugin($declaration->name, (string) $part)->key()] = $title;
            }
        }

        return $names;
    }

    /**
     * The fields declared on one of the shop's kinds. A part whose declaration has a mistake is left out, and logged.
     *
     * @param string $kind product, order or customer
     *
     * @return list<FieldSection> one per add-on, and per part of one, that declares any
     */
    public function sections(string $kind): array
    {
        $sections = [];
        foreach ($this->extensions->stores() as $declaration) {
            $sections[] = self::section(RecordOwner::plugin($declaration->name), $declaration->title, $declaration->fields, $kind);
            foreach ($declaration->parts?->parts() ?? [] as $part) {
                try {
                    $sections[] = self::section(RecordOwner::plugin($declaration->name, $part->name), $part->title, $part->fields, $kind);
                } catch (\LogicException $e) {
                    $this->logger->error('The fields of "{part}" are left out: {message}', ['part' => $part->name, 'message' => $e->getMessage(), 'exception' => $e]);
                }
            }
        }

        return array_values(array_filter($sections));
    }

    /** @param list<RecordField> $declared */
    private static function section(RecordOwner $owner, string $title, array $declared, string $kind): ?FieldSection
    {
        $fields = array_values(array_filter($declared, static fn(RecordField $field): bool => $field->on->value === $kind));

        return $fields === [] ? null : new FieldSection($owner, $title, array_map(self::spec(...), $fields));
    }

    /**
     * A value sent by the record's screen, as the store keeps it.
     *
     * @throws RecordRefused for a value the field does not take
     */
    public function checked(FieldSpec $field, mixed $value): mixed
    {
        $declared = $field->declared();
        try {
            $value = match (true) {
                $declared->check !== null => ($declared->check)($value),
                $value === null => null,
                $declared->kind === Kind::Date => $this->moment($field, $value),
                // What staff type is in the shop's currency.
                $declared->kind === Kind::Money && \is_string($value) => ['amount' => $value, 'currency' => $this->currencies->codes()[0]],
                default => $value,
            };

            return PluginValues::kept($field->label, $declared->kind, $declared->of, $value, $declared->longest);
        } catch (RecordRefused $e) {
            throw new RecordRefused($e->text, 'orillacart_invalid_extension_field', $e);
        } catch (\InvalidArgumentException $e) {
            throw new RecordRefused($e->getMessage(), 'orillacart_invalid_extension_field', $e);
        }
    }

    /** @throws \LogicException for a default that is not one of the field's values */
    private static function spec(RecordField $field): FieldSpec
    {
        try {
            $default = PluginValues::kept($field->name, $field->kind, $field->of, $field->default, $field->longest);
        } catch (RecordRefused $e) {
            throw new \LogicException(\sprintf('The default of the field "%s": %s', $field->name, $e->getMessage()), 0, $e);
        }

        return new FieldSpec($field, PluginValues::kind($field->kind), $default);
    }

    /** A moment from the record's screen: the shop's time, unless it names its own zone. */
    private function moment(FieldSpec $field, mixed $value): \DateTimeImmutable
    {
        $refused = new RecordRefused('The field "%s" takes a date and a time.', 'orillacart_invalid_extension_field', values: [$field->label]);
        if (!\is_string($value) || preg_match(self::MOMENT, $value, $parts) !== 1) {
            throw $refused;
        }
        try {
            $day = ShopTime::day($parts[1], new \DateTimeZone('UTC'));
            $moment = ShopTime::moment($value, $this->calendar->timezone());
        } catch (\Exception) {
            throw $refused;
        }

        // PHP reads 30 February as 2 March.
        return $day->format('Y-m-d') === $parts[1] ? $moment : throw $refused;
    }
}
