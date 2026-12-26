<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Application\CartViews;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartLineView;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\ChangeQuantity;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Cart\Domain\Event\CartItemAdded;
use OrillaCart\Cart\Domain\Event\CartItemChanged;
use OrillaCart\Cart\Domain\Event\CartItemRemoved;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Extension\Cart\CartRefusal;
use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\FailsClosed;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Shared\Domain\Event\PublicEvent;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class CartRulesTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Mug');
        $this->shop->products->save(10, new SaveProduct('10', 'virtual'));
        $this->shop->content->add(20, 'Knife');
        $this->shop->products->save(20, new SaveProduct('5', 'virtual'));
        // At most three mugs to a cart; knives only for customers who logged in.
        $this->shop->extensions->cartRules[] = new readonly class implements CartRule {
            public function id(): string
            {
                return 'limits';
            }

            public function check(CheckedCart $cart): array
            {
                $refusals = [];
                foreach ($cart->lines as $line) {
                    if ($line->productId === 10 && $line->quantity > 3) {
                        $refusals[] = CartRefusal::line($line->id, 'At most 3 mugs to an order.');
                    }
                    if ($line->productId === 20 && $cart->customerId === null) {
                        $refusals[] = CartRefusal::line($line->id, 'Log in to buy knives.');
                    }
                }
                if (array_sum(array_map(static fn(CheckedLine $line): int => $line->quantity, $cart->lines)) > 5) {
                    $refusals[] = CartRefusal::cart('At most 5 items to an order.');
                }

                return $refusals;
            }
        };
    }

    /**
     * Review OC-003: a cart rule asked about a change sees the price the cart will have after it: prices by
     * quantity count every line of the product, and a line costs what its form's answers add.
     *
     * @return iterable<string, array{string, string, bool, string}>
     */
    public static function changes(): iterable
    {
        foreach (['change', 'add'] as $operation) {
            yield "{$operation}, one line of three" => [$operation, 'single', true, '90'];
            yield "{$operation}, three over two lines" => [$operation, 'split', true, '90'];
            yield "{$operation}, three with 15 more each" => [$operation, 'extra', false, '105'];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('changes')]
    public function testARuleSeesThePriceTheCartWillHave(string $operation, string $case, bool $made, string $seen): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'Ring');
        $shop->content->terms[20] = ['categories' => [4], 'brands' => []];
        $shop->products->save(20, new SaveProduct('100', 'virtual'));
        $form = $shop->forms->create(new \OrillaCart\Forms\Application\Dto\SaveForm('Name', scope: 'categories', categoryIds: [4], fields: [new \OrillaCart\Forms\Application\Dto\SaveFormField('Name', key: 'name', price: $case === 'extra' ? '15' : null)]))->id;
        $shop->priceRules->create(new \OrillaCart\Catalog\Application\Dto\SavePriceRule('Three', [new \OrillaCart\Catalog\Application\Dto\PriceTierData(3, 'percent', '10')], productIds: [20]));
        $first = $shop->cartAdding->add(new CartOwner(null), new AddToCart(20, personalisation: ["f{$form}_name" => 'A']));
        $owner = new CartOwner($first->newToken);
        if ($case === 'split') {
            $shop->cartAdding->add($owner, new AddToCart(20, personalisation: ["f{$form}_name" => 'B']));
        }
        // Two or more at over 95 each are refused.
        $rule = new class implements CartRule {
            /** @var list<string> */
            public array $seen = [];

            public function id(): string
            {
                return 'price_limit';
            }

            public function check(CheckedCart $cart): array
            {
                foreach ($cart->lines as $line) {
                    if ($line->quantity >= 2) {
                        $this->seen[] = $line->unitPrice;
                        if ((float) $line->unitPrice > 95) {
                            return [CartRefusal::line($line->id, 'Over 95 each')];
                        }
                    }
                }

                return [];
            }
        };
        $shop->extensions->cartRules[] = $rule;
        $quantity = $case === 'split' ? 2 : 3;

        try {
            $operation === 'change'
                ? $shop->cartLines->changeQuantity($owner, $first->cart->lines[0]->id, new ChangeQuantity($quantity))
                : $shop->cartAdding->add($owner, new AddToCart(20, quantity: $quantity - 1, personalisation: ["f{$form}_name" => 'A']));
            self::assertTrue($made, 'a change the cart then refuses was made');
        } catch (CartRuleViolation $e) {
            self::assertFalse($made, 'a change the cart allows was refused: ' . $e->getMessage());
            self::assertSame(1, $shop->cartReads->cart($owner)->cart->lines[0]->quantity, 'the refused change was not saved');
        }
        self::assertSame($seen, $rule->seen[0]);
        if ($made) {
            $rule->seen = [];
            $view = $shop->cartReads->cart($owner)->cart;
            self::assertTrue($view->orderable);
            self::assertSame([$seen], $rule->seen, 'the same price once the cart has changed');
        }
    }

    public function testARefusedAdditionOrRaiseIsNotMade(): void
    {
        $owner = $this->owner(new AddToCart(10, quantity: 3));
        try {
            $this->shop->cartAdding->add($owner, new AddToCart(10));
            self::fail('a fourth mug');
        } catch (CartRuleViolation $e) {
            self::assertSame(['At most 3 mugs to an order.', 'orillacart_cart_refused'], [$e->getMessage(), $e->errorCode]);
        }
        $line = $this->shop->cartReads->cart($owner)->cart->lines[0];
        self::assertSame(3, $line->quantity, 'nothing changed');

        $this->expectExceptionMessage('At most 3 mugs to an order.');
        $this->shop->cartLines->changeQuantity($owner, $line->id, new ChangeQuantity(4));
    }

    public function testTheCartShowsWhatIsRefusedAndCannotBeOrdered(): void
    {
        $rules = $this->shop->extensions->cartRules;
        $this->shop->extensions->cartRules = [];
        $owner = $this->owner(new AddToCart(10, quantity: 4));
        $this->shop->cartAdding->add($owner, new AddToCart(20, quantity: 2));
        $this->shop->extensions->cartRules = $rules;

        $cart = $this->shop->cartReads->cart($owner)->cart;
        self::assertSame([[CartLineView::REFUSED, 'At most 3 mugs to an order.'], [CartLineView::REFUSED, 'Log in to buy knives.']], array_map(static fn(CartLineView $line): array => [$line->problem, $line->message], $cart->lines));
        self::assertSame(['At most 5 items to an order.'], $cart->refusals);
        self::assertFalse($cart->orderable);

        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->expectException(CheckoutRuleViolation::class);
        $this->expectExceptionMessage('At most 3 mugs to an order. Log in to buy knives. At most 5 items to an order.');
        $this->shop->placement->placeOrder($owner, new PlaceOrder('bob@example.com', new AddressData('Bob', 'Smith', '1 Main St', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'));
    }

    public function testARuleThatFailsIsLeftOutUnlessTheShopCannotDoWithoutIt(): void
    {
        $owner = $this->owner(new AddToCart(10));
        $this->shop->extensions->cartRules[] = new readonly class implements CartRule {
            public function id(): string
            {
                return 'broken';
            }

            public function check(CheckedCart $cart): array
            {
                throw new \RuntimeException('down');
            }
        };
        self::assertTrue($this->shop->cartReads->cart($owner)->cart->orderable, 'one broken add-on does not stop every cart');
        self::assertSame([], $this->shop->closedFailures->failed, 'and is a line of the log only');

        $this->shop->extensions->cartRules[] = new readonly class implements CartRule, FailsClosed {
            public function id(): string
            {
                return 'age_check';
            }

            public function check(CheckedCart $cart): array
            {
                throw new \RuntimeException('register down');
            }
        };
        $cart = $this->shop->cartReads->cart($owner)->cart;
        self::assertSame([CartViews::UNCHECKED], $cart->refusals);
        self::assertFalse($cart->orderable);
        $heard = $this->shop->closedFailures->since($this->shop->clock->now()->modify('-1 hour'));
        self::assertSame(['cart_rule:age_check'], array_column($heard, 'id'), 'the shop manager hears of a rule that stops every cart');
        self::assertSame('The cart rule age_check failed: a cart it cannot check is not ordered until it answers. The log says why.', $heard[0]['what'] ?? '', 'not what the add-on said, which may name a customer');
        try {
            $this->shop->cartAdding->add($owner, new AddToCart(10));
            self::fail('an addition the rule could not check');
        } catch (CartRuleViolation $e) {
            self::assertSame(CartViews::UNCHECKED, $e->getMessage());
        }
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->expectException(CheckoutRuleViolation::class);
        $this->expectExceptionMessage(CartViews::UNCHECKED);
        $this->shop->placement->placeOrder($owner, new PlaceOrder('bob@example.com', new AddressData('Bob', 'Smith', '1 Main St', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'));
    }

    public function testACustomerMayBuyWhatAGuestMayNot(): void
    {
        $this->expectExceptionMessage('Log in to buy knives.');
        try {
            $this->owner(new AddToCart(20), $this->shop->accounts->add('ada@example.com'));
        } catch (CartRuleViolation) {
            self::fail('refused for a customer');
        }
        $this->owner(new AddToCart(20));
    }

    public function testAddingChangingAndRemovingAreAnnounced(): void
    {
        $seen = [];
        foreach ([CartItemAdded::class, CartItemChanged::class, CartItemRemoved::class] as $event) {
            $this->shop->events->addListener($event, static function (PublicEvent $event) use (&$seen): void {
                $seen[] = [$event::class, $event->hookArguments()];
            });
        }
        $owner = $this->owner(new AddToCart(10, quantity: 2));
        $line = $this->shop->cartReads->cart($owner)->cart->lines[0]->id;
        $this->shop->cartLines->changeQuantity($owner, $line, new ChangeQuantity(3));
        $this->shop->cartLines->changeQuantity($owner, $line, new ChangeQuantity(3));
        $this->shop->cartLines->remove($owner, $line);

        self::assertSame([
            [CartItemAdded::class, [10, null, 2, null]],
            [CartItemChanged::class, [10, null, 3, 2, null]],
            [CartItemRemoved::class, [10, null, 3, null]],
        ], $seen, 'a change to the same quantity is not one');
    }

    private function owner(AddToCart $command, ?int $customerId = null): CartOwner
    {
        return new CartOwner($this->shop->cartAdding->add(new CartOwner(null, $customerId), $command)->newToken, $customerId);
    }
}
