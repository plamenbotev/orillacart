<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1130: an order taken before its answers kept what the form sent kept only their words ("Yes", a choice's
 * label). Priced again, an add-on's adjuster reads what the form sent: a ticked box "1", a choice its value, told
 * from the words where the question is still asked; otherwise the words.
 */
final class KeptAnswerValuesTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('10', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->extensions->fields[] = new CheckoutField('use_points', 'Use my points', CheckoutField::CHECKBOX, CheckoutField::ORDER);
        $this->shop->extensions->fields[] = new CheckoutField('tier', 'Member tier', CheckoutField::CHOICE, CheckoutField::ORDER, choices: ['gold' => 'Gold member', 'silver' => 'Silver member']);
        $this->shop->extensions->fields[] = new CheckoutField('note_to_us', 'A word for us', CheckoutField::TEXT, CheckoutField::ORDER);
        $this->shop->extensions->orderAdjusters[] = new class implements OrderAdjuster {
            public function id(): string
            {
                return 'points';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                $off = 0;
                $off += ($query->fields['use_points'] ?? null) === '1' ? 1 : 0;
                $off += ($query->fields['tier'] ?? null) === 'gold' ? 2 : 0;
                $off += ($query->fields['note_to_us'] ?? null) === 'Yes' ? 4 : 0;

                return $off === 0 ? [] : [new Adjustment('Points', '-' . $off, null, 'points')];
            }
        };
    }

    public function testAnOldOrdersTickedBoxAndChoiceAreReadAsTheFormSentThem(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(20, 1)], payment: 'bank_transfer', fields: ['use_points' => true, 'tier' => 'gold', 'note_to_us' => 'Yes']), 7);
        self::assertSame('7', $order->discountTotal);
        $this->keptBeforeValues($order->number);
        self::assertSame([null, null, null], array_map(static fn($field): ?string => $field->value, $this->shop->orders->order($order->number)->fields), 'as an order taken before 2026-12-20');

        $edited = $this->shop->editing->edit($order->number, new EditOrderItems([new EditedItem(20, 2)]), 7);

        self::assertSame('7', $edited->discountTotal, 'the box ticked is "1", the choice its value, and a text that reads "Yes" stays text');
    }

    /** Takes the values off the order's answers, as an order taken before they were kept. */
    private function keptBeforeValues(int $number): void
    {
        $order = $this->shop->orderRecords->orders[$number];
        $fields = new \ReflectionProperty(Order::class, 'fields');
        /** @var list<array{id: string, label: string, answer: string, value?: string}> $rows */
        $rows = $fields->getValue($order);
        $fields->setValue($order, array_map(static fn(array $row): array => ['id' => $row['id'], 'label' => $row['label'], 'answer' => $row['answer']], $rows));
    }
}
