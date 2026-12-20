<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartLine;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Cart\Domain\ChargeLine;
use OrillaCart\Cart\Domain\GivenLine;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Extension\InstalledExtensions;

/**
 * What a line added to a cart, or made more, must pass before the cart changes: the stock, and the add-ons' cart
 * rules asked about the cart as it would be.
 */
final readonly class CartRules
{
    public function __construct(
        private InstalledExtensions $extensions,
        private ProductQuotes $quotes,
        private CartViews $views,
        private SettingsService $settings,
    ) {}

    /** @throws CartRuleViolation for more than the stock allows */
    public static function stock(ItemQuote $quote, int $quantity): void
    {
        if ($quote->available !== null && $quote->available < $quantity) {
            throw new CartRuleViolation(
                $quote->available === 0 ? \sprintf('%s is out of stock.', $quote->name) : \sprintf('Only %d of %s are in stock.', $quote->available, $quote->name),
                'orillacart_insufficient_stock',
            );
        }
    }

    /**
     * Asks the add-ons' cart rules about the cart as it would be after the change, priced as the cart prices it
     * (CartViews::view): prices by quantity count every line of the product bought, the changed one in its new
     * quantity, and each line costs what its form's answers add. Review OC-003: a rule saw another price before
     * the change than after it.
     *
     * @param CartLine|null $target the line changed; null for a new one
     * @param QuoteRequest  $item   the changed line's product, options, bundle's choices and what its answers add
     *
     * @throws CartRuleViolation
     */
    public function check(?Cart $cart, ?int $customerId, ?CartLine $target, int $quantity, QuoteRequest $item): void
    {
        if ($this->extensions->cartRules() === []) {
            return;
        }
        $productId = $item->productId;
        $customerId = $cart?->customerId() ?? $customerId;
        $others = array_filter($cart?->lines() ?? [], static fn(CartLine $line): bool => $line !== $target && !$line instanceof ChargeLine);
        $ofProduct = [$productId => $quantity];
        foreach ($others as $line) {
            $ofProduct[$line->productId()] = ($ofProduct[$line->productId()] ?? 0) + ($line instanceof GivenLine ? 0 : $line->quantity());
        }
        $checked = [];
        foreach ($others as $line) {
            try {
                $checked[] = CartViews::checkedLine($line, $this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), max(1, $ofProduct[$line->productId()]), $customerId, $line->bundleChoices(), (string) FieldAnswers::price($this->views->answersOf($line) ?? []))));
            } catch (NotFound|RuleViolation) {
                // A line no longer for sale is the cart's to show, not this change's.
            }
        }
        $key = $target === null ? 0 : CartViews::lineKey($target);
        $quote = $this->quotes->quote(new QuoteRequest($productId, $item->optionIds, max(1, $ofProduct[$productId]), $customerId, $item->bundleChoices, $item->extra));
        $checked[] = new CheckedLine($key, $quote->productId, $quote->variationId, $quote->sku, $quote->name, $quantity, $quote->unitPrice);
        [$refusedLines, , $closed] = $this->views->refusals(new CheckedCart($customerId, $checked, $this->settings->current()->currency));
        $message = $refusedLines[$key] ?? ($closed ? CartViews::UNCHECKED : null);
        if ($message !== null) {
            throw new CartRuleViolation($message, 'orillacart_cart_refused');
        }
    }
}
