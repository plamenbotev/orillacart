<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\Transactions;
use OrillaCartExtensions\Packages\Application\ExtensionRecords;
use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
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
    public function __construct(private ExtensionRecords $records, private ObjectDefinitions $definitions, private Transactions $transactions, private ClockInterface $clock) {}

    /** The most records one delete_where or update_where changes: more is a job's work, page by page. */
    public const int MOST_CHANGED = 200;

    public function functions(): array
    {
        return [
            new HostFunction('objects.*.create', function (Context $c, string $type, mixed $data): array {
                $checked = $this->checked($c, $type, $data, true);

                return $this->records->create($c->grant->keeps, $type, $checked);
            }, 1, 1, 'objects.<type>.create(data): a new record of the declared kind; answers it with its id', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('objects.*.find', fn(Context $c, string $type, mixed $id): ?array => $this->records->find($c->grant->keeps, $type, Ops::integer($id)), 1, 1, 'objects.<type>.find(id): the record, or null', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.update', function (Context $c, string $type, mixed $id, mixed $data): ?array {
                $checked = $this->checked($c, $type, $data, false);

                return $this->records->update($c->grant->keeps, $type, Ops::integer($id), $checked);
            }, 2, 2, 'objects.<type>.update(id, data): changes the fields given; answers the record, or null', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('objects.*.delete', fn(Context $c, string $type, mixed $id): bool => $this->records->delete($c->grant->keeps, $type, Ops::integer($id)), 1, 1, 'objects.<type>.delete(id): removes the record; whether there was one', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('objects.*.query', fn(Context $c, string $type, mixed $query = []): array => $c->measured($this->records->page($c->grant->keeps, $type, $this->query($c, $type, $query))['records']), 0, 1, 'objects.<type>.query({ where, order_by, limit, after }): the records that match (at most 200). where filters on indexed fields, references, id, created_at and updated_at: { state: "open", "priority >": 2, "state in": ["open", "new"], closed_at: null }; order_by a field, "-" before it for the other way', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.page', function (Context $c, string $type, mixed $query = []): array {
                $page = $this->records->page($c->grant->keeps, $type, $this->query($c, $type, $query));

                return $c->measured($page + ['has_more' => $page['next'] !== null]);
            }, 0, 1, 'objects.<type>.page(query): as query, with where the next page starts: { records, next, has_more }; give `after: page.next` for the next', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.count', fn(Context $c, string $type, mixed $query = []): int => $this->records->count($c->grant->keeps, $type, $this->query($c, $type, $query)), 0, 1, 'objects.<type>.count({ where }): how many match', null, HostFunction::QUERY, writes: false),
            new HostFunction('objects.*.delete_where', function (Context $c, string $type, mixed $where): int {
                $matching = $this->matching($c, $type, $where);
                $removed = $this->transactions->run(function () use ($c, $type, $matching): int {
                    $removed = 0;
                    foreach ($matching as $id) {
                        $removed += $this->records->delete($c->grant->keeps, $type, $id) ? 1 : 0;
                    }

                    return $removed;
                });
                // Each record is a write of its own: twenty-five of them count as a query.
                $c->queried(intdiv($removed, 25));

                return $removed;
            }, 1, 1, 'objects.<type>.delete_where(where): removes the records that match, at most 200 at a time; how many it removed (200: there may be more)', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('objects.*.update_where', function (Context $c, string $type, mixed $where, mixed $data): int {
                $checked = $this->checked($c, $type, $data, false);
                $matching = $this->matching($c, $type, $where);
                $changed = $this->transactions->run(function () use ($c, $type, $matching, $checked): int {
                    $changed = 0;
                    foreach ($matching as $id) {
                        $changed += $this->records->update($c->grant->keeps, $type, $id, $checked) === null ? 0 : 1;
                    }

                    return $changed;
                });
                $c->queried(intdiv($changed, 25));

                return $changed;
            }, 2, 2, 'objects.<type>.update_where(where, data): changes the fields given on the records that match, at most 200 at a time; how many it changed', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('objects.*.upsert', function (Context $c, string $type, mixed $key, mixed $data): array {
                $field = Ops::text($key);
                $map = self::map($data);
                if (!\array_key_exists($field, $map) || $map[$field] === null) {
                    throw new ScriptError(\sprintf('upsert finds the record by "%s": the data gives it.', $field));
                }

                return $this->records->upsert(
                    $c->grant->keeps,
                    $type,
                    $this->query($c, $type, ['where' => [$field => $map[$field]], 'order_by' => 'id', 'limit' => 1]),
                    $this->checked($c, $type, $map, false),
                    fn(): array => $this->checked($c, $type, $map, true),
                );
            }, 2, 2, 'objects.<type>.upsert(field, data): changes the record whose indexed field has the data\'s value, the oldest of several, or makes one; two runs at once make one; answers it', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('objects.*.increment', function (Context $c, string $type, mixed $id, mixed $field, mixed $by = 1): ?array {
                $name = Ops::text($field);
                $declared = $this->definitions->object($c->grant->keeps, $type);
                if (($declared[$name][0] ?? null) !== 'number') {
                    throw new ScriptError(\sprintf('increment adds to a number field; "%s" is not one.', $name));
                }
                $amount = self::amount($by);

                return $this->records->increment($c->grant->keeps, $type, Ops::integer($id), $name, $amount);
            }, 2, 3, 'objects.<type>.increment(id, field, by?): adds to a number field (1 when not said, -1 to take away), at once for every run: two adding together both count; answers the record, or null', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('fields.get', fn(Context $c, mixed $kind, mixed $id, mixed $field): mixed => $this->records->fields($c->grant->keeps, $this->owner($c, $kind, Ops::text($field)), Ops::integer($id))[Ops::text($field)] ?? null, 3, 3, 'fields.get(kind, id, field): the extension\'s field on a product, order or customer', null, HostFunction::QUERY, writes: false),
            new HostFunction('fields.of', fn(Context $c, mixed $kind, mixed $id): array => $this->records->fields($c->grant->keeps, $this->owner($c, $kind, null), Ops::integer($id)), 2, 2, 'fields.of(kind, id): every field of the extension\'s on the record', null, HostFunction::QUERY, writes: false),
            new HostFunction('fields.increment', fn(Context $c, mixed $kind, mixed $id, mixed $field, mixed $by = 1): int|float => $this->records->incrementField($c->grant->keeps, $record = $this->owner($c, $kind, Ops::text($field)), self::held($c, $record, Ops::integer($id)), Ops::text($field), self::amount($by)), 3, 4, 'fields.increment(kind, id, field, by?): adds to a number field of the extension\'s on a product, order or customer (1 when not said, -1 to take away; one not set counts from 0), at once for every run: two adding together both count; answers what it is now', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
            new HostFunction('fields.set', function (Context $c, mixed $kind, mixed $id, mixed $field, mixed $value): null {
                $record = $this->owner($c, $kind, Ops::text($field));
                $declared = $this->definitions->fields($c->grant->keeps, $record->value);
                $checked = ObjectDefinitions::check($declared, [Ops::text($field) => $value], false, $this->clock->now());
                // A value is written on a record of the shop's; clearing one where there is none does nothing.
                $this->records->setField($c->grant->keeps, $record, self::held($c, $record, Ops::integer($id)), Ops::text($field), $checked[Ops::text($field)]);

                return null;
            }, 4, 4, 'fields.set(kind, id, field, value): writes the extension\'s field on a product, order or customer; null clears it', null, HostFunction::QUERY, writes: true, undoneWithTests: true),
        ];
    }

    /** @return array<string, mixed> */
    private function checked(Context $c, string $type, mixed $data, bool $whole): array
    {
        $declared = $this->definitions->object($c->grant->keeps, $type);
        $checked = ObjectDefinitions::check($declared, self::map($data), $whole, $this->clock->now());
        foreach ($checked as $field => $value) {
            $record = ShopRecord::tryFrom($declared[$field][0] ?? '');
            if ($record !== null && \is_array($value)) {
                self::held($c, $record, Ops::integer($value['id'] ?? null));
            }
        }

        return $checked;
    }

    /** A test's records are about what the test made: whether the shop has a record of an id is the shop's to know (design 93). */
    private static function held(Context $c, ShopRecord $record, int $id): int
    {
        if ($c->grant->inATest() && !$c->didMake($record->value, $id)) {
            throw new ScriptError(\sprintf('There is no %s %d in this shop: a test names what it made itself.', $record->value, $id));
        }

        return $id;
    }

    private function query(Context $c, string $type, mixed $query): ObjectQuery
    {
        return ObjectDefinitions::query($query, $this->definitions->object($c->grant->keeps, $type), $this->definitions->indexed($c->grant->keeps, $type), $this->clock->now());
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
        return $this->records->ids($c->grant->keeps, $type, $this->query($c, $type, $query));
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
        $declared = $this->definitions->fields($c->grant->keeps, $owner);
        if ($field !== null && !isset($declared[$field])) {
            throw new ScriptError(\sprintf('No field "%s" is declared on %s; declare it with "fields on %s { %s: text }".', $field, $owner, $owner, $field));
        }

        return ShopRecord::from($owner);
    }

    private static function amount(mixed $by): int|float
    {
        return \is_int($by) || \is_float($by) ? $by : throw new ScriptError('increment adds a number.');
    }
}
