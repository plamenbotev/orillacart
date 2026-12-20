<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Cart\Application\Dto\ChangeQuantity;
use OrillaCart\Cart\Domain\CartLine;
use OrillaCart\Cart\Domain\CartLineNotFound;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Domain\Event\CartItemChanged;
use OrillaCart\Cart\Domain\Event\CartItemRemoved;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use Psr\Clock\ClockInterface;

/**
 * The shopper changes what their cart holds: a line's quantity, a line taken out, the items a discount gives taken
 * back after they removed them.
 */
final readonly class CartLineChanges
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private ProductQuotes $quotes,
        private CartRules $rules,
        private CartAddOnLines $addOns,
        private CartViews $views,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws CartLineNotFound
     * @throws CartRuleViolation for more than the stock allows, or an add-on's cart rule
     */
    public function changeQuantity(CartOwner $owner, int $lineId, ChangeQuantity $command): CartResult
    {
        [$cart, $newToken] = $this->changes->change(function (\Closure $tell) use ($owner, $lineId, $command): array {
            [$cart, $newToken] = $this->changes->locked($owner);
            if ($cart === null) {
                throw new CartLineNotFound($lineId);
            }
            $line = $cart->line($lineId);
            $previous = $line->quantity();
            $variationId = $this->variationOf($line);
            if ($command->quantity === 0) {
                $cart->remove($lineId, $this->clock->now());
                $this->addOns->keep($cart);
                $event = new CartItemRemoved($line->productId(), $variationId, $previous, $cart->customerId());
            } else {
                if ($command->quantity > $previous) {
                    CartRules::stock($this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), bundleChoices: $line->bundleChoices())), $command->quantity);
                    $this->rules->check($cart, $cart->customerId(), $line, $command->quantity, new QuoteRequest($line->productId(), $line->optionIds(), bundleChoices: $line->bundleChoices(), extra: (string) FieldAnswers::price($this->views->answersOf($line) ?? [])));
                }
                $cart->changeQuantity($lineId, $command->quantity, $this->clock->now());
                $this->addOns->keep($cart);
                $event = new CartItemChanged($line->productId(), $variationId, $command->quantity, $previous, $cart->customerId());
            }
            $this->carts->save($cart);
            if ($command->quantity !== $previous) {
                $tell($event);
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }

            return [$cart, $newToken];
        });

        return new CartResult($this->views->view($cart), $newToken);
    }

    /**
     * @throws CartLineNotFound
     */
    public function remove(CartOwner $owner, int $lineId): CartResult
    {
        return $this->changeQuantity($owner, $lineId, new ChangeQuantity(0));
    }

    /**
     * The shopper wants the items a discount gives after all, having removed them: they are given again.
     */
    public function restoreGiven(CartOwner $owner, string $code): CartResult
    {
        [$cart, $newToken] = $this->changes->change(function (\Closure $tell) use ($owner, $code): array {
            [$cart, $newToken] = $this->changes->locked($owner);
            if ($cart !== null) {
                $cart->undecline($code, $this->clock->now());
                $this->addOns->keep($cart);
                $this->carts->save($cart);
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }

            return [$cart, $newToken];
        });

        return $cart === null ? new CartResult(CartView::empty(), null) : new CartResult($this->views->view($cart), $newToken);
    }

    private function variationOf(CartLine $line): ?int
    {
        try {
            return $this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), bundleChoices: $line->bundleChoices()))->variationId;
        } catch (NotFound|RuleViolation) {
            return null;
        }
    }
}
