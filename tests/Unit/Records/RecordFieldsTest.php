<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Application\RecordFieldFacets;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Search\Application\Dto\DocumentOption;
use OrillaCart\Search\Application\IndexProducts;
use OrillaCart\Tests\Fixtures\Records\BookingsStore;
use OrillaCart\Tests\Fixtures\Records\PartsInMemory;
use OrillaCart\Tests\Fixtures\Records\StoreShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The fields a PHP plugin declares, on the shop's screens, in its answers and templates, and as filters (PLAN 1308). */
final class RecordFieldsTest extends TestCase
{
    private const string NAME = BookingsStore::NAME;

    private StoreShop $shop;

    protected function setUp(): void
    {
        $this->shop = new StoreShop();
    }

    public function testEachFieldGoesOnlyWhereItSaysItMay(): void
    {
        $store = $this->shop->open(BookingsStore::declaration());
        $store->setFields(ShopRecord::Order, 71, ['gate' => 'B2', 'bookedAt' => new \DateTimeImmutable('2026-12-24 10:00 UTC'), 'reference' => 'secret']);
        $fields = $this->shop->fields();

        self::assertSame([self::NAME => ['gate' => 'B2', 'bookedAt' => '2026-12-24T12:00:00+02:00', 'reminded' => null]], $fields->of('order', 71), 'a moment as the shop\'s clock shows it; the reference is the add-on\'s alone');
        self::assertSame([self::NAME => ['bookedAt' => '2026-12-24T12:00:00+02:00']], $fields->forThemes('order', 71));
        $shown = $fields->shown('order');
        self::assertCount(1, $shown);
        self::assertSame([self::NAME, 'Bookings'], [$shown[0]->extension, $shown[0]->name]);
        self::assertSame([['gate', 'text', false], ['bookedAt', 'datetime', false], ['reminded', 'boolean', true]], array_map(static fn(FieldSpec $field): array => [$field->name, $field->kind, $field->readonly], $shown[0]->fields));
        self::assertStringNotContainsString('owner', (string) json_encode($shown), 'whose they are inside is not told');
    }

