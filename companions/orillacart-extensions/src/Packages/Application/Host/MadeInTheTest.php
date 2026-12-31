<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Catalog\CatalogQuery;
use OrillaCartExtensions\Packages\Application\ProductMockups;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * The shop as a test or a preview finds it (design 93): empty but for what the run made itself, and the product mockups
 * in its catalogue. Each function of the shop's keeps working as it does, on those records alone: a customer, an
 * order or a product of the shop's is not there, whatever the manager granted. So what a test answers never holds
 * the shop's data, and it is the same in every shop.
 */
final readonly class MadeInTheTest
{
    public const string ATTRIBUTE_SET = 'attribute_set';
    private const string PRODUCT = 'product';
    private const string ORDER = 'order';
    private const string CUSTOMER = 'customer';

    /** What finds one record, by its id. */
    private const array FINDS = ['shop.orders.find' => self::ORDER, 'shop.customers.find' => self::CUSTOMER, 'shop.products.find' => self::PRODUCT];

    /** What searches: the kind, where the found are and what each is known by. The shop gives the newest first. */
    private const array SEARCHES = [
        'shop.orders.search' => [self::ORDER, 'orders', 'number'],
        'shop.customers.search' => [self::CUSTOMER, 'customers', 'id'],
        'shop.products.search' => [self::PRODUCT, 'products', 'id'],
    ];
    /** What lists all of a kind, from what the test was answered as it made each. */
    private const array LISTS = ['shop.attributes.sets' => 'sets', 'shop.categories.list' => 'categories', 'shop.brands.list' => 'brands'];

    /** What makes a record: its kind and what it is known by. */
    private const array MAKES = [
        'shop.orders.create' => [self::ORDER, 'number'],
        'shop.customers.create' => [self::CUSTOMER, 'id'],
    ];
    /** What works on one record the shop has, its answer where there is none. */
    private const array ON_ONE = [
        'shop.orders.mark' => [self::ORDER, false], 'shop.orders.unmark' => [self::ORDER, null], 'shop.orders.is_marked' => [self::ORDER, false],
        'shop.products.mark' => [self::PRODUCT, false], 'shop.products.unmark' => [self::PRODUCT, null], 'shop.products.is_marked' => [self::PRODUCT, false],
    ];
    private const int MOST = 100;
    /** The id of a record that is not there. */
    private const int NONE = 2_000_000_000;

    /** @var \WeakMap<Context, array<string, array<int, array<mixed>>>> the sets and the categories each run made, by id */
    private \WeakMap $listed;

    /** @var \WeakMap<Context, true> the runs whose search of the shop's is under way */
    private \WeakMap $searching;

    public function __construct(private ProductMockups $mockups)
    {
        /** @var \WeakMap<Context, array<string, array<int, array<mixed>>>> $listed */
        $listed = new \WeakMap();
        $this->listed = $listed;
        /** @var \WeakMap<Context, true> $searching */
        $searching = new \WeakMap();
        $this->searching = $searching;
    }

    /**
     * @param list<HostFunction> $functions the shop's
     *
     * @return list<HostFunction> the same, each saying how it works in a test
     */
    public function saying(array $functions): array
    {
        $ensure = array_find($functions, static fn(HostFunction $f): bool => $f->name === 'shop.categories.ensure');
        $ensure = $ensure === null ? null : ($ensure->madeInTests ?? $ensure->callable);

        return array_map(function (HostFunction $f) use ($ensure): HostFunction {
            $does = $f->madeInTests ?? $f->inTests ?? $f->callable;
            $inTest = match (true) {
                isset(self::FINDS[$f->name]) => $this->finding(self::FINDS[$f->name], $does),
                isset(self::SEARCHES[$f->name]) => $this->searching($does, ...self::SEARCHES[$f->name]),
                isset(self::LISTS[$f->name]) => $this->listing($f->name, self::LISTS[$f->name]),
                $f->name === 'shop.attributes.save_set' => function (Context $c, mixed $set) use ($does): mixed {
                    $saved = $does($c, $set);
                    if (\is_array($saved) && \is_int($saved['id'] ?? null)) {
                        $c->made(self::ATTRIBUTE_SET, $saved['id']);
                        $this->lists($c, 'shop.attributes.sets', $saved['id'], $saved);
                    }

                    return $saved;
                },
                $f->name === 'shop.categories.ensure' => fn(Context $c, mixed $path): mixed => $this->category($c, $does, Values::text($path)),
                $ensure !== null && ($f->name === 'shop.products.create' || $f->name === 'shop.products.change') => function (Context $c, mixed ...$given) use ($does, $ensure): mixed {
                    $draft = $given[\count($given) - 1] ?? null;
                    // The shop's own sets are not there: a product of theirs would list what they hold.
                    foreach (\is_array($draft) && \is_array($draft['attribute_set_ids'] ?? null) ? $draft['attribute_set_ids'] : [] as $set) {
                        if (!$c->didMake(self::ATTRIBUTE_SET, Ops::integer($set))) {
                            throw new ScriptError('In a test, attribute_set_ids are of sets the test made (shop.attributes.save_set).');
                        }
                    }
                    $made = $does($c, ...$given);
                    foreach (\is_array($draft) && \is_array($draft['categories'] ?? null) ? $draft['categories'] : [] as $path) {
                        if (\is_string($path)) {
                            $this->category($c, $ensure, $path);
                        }
                    }

                    return $made;
                },
                isset(self::ON_ONE[$f->name]) => self::onOne($does, ...self::ON_ONE[$f->name]),
                $f->name === 'shop.cart.add' => fn(Context $c, mixed $item, mixed ...$rest): mixed => $does($c, \is_array($item) ? $this->ofItsOwn($c, $item) : $item, ...$rest),
                $f->name === 'shop.orders.quote' => fn(Context $c, mixed $order, mixed ...$rest): mixed => $does($c, $this->order($c, $order), ...$rest),
                isset(self::MAKES[$f->name]) => $this->making($does, ...self::MAKES[$f->name]),
                // No function of a script's makes one, so a test has none, whatever the shop it runs in has.
                $f->name === 'shop.makers.list' => static fn(Context $c): array => [],
                $f->name === 'shop.catalog.list' => fn(Context $c, mixed $query = null): array => $c->measured(Values::catalogPage($this->mockups->list(self::asked($query)))),
                default => $f->inTests,
            };

            return $inTest === $f->inTests ? $f : new HostFunction($f->name, $f->callable, $f->leastArguments, $f->mostArguments, $f->summary, $f->needs, $f->counts, $inTest, $f->writes, $f->madeInTests === null ? null : $inTest, $f->takesValues, $f->helper);
        }, $functions);
    }

    private function finding(string $kind, \Closure $does): \Closure
    {
        return function (Context $c, mixed $id) use ($kind, $does): mixed {
            $known = Ops::integer($id);
            if ($c->didMake($kind, $known)) {
                return $does($c, $id);
            }
            $mockup = $kind === self::PRODUCT ? $this->mockups->find($known) : null;

            return $mockup === null ? null : Values::product($mockup);
        };
    }

    /**
     * Counts what a search of the shop's read: each is read with what is its own, so a query for every five. In a test
     * only the test's own count (searching()): how many the shop has is not for it to learn.
     */
    public function read(Context $c, int $found): void
    {
        if (!isset($this->searching[$c])) {
            $c->queried(intdiv($found, 5));
        }
    }

    /** The newest hundred the shop finds, and of them the test's own: what a test made is newer than all there was. */
    private function searching(\Closure $does, string $kind, string $list, string $key): \Closure
    {
        return function (Context $c, mixed $query = null) use ($does, $kind, $list, $key): array {
            $query = \is_array($query) ? $query : [];
            $limit = max(1, min(self::MOST, isset($query['limit']) ? Ops::integer($query['limit']) : 20));
            // Orders go on from the last number, which the shop's own search does; the others by pages.
            $paged = $kind !== self::ORDER;
            $page = $paged && isset($query['page']) ? Ops::integer($query['page']) : 1;
            if ($page < 1) {
                throw new ScriptError(\sprintf('page is 1 or more, not %d', $page));
            }
            $this->searching[$c] = true;
            try {
                $found = $does($c, ['limit' => self::MOST] + ($paged ? array_diff_key($query, ['page' => 1]) : $query));
            } finally {
                unset($this->searching[$c]);
            }
            $own = self::own($c, $kind, $key, \is_array($found) ? ($found[$list] ?? null) : null);
            $c->queried(intdiv(\count($own), 5));
            $shown = \array_slice($own, ($page - 1) * $limit, $limit);
            $more = \count($own) > $page * $limit;

            return $c->measured([$list => $shown, 'next' => $more ? ($paged ? $page + 1 : $shown[\count($shown) - 1][$key]) : null]);
        };
    }

    private function listing(string $name, string $list): \Closure
    {
        return function (Context $c, mixed $query = null) use ($name, $list): array {
            $own = ($this->listed[$c] ?? [])[$name] ?? [];
            if ($query === null) {
                // By path, as the shop gives all its categories; the sets have none and stay as they were made.
                usort($own, static fn(array $a, array $b): int => strcasecmp(Values::text($a['path'] ?? ''), Values::text($b['path'] ?? '')));

                return $c->measured($own);
            }
            $query = \is_array($query) ? $query : [];
            Values::only($query, ['limit', 'page'], $name);
            $limit = max(1, min(self::MOST, isset($query['limit']) ? Ops::integer($query['limit']) : 20));
            $page = max(1, isset($query['page']) ? Ops::integer($query['page']) : 1);
            ksort($own);

            return $c->measured([$list => \array_slice($own, ($page - 1) * $limit, $limit), 'next' => \count($own) > $page * $limit ? $page + 1 : null]);
        };
    }

    /** @param array<mixed> $row */
    private function lists(Context $c, string $list, int $id, array $row): void
    {
        $listed = $this->listed[$c] ?? [];
        $listed[$list][$id] = $row;
        $this->listed[$c] = $listed;
    }

    /** A category the test named, with those above it, for its list of categories. */
    private function category(Context $c, \Closure $ensure, string $path): mixed
    {
        $id = $ensure($c, $path);
        [$parent, $names] = [0, []];
        foreach (array_filter(array_map(trim(...), explode('>', $path)), static fn(string $name): bool => $name !== '') as $name) {
            $names[] = $name;
            $its = $ensure($c, implode(' > ', $names));
            if (\is_int($its)) {
                $this->lists($c, 'shop.categories.list', $its, ['id' => $its, 'name' => $name, 'parent_id' => $parent, 'path' => implode(' > ', $names), 'products' => 0]);
                $parent = $its;
            }
        }

        return $id;
    }

    private static function asked(mixed $query): CatalogQuery
    {
        try {
            return Values::catalogQuery(\is_array($query) ? $query : []);
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }
    }

    private static function onOne(\Closure $does, string $kind, ?false $none): \Closure
    {
        return static fn(Context $c, mixed $id, mixed ...$rest): mixed => $c->didMake($kind, Ops::integer($id)) ? $does($c, $id, ...$rest) : $none;
    }

    private function making(\Closure $does, string $kind, string $key): \Closure
    {
        return function (Context $c, mixed ...$given) use ($does, $kind, $key): mixed {
            if ($kind === self::ORDER && $given !== []) {
                $given[0] = $this->order($c, $given[0]);
            }
            $made = $does($c, ...$given);
            $id = \is_array($made) ? ($made[$key] ?? null) : null;
            if (\is_int($id)) {
                $c->made($kind, $id);
            }

            return $made;
        };
    }

    /** An order of a test, of the customer and the products the test made. */
    private function order(Context $c, mixed $order): mixed
    {
        if (!\is_array($order)) {
            return $order;
        }
        if (isset($order['customer_id']) && !$c->didMake(self::CUSTOMER, Ops::integer($order['customer_id']))) {
            $order['customer_id'] = self::NONE;
        }
        if (\is_array($order['items'] ?? null)) {
            $order['items'] = array_map(fn(mixed $item): mixed => \is_array($item) ? $this->ofItsOwn($c, $item) : $item, $order['items']);
        }

        return $order;
    }

    /**
     * An item whose product the test did not make is one of a product that is not there: the shop refuses it in its own
     * words, as the extension will meet them.
     *
     * @param array<mixed> $item
     *
     * @return array<mixed>
     */
    private function ofItsOwn(Context $c, array $item): array
    {
        if (!isset($item['product_id'])) {
            return $item;
        }
        $id = Ops::integer($item['product_id']);
        if ($this->mockups->find($id) !== null) {
            throw new ScriptError(\sprintf('Product %d is a product mockup, which is only shown: make one with shop.products.create to order it.', $id));
        }

        return $c->didMake(self::PRODUCT, $id) ? $item : ['product_id' => self::NONE] + $item;
    }

    /** @return list<array<mixed>> */
    private static function own(Context $c, string $kind, string $key, mixed $found): array
    {
        return array_values(array_filter(\is_array($found) ? $found : [], static fn(mixed $one): bool => \is_array($one) && \is_int($one[$key] ?? null) && $c->didMake($kind, $one[$key])));
    }
}
