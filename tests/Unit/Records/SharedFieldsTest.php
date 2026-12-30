<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\SharedField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Records\Application\AddOnSharedFields;
use OrillaCart\Records\Domain\Event\RecordFieldsChanged;
use OrillaCart\Tests\Fixtures\Records\StoreShop;
use PHPUnit\Framework\TestCase;

/** The fields an add-on lets the others read, and what they are told when one changes (PLAN 1525). */
final class SharedFieldsTest extends TestCase
{
    private StoreShop $shop;
    private Store $store;
    /** @var list<array{string, list<mixed>}> */
    private array $told = [];

    protected function setUp(): void
    {
        $this->shop = new StoreShop();
        $this->store = $this->shop->open(new StoreDeclaration('skin', 'skin/skin.php', 'Skin care', [
            new RecordField(ShopRecord::Customer, 'type', Kind::Choice, 'Skin type', of: ['dry', 'oily'], edited: true, shared: true),
            new RecordField(ShopRecord::Customer, 'seen', Kind::Date, 'Last seen', shared: true),
            new RecordField(ShopRecord::Customer, 'visits', Kind::Number, 'Visits', default: 0, shared: true),
            new RecordField(ShopRecord::Customer, 'note', Kind::Text, 'Note', edited: true),
            new RecordField(ShopRecord::Order, 'gift', Kind::Bool, 'Gift', shared: true),
        ]));
        $this->shop->shop->events->addListener(RecordFieldsChanged::class, function (RecordFieldsChanged $event): void {
            $this->told[] = [$event->hookName(), $event->hookArguments()];
        });
    }

    public function testOnlyWhatIsSharedIsReadByOthers(): void
    {
        $seen = new \DateTimeImmutable('2026-12-24 10:00 UTC');
        $this->store->setFields(ShopRecord::Customer, $this->shop->customer, ['type' => 'dry', 'seen' => $seen, 'note' => 'Allergic']);
        $fields = $this->fields();

        self::assertEquals([
            new SharedField('skin.type', 'skin', 'Skin care', 'Skin type', Kind::Choice, ['dry', 'oily']),
            new SharedField('skin.seen', 'skin', 'Skin care', 'Last seen', Kind::Date),
            new SharedField('skin.visits', 'skin', 'Skin care', 'Visits', Kind::Number, [], 0),
        ], $fields->on(ShopRecord::Customer));
        self::assertSame([], $fields->on(ShopRecord::Product));
        self::assertEquals(['skin.type' => 'dry', 'skin.seen' => $seen, 'skin.visits' => 0], $fields->of(ShopRecord::Customer, $this->shop->customer));
        self::assertSame([$this->shop->customer => 'dry'], $fields->values(ShopRecord::Customer, 'skin.type'));
        self::assertSame([], $fields->values(ShopRecord::Customer, 'skin.visits'), 'a default is nothing set');
        self::assertSame([], $fields->values(ShopRecord::Customer, 'skin.type', $this->shop->customer));
    }

    public function testAFieldNobodySharesIsRefused(): void
    {
        foreach (['skin.note', 'skin.colour', 'other.type'] as $key) {
            try {
                $this->fields()->values(ShopRecord::Customer, $key);
                self::fail($key);
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($key, $e->getMessage());
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->fields()->values(ShopRecord::Customer, 'skin.type', limit: 501);
    }

    public function testOthersAreToldOfEachNewValueAndOfNothingElse(): void
    {
        $customer = $this->shop->customer;
        $this->store->setFields(ShopRecord::Customer, $customer, ['type' => 'dry', 'visits' => 3, 'note' => 'Allergic']);
        self::assertSame([['record_fields_changed', ['customer', $customer, 'skin', ['type', 'visits']]]], $this->told, 'the names, not the values');

        // Said again, and a field of the add-on's own.
        $this->store->setFields(ShopRecord::Customer, $customer, ['type' => 'dry', 'visits' => 3.0, 'note' => 'None']);
        self::assertCount(1, $this->told);

        $this->store->increment(ShopRecord::Customer, $customer, 'visits');
        $this->shop->fields()->save('customer', $customer, 'skin', ['type' => null, 'note' => 'Staff wrote it']);
        $this->store->setFields(ShopRecord::Order, 71, ['gift' => true]);
        self::assertSame([['customer', $customer, 'skin', ['visits']], ['customer', $customer, 'skin', ['type']], ['order', 71, 'skin', ['gift']]], array_column(\array_slice($this->told, 1), 1));
    }

    public function testAListIsNotShared(): void
    {
        $this->expectException(\LogicException::class);
        new RecordField(ShopRecord::Customer, 'likes', Kind::List, 'Likes', shared: true);
    }

    private function fields(): AddOnSharedFields
    {
        return new AddOnSharedFields($this->shop->fields(), $this->shop->records);
    }
}