    public function testStaffSaveWhatTheyMayChange(): void
    {
        $store = $this->shop->open(BookingsStore::declaration());

        $saved = $this->shop->fields()->save('order', 71, self::NAME, ['gate' => 'B2', 'bookedAt' => '2026-12-24T12:00']);

        self::assertSame(['gate' => 'B2', 'bookedAt' => '2026-12-24T12:00:00+02:00', 'reminded' => null], $saved);
        self::assertEquals(new \DateTimeImmutable('2026-12-24 10:00 UTC'), $store->fields(ShopRecord::Order, 71)['bookedAt'], 'typed in the shop\'s time');
        $this->shop->fields()->save('product', 12, self::NAME, ['room' => 'Red']);
        self::assertSame(1, $this->shop->jobs->jobs->pending(IndexProducts::TYPE));
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function refused(): iterable
    {
        yield 'one they only see' => [self::NAME, ['reminded' => true], 'orillacart_readonly_extension_field'];
        yield 'one they do not see' => [self::NAME, ['reference' => 'x'], 'orillacart_unknown_extension_field'];
        yield 'one there is not' => [self::NAME, ['colour' => 'x'], 'orillacart_unknown_extension_field'];
        yield 'an add-on there is not' => ['nobody', ['gate' => 'x'], 'orillacart_unknown_extension_fields'];
        yield 'another kind' => [self::NAME, ['gate' => 5], 'orillacart_invalid_extension_field'];
        yield 'a day that is not' => [self::NAME, ['bookedAt' => '2026-02-30T10:00'], 'orillacart_invalid_extension_field'];
        yield 'words for a date' => [self::NAME, ['bookedAt' => 'tomorrow'], 'orillacart_invalid_extension_field'];
        yield 'an hour that is not' => [self::NAME, ['bookedAt' => '2026-02-20T29:00'], 'orillacart_invalid_extension_field'];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('refused')]
    public function testWhatStaffMayNotSaveIsRefusedWithTheRest(string $addOn, array $values, string $code): void
    {
        $this->shop->open(BookingsStore::declaration());
        try {
            $this->shop->fields()->save('order', 71, $addOn, ['gate' => 'A1', ...$values]);
            self::fail('it is refused');
        } catch (RecordRefused $e) {
            self::assertSame($code, $e->errorCode);
            self::assertSame([], $this->shop->records->fieldsOf(RecordOwner::plugin(self::NAME), 'order', 71));
        }
    }

    public function testAProductsFieldIsAFilterUnderTheNameItGives(): void
    {
        $this->shop->open(BookingsStore::declaration())->setFields(ShopRecord::Product, 12, ['room' => 'Blue']);
        $facets = new RecordFieldFacets($this->shop->fields());

        self::assertSame(['Room'], $facets->attributeNames());
        self::assertEquals([12 => [new DocumentOption('Room', 'Blue')]], $facets->options([12, 13]));
    }

    public function testAnothersPartOfThePluginsNameIsLeftOutAndItsDataIsNotMixed(): void
    {
        $part = new StorePart(self::NAME, 'Script', [new RecordField(ShopRecord::Order, 'gate', Kind::Text, 'Gate', edited: true)]);
        $extensions = $this->shop->open(new StoreDeclaration('extensions', 'extensions/extensions.php', 'Extensions', parts: new PartsInMemory([$part])));
        $extensions->part($part)->setFields(ShopRecord::Order, 71, ['gate' => 'the script\'s']);
        self::assertSame([['Script', ['gate' => 'the script\'s']]], [[$this->shop->fields()->shown('order')[0]->name, $this->shop->fields()->of('order', 71)[self::NAME]]], 'alone, it is shown');

        $plugin = $this->shop->open(BookingsStore::declaration());
        $fields = $this->shop->fields();
        self::assertNull($fields->of('order', 71)[self::NAME]['gate'] ?? null);
        $fields->save('order', 71, self::NAME, ['gate' => 'the plugin\'s']);

        self::assertSame('the script\'s', $extensions->part($part)->fields(ShopRecord::Order, 71)['gate']);
        self::assertSame('the plugin\'s', $plugin->fields(ShopRecord::Order, 71)['gate']);
        self::assertCount(1, array_filter($this->shop->shop->logger->records, static fn(array $record): bool => str_contains($record['message'], 'are both called')), 'said once');
    }

    public function testAFieldIsShownAndCheckedAsTheAddOnSays(): void
    {
        $store = $this->shop->open(new StoreDeclaration('acme', 'acme/acme.php', 'Acme', [
            new RecordField(ShopRecord::Order, 'reference', Kind::Text, 'Reference', edited: true, help: 'Theirs', default: '-', check: static fn(mixed $value): string => \is_string($value) && $value !== 'none' ? strtoupper($value) : throw new \InvalidArgumentException('Give their reference.')),
            new RecordField(ShopRecord::Order, 'deposit', Kind::Money, 'Deposit', edited: true),
            new RecordField(ShopRecord::Order, 'due', Kind::Day, 'Due', edited: true, default: '2026-12-24'),
        ]));
        $fields = $this->shop->fields();
        self::assertSame(['acme' => ['reference' => '-', 'deposit' => null, 'due' => '2026-12-24']], $fields->of('order', 71));
        self::assertSame([['text', 'Theirs'], ['money', null], ['date', null]], array_map(static fn(FieldSpec $field): array => [$field->kind, $field->help], $fields->shown('order')[0]->fields));

        $fields->save('order', 71, 'acme', ['reference' => 'ab-1', 'deposit' => '12.50', 'due' => '2027-01-05']);

        self::assertSame(['reference' => 'AB-1', 'deposit' => ['amount' => '12.50', 'currency' => 'EUR'], 'due' => '2027-01-05'], $store->fields(ShopRecord::Order, 71), 'an amount typed is in the shop\'s currency');
        foreach ([['reference' => 'none', 'due' => null], ['due' => '2027-02-30'], ['deposit' => 'much']] as $wrong) {
            try {
                $fields->save('order', 71, 'acme', $wrong);
                self::fail('it is refused');
            } catch (RecordRefused $e) {
                self::assertSame('orillacart_invalid_extension_field', $e->errorCode);
            }
        }
        self::assertSame(['AB-1', '2027-01-05'], array_values(array_diff_key($store->fields(ShopRecord::Order, 71), ['deposit' => 1])), 'what was refused changed nothing');
    }

    public function testAPartWithAMistakeIsLeftOutAndTheRestAreShown(): void
    {
        $this->shop->open(new StoreDeclaration('forms', 'forms/forms.php', 'Forms', parts: new PartsInMemory([
            new StorePart('wrong', 'Wrong', [new RecordField(ShopRecord::Order, 'size', Kind::Number, 'Size', shown: true, default: 'large')]),
            new StorePart('right', 'Right', [new RecordField(ShopRecord::Order, 'size', Kind::Number, 'Size', shown: true)]),
        ])));

        self::assertSame(['right'], array_column($this->shop->fields()->shown('order'), 'extension'));
        self::assertCount(1, $this->shop->shop->logger->records);
        self::assertSame(['plugin:forms' => 'Forms', 'plugin:forms:wrong' => 'Wrong', 'plugin:forms:right' => 'Right', 'plugin:forms:off' => 'Switched off'], $this->shop->stores->names());

        $this->expectException(\LogicException::class);
        $this->shop->open(new StoreDeclaration('acme', 'acme/acme.php', 'Acme', [new RecordField(ShopRecord::Order, 'size', Kind::Number, 'Size', default: 'large')]));
    }
}
