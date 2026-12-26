<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\ExtensionOrders;
use OrillaCart\GiftCards\Domain\GiftCardSettings;
use OrillaCart\Shared\Validation\CommandChecks;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCartExtensions\Packages\Application\Values;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/**
 * An order an add-on places as paid is paid on its word, at the price it names. Goods at most: a gift card made
 * for such an order would be money of any amount, mailed by the shop to any address.
 */
final class ExtensionGiftCardOrdersTest extends TestCase
{
    public function testAnAddOnPlacesNoPaidOrderForAGiftCard(): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'Gift card');
        $shop->products->save(20, new SaveProduct('10', 'virtual'));
        $shop->giftCardSettings->save(new GiftCardSettings([20]));
        $orders = new ExtensionOrders($shop->manualOrders, new CommandChecks(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()));
        $order = [
            'email' => 'someone@example.com',
            'billing' => ['first_name' => 'A', 'last_name' => 'B', 'street' => '1 St', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
            'items' => [['product_id' => 20, 'quantity' => 1, 'unit_price' => '50000']],
        ];

        try {
            $orders->create(Values::orderRequest(['paid' => true] + $order));
            self::fail('placed as paid');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('An order with a gift card in it is not placed as paid: its customer pays it, or the shop marks it paid.', $e->getMessage());
        }
        self::assertSame([], $shop->giftCardMail->sent);

        // To be paid, it is an order like any other: the card is made when the money comes.
        $placed = $orders->create(Values::orderRequest($order));
        self::assertNotSame('processing', $placed->status);
        self::assertSame([], $shop->giftCardMail->sent);
    }

    /** As the shop's own screens refuse it: what an add-on passes on may be a visitor's. */
    public function testAnAddOnsOrderIsHeldToTheScreensLimits(): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'Lamp');
        $shop->products->save(20, new SaveProduct('10', 'virtual'));
        $orders = new ExtensionOrders($shop->manualOrders, new CommandChecks(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()));
        $order = Values::orderRequest([
            'email' => 'someone@example.com',
            'billing' => ['first_name' => 'A', 'last_name' => 'B', 'street' => '1 St', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
            'items' => [['product_id' => 20, 'quantity' => 10000]],
        ]);
        foreach ([$orders->create(...), $orders->quote(...)] as $call) {
            try {
                $call($order);
                self::fail('taken');
            } catch (\InvalidArgumentException $e) {
                self::assertStringStartsWith('items[0].quantity: ', $e->getMessage());
            }
        }
    }
}
