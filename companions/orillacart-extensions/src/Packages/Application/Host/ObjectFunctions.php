<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Host;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Packages\Application\ExtensionRecords;
use OrillaCart\Packages\Application\ObjectDefinitions;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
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
    public function __construct(private ExtensionRecords $records, private ObjectDefinitions $definitions, private Accounts $accounts, private Transactions $transactions, private ClockInterface $clock) {}

    /** The most records one delete_where or update_where changes: more is a job's work, page by page. */
    public const int MOST_CHANGED = 200;

    public function functions(): array
    {
        return [
            new HostFunction('objects.*.create', function (Context $c, string $type, mixed $data): array {
                $checked = $this->checked($c, $type, $data, true);

                return $this->records->create($c->grant->extension, $type, $checked);
            }, 1, 1, 'objects.<type>.create(data): a new record of the declared kind; answers it with its id', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.find', fn(Context $c, string $type, mixed $id): ?array => $this->records->find($c->grant->extension, $type, Ops::integer($id)), 1, 1, 'objects.<type>.find(id): the record, or null', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.update', function (Context $c, string $type, mixed $id, mixed $data): ?array {
                $checked = $this->checked($c, $type, $data, false);

                return $this->records->update($c->grant->extension, $type, Ops::integer($id), $checked);
            }, 2, 2, 'objects.<type>.update(id, data): changes the fields given; answers the record, or null', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.delete', fn(Context $c, string $type, mixed $id): bool => $this->records->delete($c->grant->extension, $type, Ops::integer($id)), 1, 1, 'objects.<type>.delete(id): removes the record; whether there was one', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.query', fn(Context $c, string $type, mixed $query = []): array => $c->measured($this->records->page($c->grant->extension, $type, $this->query($c, $type, $query))['records']), 0, 1, 'objects.<type>.query({ where, order_by, limit, after }): the records that match (at most 200). where filters on indexed fields, references, id, created_at and updated_at: { state: "open", "priority >": 2, "state in": ["open", "new"], closed_at: null }; order_by a field, "-" before it for the other way', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.page', function (Context $c, string $type, mixed $query = []): array {
                $page = $this->records->page($c->grant->extension, $type, $this->query($c, $type, $query));

                return $c->measured($page + ['has_more' => $page['next'] !== null]);
            }, 0, 1, 'objects.<type>.page(query): as query, with where the next page starts: { records, next, has_more }; give `after: page.next` for the next', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.count', fn(Context $c, string $type, mixed $query = []): int => $this->records->count($c->grant->extension, $type, $this->query($c, $type, $query)), 0, 1, 'objects.<type>.count({ where }): how many match', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.delete_where', function (Context $c, string $type, mixed $where): int {
                $matching = $this->matching($c, $type, $where);
                $removed = $this->transactions->run(function () use ($c, $type, $matching): int {
                    $removed = 0;
                    foreach ($matching as $id) {
                        $removed += $this->records->delete($c->grant->extension, $type, $id) ? 1 : 0;
                    }

                    return $removed;
                });
                // Each record is a write of its own: twenty-five of them count as a query.
                $c->queried(intdiv($removed, 25));

                return $removed;
            }, 1, 1, 'objects.<type>.delete_where(where): removes the records that match, at most 200 at a time; how many it removed (200: there may be more)', null, HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.update_where', function (Context $c, string $type, mixed $where, mixed $data): int {
                $checked = $this->checked($c, $type, $data, false);
                $matching = $this->matching($c, $type, $where);
                $changed = $this->transactions->run(function () use ($c, $type, $matching, $checked): int {
                    $changed = 0;
                    foreach ($matching as $id) {
                        $changed += $this->records->update($c->grant->extension, $type, $id, $checked) === null ? 0 : 1;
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
                $found = $this->ids($c, $type, ['where' => [$field => $map[$field]], 'limit' => 2]);
                if (\count($found) > 1) {
                    throw new ScriptError(\sprintf('More than one record has this "%s": upsert changes one.', $field));
                }
                if ($found !== []) {
                    return $this->records->update($c->grant->extension, $type, $found[0], $this->checked($c, $type, $map, false)) ?? [];
                }

                return $this->records->create($c->grant->extension, $type, $this->checked($c, $type, $map, true));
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

                return $this->records->increment($c->grant->extension, $type, Ops::integer($id), $name, $amount);
            }, 2, 3, 'objects.<type>.increment(id, field, by?): adds to a number field (1 when not said, -1 to take away), at once for every run: two adding together both count; answers the record, or null', null, HostFunction::QUERY, writes: true),
            new HostFunction('fields.get', fn(Context $c, mixed $kind, mixed $id, mixed $field): mixed => $this->records->fields($c->grant->extension, $this->owner($c, $kind, Ops::text($field)), Ops::integer($id))[Ops::text($field)] ?? null, 3, 3, 'fields.get(kind, id, field): the extension\'s field on a product, order or customer', null, HostFunction::QUERY, writes: false),
            new HostFunction('fields.of', fn(Context $c, mixed $kind, mixed $id): array => $this->records->fields($c->grant->extension, $this->owner($c, $kind, null), Ops::integer($id)), 2, 2, 'fields.of(kind, id): every field of the extension\'s on the record', null, HostFunction::QUERY, writes: false),
            new HostFunction('fields.set', function (Context $c, mixed $kind, mixed $id, mixed $field, mixed $value): null {
                $record = $this->owner($c, $kind, Ops::text($field));
                $declared = $this->definitions->fields($c->grant->extension, $record->value);
                $checked = $this->customersExist($declared, ObjectDefinitions::check($declared, [Ops::text($field) => $value], false, $this->clock->now()));
                // A value is written on a record of the shop's; clearing one where there is none does nothing.
                $this->records->setField($c->grant->extension, $record, Ops::integer($id), Ops::text($field), $checked[Ops::text($field)]);

                return null;
            }, 4, 4, 'fields.set(kind, id, field, value): writes the extension\'s field on a product, order or customer; null clears it', null, HostFunction::QUERY, writes: true),
        ];
    }

    /** @return array<string, mixed> */
    private function checked(Context $c, string $type, mixed $data, bool $whole): array
    {
        $declared = $this->definitions->object($c->grant->extension, $type);

        return $this->customersExist($declared, ObjectDefinitions::check($declared, self::map($data), $whole, $this->clock->now()));
    }

    private function query(Context $c, string $type, mixed $query): ObjectQuery
    {
        return ObjectDefinitions::query($query, $this->definitions->object($c->grant->extension, $type), $this->definitions->indexed($c->grant->extension, $type), $this->clock->now());
    }

    /**
     * The ids of the first records that match a where, for a change to many.
     *
     * @return list<int>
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

        return $this->ids($c, $type, ['where' => $where, 'limit' => self::MOST_CHANGED]);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<int>
     */
    private function ids(Context $c, string $type, array $query): array
    {
        return $this->records->ids($c->grant->extension, $type, $this->query($c, $type, $query));
    }

    /**
     * The customers the values name are the shop's (not its staff, not another site's user). Products and orders the
     * store checks; a reference to an object is the id as given, and reading it (objects.<type>.find) finds only the
     * extension's own.
     *
     * @param array<string, array{string, array<string, mixed>}> $declared
     * @param array<string, mixed>                                $checked
     *
     * @return array<string, mixed>
     */
    private function customersExist(array $declared, array $checked): array
    {
        foreach ($checked as $name => $value) {
            $id = \is_array($value) && $declared[$name][0] === 'customer' ? $value['id'] ?? null : null;
            if (\is_int($id) && !$this->accounts->isShopCustomer($id)) {
                throw new ScriptError(\sprintf('There is no customer %d in this shop: "%s" is one of the shop\'s customers.', $id, $name));
            }
        }

        return $checked;
    }

    /** @return array<mixed> */
    private static function map(mixed $data): array
    {
        if (!\is_array($data)) {
            throw new ScriptError('A record is a map of its fields.');
        }

        return $data;
    }

    private function owner(Context $c, mixed $kind, ?string $field): ShopRecord
    {
        $owner = Ops::text($kind);
        $declared = $this->definitions->fields($c->grant->extension, $owner);
        if ($field !== null && !isset($declared[$field])) {
            throw new ScriptError(\sprintf('No field "%s" is declared on %s; declare it with "fields on %s { %s: text }".', $field, $owner, $owner, $field));
        }

        return ShopRecord::from($owner);
    }
}
