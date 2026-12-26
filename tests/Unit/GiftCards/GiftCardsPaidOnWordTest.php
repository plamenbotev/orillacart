<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\GiftCards;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\ExtensionOrders;
use OrillaCart\Extension\Order\NewOrderItem;
use OrillaCart\Extension\Order\NewOrderRequest;
use OrillaCart\Extension\Order\OrderAddress;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Domain\GiftCardSettings;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Validation\CommandChecks;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** An order recorded as paid because someone says so makes a gift card only on the word of staff who may give refunds. */
final class GiftCardsPaidOnWordTest extends TestCase
{
    private const int CARD = 30;
    private const int LAMP = 20;

    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(self::CARD, 'Gift card');
        $this->shop->products->save(self::CARD, new SaveProduct('10', 'virtual'));
        $this->shop->content->add(self::LAMP, 'Lamp');
        $this->shop->products->save(self::LAMP, new SaveProduct('8', 'virtual'));
        $this->shop->giftCardSettings->save(new GiftCardSettings([self::CARD]));
        $this->shop->staff->capabilities = [Capability::ORDERS];
    }

    public function testStaffWhoMayGiveNoRefundsTakeNoPaidOrderWithAGiftCard(): void
    {
        $this->refused(fn(): mixed => $this->shop->manualOrders->create(self::order(self::CARD, true), 7));

        self::assertSame('processing', $this->shop->manualOrders->create(self::order(self::LAMP, true), 7)->status);
        $this->shop->staff->capabilities[] = Capability::REFUNDS;
        self::assertSame(['1000'], $this->cards($this->shop->manualOrders->create(self::order(self::CARD, true), 7)->number));
    }

    public function testNorCompleteAnUnpaidOne(): void
    {
        $order = $this->shop->manualOrders->create(self::order(self::CARD, false), 7)->number;
        $this->shop->orders->changeStatus($order, new ChangeOrderStatus('processing'), 7);

        $this->refused(fn(): mixed => $this->shop->orders->changeStatus($order, new ChangeOrderStatus('completed'), 7));
        self::assertSame(['processing', null, []], [$this->shop->orders->order($order)->status, $this->shop->orders->order($order)->paidAt, $this->cards($order)]);

        $lamp = $this->shop->manualOrders->create(self::order(self::LAMP, false), 7)->number;
        $this->shop->orders->changeStatus($lamp, new ChangeOrderStatus('processing'), 7);
        self::assertNotNull($this->shop->orders->changeStatus($lamp, new ChangeOrderStatus('completed'), 7)->paidAt);

        $this->shop->staff->capabilities[] = Capability::REFUNDS;
        $this->shop->orders->changeStatus($order, new ChangeOrderStatus('completed'), 7);
        self::assertSame(['1000'], $this->cards($order));
    }

    public function testAnAddOnsWordIsNeverEnoughWhicheverLanguageNamesTheCard(): void
    {
        $this->shop->content->add(31, 'Geschenkkarte');
        $this->shop->contentLanguages->languages = [new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch')];
        $this->shop->contentLanguages->translate(['en' => self::CARD, 'de' => 31]);
        // Someone with every right may be signed in while the add-on runs.
        $this->shop->staff->capabilities = [Capability::MANAGE_SHOP];

        foreach ([self::CARD, 31] as $product) {
            try {
                new ExtensionOrders($this->shop->manualOrders, new CommandChecks(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()))->create(new NewOrderRequest(
                    'someone@example.com',
                    new OrderAddress('A', 'B', '1 St', 'Sofia', '1000', 'BG', null, '+359 2 000 0000'),
                    [new NewOrderItem($product, 1, unitPrice: '1000')],
                    paid: true,
                ));
                self::fail("placed as paid: {$product}");
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('gift card', $e->getMessage());
            }
        }
        self::assertSame([], $this->shop->giftCardMail->sent);
    }

    /** @param \Closure(): mixed $change */
    private function refused(\Closure $change): void
    {
        try {
            $change();
            self::fail('recorded as paid');
        } catch (RuleViolation $e) {
            self::assertSame('orillacart_not_paid_on_word', $e->errorCode);
        }
        self::assertSame([], $this->shop->giftCardMail->sent);
    }

    /** @return list<string> what the cards the order bought are worth */
    private function cards(int $order): array
    {
        return array_values(array_map(static fn(GiftCard $card): string => (string) $card->balance(), $this->shop->giftCardRecords->boughtWith($order)));
    }

    private static function order(int $product, bool $paid): CreateOrder
    {
        return new CreateOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem($product, 1, unitPrice: '1000')], paid: $paid);
    }
}
