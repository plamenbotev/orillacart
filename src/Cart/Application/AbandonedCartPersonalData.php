<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Customers\Application\PersonalDataSource;

/** The carts a person left at checkout, with their email or logged in, and the one their account holds now. */
final readonly class AbandonedCartPersonalData implements PersonalDataSource
{
    public function __construct(private AbandonedCartRepository $abandoned, private CartRepository $carts) {}

    public function personalData(string $email, ?int $customerId): array
    {
        $items = [];
        foreach ($this->abandoned->ofPerson(strtolower(trim($email)), $customerId) as $cart) {
            $items[] = ['group' => 'orillacart-carts', 'label' => 'Carts left at checkout', 'id' => 'orillacart-cart-' . $cart->id(), 'data' => [
                ['name' => 'Left', 'value' => $cart->abandonedAt()->format(\DATE_ATOM)],
                ['name' => 'Items', 'value' => (string) $cart->items()],
                ['name' => 'Worth', 'value' => $cart->subtotal() . ' ' . $cart->currency()],
            ]];
        }

        $cart = $customerId === null ? null : $this->carts->findByCustomer($customerId);
        if ($cart !== null) {
            $items[] = ['group' => 'orillacart-account', 'label' => 'Shop account', 'id' => 'orillacart-account-cart', 'data' => [['name' => 'Items in the cart', 'value' => (string) \count($cart->lines())]]];
        }

        return $items;
    }
}
