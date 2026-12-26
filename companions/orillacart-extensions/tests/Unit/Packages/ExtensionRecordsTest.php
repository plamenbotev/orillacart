<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StorePart;
use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Packages\ScriptStoreShop;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** What scripts keep, over the store a plugin has (design 84, PLAN 1314): they read back what they wrote. */
final class ExtensionRecordsTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "desk" { name: "Desk" }
        on person_erased fn() { return "nothing" }
        object "ticket" {
          fields: { title: text, Title: text, state: choice { of: ["open", "closed"], default: "open" }, count: number, price: money, urgent: boolean, day: date, due: datetime, tags: list, data: map, product: product, order: order, customer: customer, parent: object, updated_at: text, "due-by": text }
          index: [title, count, price, urgent, day, due, tags, "due-by"]
        }
        object "Plain" { fields: { } }
        fields on product {
          cost: money { label: "Cost" }
          Lead_time: number { label: "Lead time", required: true }
          maker: customer
          made: datetime
          notes: list
          hidden: text { column: false, readonly: true }
        }

        OCS;

    private ScriptStoreShop $shop;

    protected function setUp(): void
    {
        $this->shop = ScriptStoreShop::running('desk', self::SCRIPT, new MockClock('2026-12-19 12:00', 'Europe/Sofia'));
    }

    public function testEveryKindIsReadAsItWasWritten(): void
    {
        $made = $this->create([
            'title' => 'One', 'Title' => 'Two', 'count' => 2.5, 'price' => Ops::inCurrency(Money::of('12.5'), 'EUR'), 'urgent' => false,
            'day' => '2026-12-24', 'due' => '2026-12-24 10:00', 'tags' => ['a', ['$x' => 1, '~y' => Ops::inCurrency(Money::of('3'), 'EUR')]], 'data' => ['$odd' => ['~~' => null]],
            'product' => 12, 'order' => 71, 'customer' => $this->shop->customer, 'parent' => 9, 'updated_at' => 'mine', 'due-by' => 'noon',
        ]);

        $id = $made['id'];
        self::assertIsInt($id);
        self::assertEquals($made, $this->shop->records->find('desk', 'ticket', $id));
        self::assertSame(['One', 'Two', 'open', 2.5, false, '2026-12-24', '2026-12-24T10:00:00+02:00', 'noon'], [$made['title'], $made['Title'], $made['state'], $made['count'], $made['urgent'], $made['day'], $made['due'], $made['due-by']]);
        self::assertInstanceOf(Money::class, $made['price']);
        self::assertSame(['12.5000', 'EUR'], [$made['price']->toFixed(), Ops::currencyOf($made['price'])]);
        self::assertSame(['$odd' => ['~~' => null]], $made['data']);
        self::assertIsArray($made['tags']);
        self::assertIsArray($made['tags'][1]);
        self::assertInstanceOf(Money::class, $made['tags'][1]['~y'], 'money inside a list is money');
        self::assertEquals([['$ref' => 'product', 'id' => 12], ['$ref' => 'order', 'id' => 71], ['$ref' => 'object', 'id' => 9]], [$made['product'], $made['order'], $made['parent']]);
        self::assertSame(['ticket', '2026-12-19T12:00:00+02:00'], [$made['type'], $made['created_at']]);
    }

    public function testAnUpdateNeedsNoVersionAndKeepsTheRest(): void
    {
        $id = $this->create(['title' => 'One', 'count' => 1])['id'];
        self::assertIsInt($id);
        $this->shop->records->increment('desk', 'ticket', $id, 'count', 2);

        $changed = $this->shop->records->update('desk', 'ticket', $id, ['title' => 'Two']);

        self::assertSame(['Two', 3], [$changed['title'] ?? null, $changed['count'] ?? null]);
        self::assertNull($this->shop->records->update('desk', 'ticket', 999, ['title' => 'Two']));
        self::assertTrue($this->shop->records->delete('desk', 'ticket', $id));
        self::assertSame('Plain', $this->shop->records->create('desk', 'Plain', [])['type'], 'an object of no fields, by a name the store does not take');
    }

    public function testQueriesCompareAsLooselyAsAScriptDoes(): void
    {
        $id = $this->create(['title' => '2', 'count' => 2, 'price' => 5, 'urgent' => true, 'day' => '2026-12-24', 'due' => '2026-12-24 10:00', 'product' => 12, 'parent' => 9, 'due-by' => 'noon'])['id'];
        $this->create(['title' => '3', 'count' => 3, 'price' => 7, 'day' => '2026-12-26', 'due' => '2026-12-26 10:00']);

        foreach ([['title' => 2], ['count' => '2'], ['price' => 5], ['price <' => Money::of('6')], ['urgent' => 1], ['day' => '2026-12-24'], ['due <' => '2026-12-25'], ['product' => '12'], ['product' => ['$ref' => 'product', 'id' => 12]], ['parent' => 9], ['due-by' => 'noon'], ['id' => (string) (\is_int($id) ? $id : 0)], ['count in' => ['2', 9]]] as $where) {
            self::assertSame([$id], $this->ids(['where' => $where]), (string) json_encode($where));
        }
        self::assertSame([2, 1], $this->ids(['order_by' => '-price']));
        self::assertSame([2], $this->ids(['where' => ['id >' => 0], 'after' => 1]), 'the last id seen, beside a comparison of ids');
        self::assertSame([1], $this->ids(['order_by' => '-id', 'after' => '2']));
    }

    public function testAListIsNotWhatAQueryGoesBy(): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('"tags"');
        $this->ids(['where' => ['tags' => 'a']]);
    }

    public function testFieldsOnTheShopsRecordsAreReadAsWritten(): void
    {
        $this->set('cost', 12.5);
        $this->set('Lead_time', 3);
        $this->set('maker', $this->shop->customer);
        $this->set('made', '2026-12-24 10:00');

        $fields = $this->shop->records->fields('desk', ShopRecord::Product, 12);
        self::assertSame(['cost', 'Lead_time', 'maker', 'made'], array_keys($fields), 'only those set');
        self::assertInstanceOf(Money::class, $fields['cost']);
        self::assertNull(Ops::currencyOf($fields['cost']), 'a number says no currency');
        self::assertSame([3, '2026-12-24T10:00:00+02:00'], [$fields['Lead_time'], $fields['made']]);

        $this->set('cost', null);
        self::assertArrayNotHasKey('cost', $this->shop->records->fields('desk', ShopRecord::Product, 12));
        $this->shop->records->setField('desk', ShopRecord::Product, 999, 'cost', null);
        $this->expectException(ScriptError::class);
        $this->shop->records->setField('desk', ShopRecord::Product, 999, 'Lead_time', 3);
    }

    public function testTheShopShowsTheFieldsAndChecksThemAsAScriptIs(): void
    {
        $part = $this->shop->fields->parts()[0];
        self::assertSame(['desk', 'Desk'], [$part->name, $part->title]);
        [$cost, $lead, , , , $hidden] = $part->fields;

        self::assertSame(['cost', 'Cost', true, true], [$cost->name, $cost->title, $cost->edited, $cost->column]);
        self::assertSame(['Lead time', 'Required.'], [$lead->title, $lead->help]);
        self::assertSame([false, false], [$hidden->edited, $hidden->column]);
        self::assertNotNull($lead->check);
        self::assertEquals(3, ($lead->check)(3));
        $this->expectException(\InvalidArgumentException::class);
        ($lead->check)('soon');
    }

    public function testAPluginOfTheExtensionsNameHasDataOfItsOwn(): void
    {
        $this->create(['title' => 'The script\'s']);
        $plugin = $this->shop->plugin(new StorePart('desk', 'Desk, the plugin', objects: $this->shop->definitions->part('desk')->objects));

        self::assertSame(0, $plugin->objects('ticket')->count());
        $plugin->forget();
        self::assertCount(1, $this->ids([]));
        $this->shop->store->of($this->shop->definitions->part('desk'))->forget();
        self::assertSame([], $this->ids([]));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function create(array $data): array
    {
        return $this->shop->records->create('desk', 'ticket', ObjectDefinitions::check($this->shop->definitions->object('desk', 'ticket'), $data, true, $this->now()));
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<int>
     */
    private function ids(array $query): array
    {
        return $this->shop->records->ids('desk', 'ticket', ObjectDefinitions::query($query, $this->shop->definitions->object('desk', 'ticket'), $this->shop->definitions->indexed('desk', 'ticket'), $this->now()));
    }

    private function set(string $field, mixed $value): void
    {
        $this->shop->records->setField('desk', ShopRecord::Product, 12, $field, ObjectDefinitions::check($this->shop->definitions->fields('desk', 'product'), [$field => $value], false, $this->now())[$field]);
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-19 12:00', new \DateTimeZone('Europe/Sofia'));
    }
}
