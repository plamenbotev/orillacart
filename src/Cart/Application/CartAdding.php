<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Domain\Event\CartItemAdded;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Domain\InvalidSelection;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Settings\Application\SettingsService;
use Psr\Clock\ClockInterface;

/**
 * Puts an item in the owner's cart, a new cart when they have none. Stock is checked here, and again when the order
 * is placed; the cart itself holds none.
 */
final readonly class CartAdding
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private ProductChoices $choices,
        private CartRules $rules,
        private CartAddOnLines $addOns,
        private CartViews $views,
        private FormUploads $uploads,
        private SettingsService $settings,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws ProductNotFound
     * @throws InvalidSelection   for options the product does not offer, or required ones missing
     * @throws CartRuleViolation  for a product not for sale, more than the stock allows, an add-on's cart rule, or a
     *                            shop that only shows its catalog
     */
    public function add(CartOwner $owner, AddToCart $command): CartResult
    {
        if ($this->settings->current()->catalogOnly) {
            throw new CartRuleViolation('The shop does not take orders online.', 'orillacart_catalog_only');
        }
        // Added from a translation's page, the line is its original's: the product (design 51).
        [$command, $answers, $quote] = $this->choices->asked($command);
        $values = FieldAnswers::values($answers);
        if (!$quote->forSale) {
            throw new CartRuleViolation('%s is not for sale right now.', 'orillacart_not_for_sale', values: [$quote->name]);
        }

        [$cart, $newToken] = $this->changes->change(function (\Closure $tell) use ($owner, $command, $answers, $values, $quote): array {
            [$cart, $newToken] = $this->changes->locked($owner);
            // Checked before the cart changes, so a refused change is never saved by whatever saves later.
            $existing = $cart?->lineFor($command->productId, $command->optionIds, $command->bundleChoices, $values);
            $files = FieldAnswers::uploadIds($answers);
            if ($files !== [] && $existing === null && self::files($cart) + \count($files) > FormUploads::MAX_HELD) {
                throw new CartRuleViolation('A cart holds up to %d files sent with its items.', 'orillacart_cart_files', values: [FormUploads::MAX_HELD]);
            }
            $quantity = ($existing?->quantity() ?? 0) + $command->quantity;
            CartRules::stock($quote, $quantity);
            $this->rules->check($cart, $owner->customerId, $existing, $quantity, new QuoteRequest($command->productId, $command->optionIds, bundleChoices: $command->bundleChoices, extra: (string) FieldAnswers::price($answers)));
            if ($cart === null) {
                $newToken = CartChanges::newToken();
                $cart = new Cart($newToken, $owner->customerId, $this->clock->now());
            }
            $cart->add($command->productId, $command->optionIds, $command->quantity, $this->clock->now(), $command->bundleChoices, $values);
            $this->addOns->keep($cart);
            $this->carts->save($cart);
            // Files in a cart last as long as it does.
            $this->uploads->hold($files);
            $tell(new CartItemAdded($quote->productId, $quote->variationId, $command->quantity, $cart->customerId()));
            $tell(new CartChanged($cart->id(), $cart->customerId()));

            return [$cart, $newToken];
        });

        return new CartResult($this->views->view($cart), $newToken);
    }

    /** How many files the cart's lines name. */
    private static function files(?Cart $cart): int
    {
        $files = 0;
        foreach ($cart?->lines() ?? [] as $line) {
            $files += \count(array_filter($line->answers(), static fn(string $value): bool => preg_match('/^#[a-f0-9]{64}$/D', $value) === 1));
        }

        return $files;
    }
}
