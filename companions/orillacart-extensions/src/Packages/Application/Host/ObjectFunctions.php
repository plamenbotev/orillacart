<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Host;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Packages\Application\ObjectDefinitions;
use OrillaCart\Records\Application\Dto\ObjectQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\AddOnRecord;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;

/**
 * `objects.<type>` and `fields`: the extension's own records and its fields on the shop's. Every call is for the
 * running extension, checked against what it declared; a query filters on indexed fields only. What a record or a
 * field names of the shop's must be there: a product or order the database keeps a reference to, a customer one of
 * the shop's own (checked here, the accounts being WordPress's users, which the database cannot refer to). Each call
 * that writes is one transaction, checked before it: a change of many records is made whole or not at all, and the
 * script's run around it, which may call other sites, is in none of its own.
 */
final readonly class ObjectFunctions implements HostNamespace
{
    /** @param ClockInterface $clock the shop's (ShopTimeClock): its zone is what a date without one is read in */
    public function __construct(private ObjectStore $store, private ObjectDefinitions $definitions, private Accounts $accounts, private Transactions $transactions, private ClockInterface $clock) {}

    /** The most records one delete_where or update_where changes: more is a job's work, page by page. */
    public const int MOST_CHANGED = 200;

    public function functions(): array
    {
        return [
            new HostFunction('objects.*.create', function (Context $c, string $type, mixed $data): array {
                $checked = $this->checked($c, $type, $data, true);
                $indexed = $this->definitions->indexed($c->grant->extension, $type);

                return $this->out($this->transactions->run(fn(): array => $this->store->create(self::keeper($c), $type, $checked, $indexed)->toArray()));
            }, 1, 1, 'objects.<type>.create(data): a new record of the declared kind; answers it with its id', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.find', fn(Context $c, string $type, mixed $id): ?array => $this->out($this->store->find(self::keeper($c), $type, Ops::integer($id))?->toArray()), 1, 1, 'objects.<type>.find(id): the record, or null', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.update', function (Context $c, string $type, mixed $id, mixed $data): ?array {
                $checked = $this->checked($c, $type, $data, false);
                $indexed = $this->definitions->indexed($c->grant->extension, $type);

                return $this->out($this->transactions->run(fn(): ?array => $this->store->update(self::keeper($c), $type, Ops::integer($id), $checked, $indexed)?->toArray()));
            }, 2, 2, 'objects.<type>.update(id, data): changes the fields given; answers the record, or null', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.delete', fn(Context $c, string $type, mixed $id): bool => $this->transactions->run(fn(): bool => $this->store->delete(self::keeper($c), $type, Ops::integer($id))), 1, 1, 'objects.<type>.delete(id): removes the record; whether there was one', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.query', fn(Context $c, string $type, mixed $query = []): array => $c->measured($this->out(self::arrays($this->store->query(self::keeper($c), $type, $this->query($c, $type, $query))))), 0, 1, 'objects.<type>.query({ where, order_by, limit, after }): the records that match (at most 200). where filters on indexed fields, references, id, created_at and updated_at: { state: "open", "priority >": 2, "state in": ["open", "new"], closed_at: null }; order_by a field, "-" before it for the other way', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.page', function (Context $c, string $type, mixed $query = []): array {
                $page = $this->store->page(self::keeper($c), $type, $this->query($c, $type, $query));

                return $c->measured(['records' => $this->out(self::arrays($page['records'])), 'next' => $page['next'], 'has_more' => $page['has_more']]);
            }, 0, 1, 'objects.<type>.page(query): as query, with where the next page starts: { records, next, has_more }; give `after: page.next` for the next', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.count', fn(Context $c, string $type, mixed $query = []): int => $this->store->count(self::keeper($c), $type, $this->query($c, $type, $query)), 0, 1, 'objects.<type>.count({ where }): how many match', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.delete_where', function (Context $c, string $type, mixed $where): int {
                $matching = $this->matching($c, $type, $where);
                $removed = $this->transactions->run(function () use ($c, $type, $matching): int {
                    $removed = 0;
                    foreach ($matching as $record) {
                        $removed += $this->store->delete(self::keeper($c), $type, $record->id) ? 1 : 0;
                    }

                    return $removed;
                });
                // Each record is a write of its own: twenty-five of them count as a query.
                $c->queried(intdiv($removed, 25));

                return $removed;
            }, 1, 1, 'objects.<type>.delete_where(where): removes the records that match, at most 200 at a time; how many it removed (200: there may be more)', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.update_where', function (Context $c, string $type, mixed $where, mixed $data): int {
                $checked = $this->checked($c, $type, $data, false);
                $indexed = $this->definitions->indexed($c->grant->extension, $type);
                $matching = $this->matching($c, $type, $where);
                $changed = $this->transactions->run(function () use ($c, $type, $matching, $checked, $indexed): int {
                    $changed = 0;
                    foreach ($matching as $record) {
                        $changed += $this->store->update(self::keeper($c), $type, $record->id, $checked, $indexed) === null ? 0 : 1;
                    }

                    return $changed;
                });
                $c->queried(intdiv($changed, 25));

                return $changed;
            }, 2, 2, 'objects.<type>.update_where(where, data): changes the fields given on the records that match, at most 200 at a time; how many it changed', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.upsert', function (Context $c, string $type, mixed $key, mixed $data): array {
                $field = Ops::text($key);
                $map = self::map($data);
                if (!\array_key_exists($field, $map) || $map[$field] === null) {
                    throw new ScriptError(\sprintf('upsert finds the record by "%s": the data gives it.', $field));
                }
                $found = $this->store->query(self::keeper($c), $type, $this->query($c, $type, ['where' => [$field => $map[$field]], 'limit' => 2]));
                if (\count($found) > 1) {
                    throw new ScriptError(\sprintf('More than one record has this "%s": upsert changes one.', $field));
                }
                $indexed = $this->definitions->indexed($c->grant->extension, $type);
                if ($found !== []) {
                    $checked = $this->checked($c, $type, $map, false);

                    return $this->out($this->transactions->run(fn(): ?array => $this->store->update(self::keeper($c), $type, $found[0]->id, $checked, $indexed)?->toArray())) ?? [];
                }
                $checked = $this->checked($c, $type, $map, true);

                return $this->out($this->transactions->run(fn(): array => $this->store->create(self::keeper($c), $type, $checked, $indexed)->toArray()));
            }, 2, 2, 'objects.<type>.upsert(field, data): changes the record whose indexed field has the data\'s value, or makes one; answers it', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.increment', function (Context $c, string $type, mixed $id, mixed $field, mixed $by = 1): ?array {
                $name = Ops::text($field);
                $declared = $this->definitions->object($c->grant->extension, $type);
                if (($declared[$name][0] ?? null) !== 'number') {
                    throw new ScriptError(\sprintf('increment adds to a number field; "%s" is not one.', $name));
                }
                $amount = $by;
                if (!\is_int($amount) && !\is_float($amount)) {
                    throw new ScriptError('increment adds a number.');
                }

                $indexed = $this->definitions->indexed($c->grant->extension, $type);

                return $this->out($this->transactions->run(fn(): ?array => $this->store->increment(self::keeper($c), $type, Ops::integer($id), $name, $amount, $indexed)?->toArray()));
            }, 2, 3, 'objects.<type>.increment(id, field, by?): adds to a number field (1 when not said, -1 to take away), at once for every run: two adding together both count; answers the record, or null', null, HostFunction::QUERY, writes: true),
            new HostFunction('fields.get', fn(Context $c, mixed $kind, mixed $id, mixed $field): mixed => Ops::unpack($this->store->fieldValue(self::keeper($c), $this->owner($c, $kind, Ops::text($field)), Ops::integer($id), Ops::text($field))), 3, 3, 'fields.get(kind, id, field): the extension\'s field on a product, order or customer', null, HostFunction::QUERY, writes: false),
            new HostFunction('fields.of', fn(Context $c, mixed $kind, mixed $id): array => $this->out($this->store->fieldsOf(self::keeper($c), $this->owner($c, $kind, null), Ops::integer($id))), 2, 2, 'fields.of(kind, id): every field of the extension\'s on the record', null, HostFunction::QUERY, writes: false),
            new HostFunction('fields.set', function (Context $c, mixed $kind, mixed $id, mixed $field, mixed $value): null {
                $owner = $this->owner($c, $kind, Ops::text($field));
                $declared = $this->definitions->fields($c->grant->extension, $owner);
                $checked = $this->referencesExist(ObjectDefinitions::check($declared, [Ops::text($field) => $value], false, $this->clock->now()));
                $ownerId = Ops::integer($id);
                // A value is written on a record of the shop's; clearing one where there is none does nothing.
                if ($checked[Ops::text($field)] !== null && !$this->exists($owner, $ownerId)) {
                    throw new ScriptError(\sprintf('There is no %s %s in this shop to write "%s" on.', $owner, Ops::text($id), Ops::text($field)));
                }
                $this->transactions->run(fn() => $this->store->setField(self::keeper($c), $owner, $ownerId, Ops::text($field), $checked[Ops::text($field)]));

                return null;
            }, 4, 4, 'fields.set(kind, id, field, value): writes the extension\'s field on a product, order or customer; null clears it', null, HostFunction::QUERY, writes: true),
        ];
    }

    /**
     * The records a script reads: money as money again, in its currency; when it was made and changed in the shop's
     * zone, as time.now() writes a moment (the store keeps them in UTC).
     *
     * @template T of array<mixed>|null
     *
     * @param T $records
     *
     * @return T
     */
    private function out(?array $records): ?array
    {
        $unpacked = $records === null ? null : Ops::unpack($records);
        \assert($unpacked === null || \is_array($unpacked));
        if (\is_array($unpacked)) {
            $zone = $this->clock->now()->getTimezone();
            // One record, or a list of them; a map of fields (fields.of) has no moments of the store's.
            if (\array_key_exists('id', $unpacked)) {
                $unpacked = self::inZone($unpacked, $zone);
            } elseif (array_is_list($unpacked)) {
                $unpacked = array_map(static fn(mixed $record): mixed => \is_array($record) ? self::inZone($record, $zone) : $record, $unpacked);
            }
        }

        /** @var T $unpacked */
        return $unpacked;
    }

    /**
     * @param array<mixed> $record
     *
     * @return array<mixed>
     */
    private static function inZone(array $record, \DateTimeZone $zone): array
    {
        foreach (['created_at', 'updated_at'] as $moment) {
            if (\is_string($record[$moment] ?? null)) {
                try {
                    $record[$moment] = ShopTime::kept($record[$moment])->setTimezone($zone)->format(\DATE_ATOM);
                } catch (\Exception) {
                    // Not one the store wrote: given as it is.
                }
            }
        }

        return $record;
    }

    /**
     * @param list<StoredRecord> $records
     *
     * @return list<array<string, mixed>>
     */
    private static function arrays(array $records): array
    {
        return array_map(static fn(StoredRecord $record): array => $record->toArray(), $records);
    }

    /** @return array<string, mixed> */
    private function checked(Context $c, string $type, mixed $data, bool $whole): array
    {
        return $this->referencesExist(ObjectDefinitions::check($this->definitions->object($c->grant->extension, $type), self::map($data), $whole, $this->clock->now()));
    }

    private function query(Context $c, string $type, mixed $query): ObjectQuery
    {
        return ObjectDefinitions::query($query, $this->definitions->object($c->grant->extension, $type), $this->definitions->indexed($c->grant->extension, $type), $this->clock->now());
    }

    /**
     * The first records that match a where, for a change to many.
     *
     * @return list<StoredRecord>
     */
    private function matching(Context $c, string $type, mixed $where): array
    {
        if (!\is_array($where)) {
            throw new ScriptError('It takes a where map, as a query has: { state: "closed" }.');
        }
        if ($where === []) {
            // A map a mistake left empty would match every record there is.
            throw new ScriptError('It takes what to match, as { state: "closed" }: for every record, { "id >": 0 }.');
        }

        return $this->store->query(self::keeper($c), $type, $this->query($c, $type, ['where' => $where, 'limit' => self::MOST_CHANGED]));
    }

    /**
     * The customers and objects the values name are there: a customer one of the shop's (not its staff, not another
     * site's user). Products and orders the store checks; a reference to an object is the id as given, and reading it
     * (objects.<type>.find) finds only the extension's own.
     *
     * @param array<string, mixed> $data checked by ObjectDefinitions::check
     *
     * @return array<string, mixed>
     */
    private function referencesExist(array $data): array
    {
        foreach (AddOnRecord::references($data) as $name => [$kind, $id]) {
            if ($kind === 'customer' && !$this->accounts->isShopCustomer($id)) {
                throw new ScriptError(\sprintf('There is no customer %d in this shop: "%s" is one of the shop\'s customers.', $id, $name));
            }
        }

        return $data;
    }

    /** Whose records the run's are. */
    private static function keeper(Context $c): RecordOwner
    {
        return RecordOwner::script($c->grant->extension);
    }

    private function exists(string $owner, int $id): bool
    {
        return $id > 0 && ($owner === 'customer' ? $this->accounts->isShopCustomer($id) : $this->store->exists($owner, $id));
    }

    /** @return array<mixed> */
    private static function map(mixed $data): array
    {
        if (!\is_array($data)) {
            throw new ScriptError('A record is a map of its fields.');
        }

        return $data;
    }

    private function owner(Context $c, mixed $kind, ?string $field): string
    {
        $owner = Ops::text($kind);
        $declared = $this->definitions->fields($c->grant->extension, $owner);
        if ($field !== null && !isset($declared[$field])) {
            throw new ScriptError(\sprintf('No field "%s" is declared on %s; declare it with "fields on %s { %s: text }".', $field, $owner, $owner, $field));
        }

        return $owner;
    }
}
