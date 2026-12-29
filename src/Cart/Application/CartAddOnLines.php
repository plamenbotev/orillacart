<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\ProductLine;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\KeptCharge;
use OrillaCart\Extension\Cart\KeptItem;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The lines add-ons' cart line types keep in a cart, in step with the shopper's own items after every change.
 */
final readonly class CartAddOnLines
{
    public function __construct(
        private ProductQuotes $quotes,
        private InstalledExtensions $extensions,
        private SettingsService $settings,
        private LoggerInterface $logger,
        private ClockInterface $clock,
    ) {}

    /**
     * Keeps the lines add-ons' cart line types keep in step with the shopper's own items: catalog products for
     * sale, in their quantity. A type that throws is logged and keeps its lines as they are.
     */
    public function keep(Cart $cart): void
    {
        $types = $this->extensions->cartLineTypes();
        if ($types === []) {
            return;
        }
        $checked = [];
        foreach ($cart->lines() as $line) {
            if (!$line instanceof ProductLine) {
                continue;
            }
            try {
                $checked[] = CartViews::checkedLine($line, $this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), $line->quantity(), $cart->customerId(), $line->bundleChoices())));
            } catch (NotFound|RuleViolation) {
                // No longer for sale: the cart says so, and add-ons keep nothing in step with it.
            }
        }
        $own = new CheckedCart($cart->customerId(), $checked, $this->settings->current()->currency);
        foreach ($types as $type) {
            try {
                $items = $type->lines($own);
                $label = $type->label();
                $removable = $type->removable();
            } catch (\Throwable $e) {
                $this->logger->error('The cart line type {type} failed: {message}', ['type' => $type->id(), 'message' => $e->getMessage(), 'exception' => $e]);
                continue;
            }
            $kept = [];
            $charges = [];
            foreach ($items as $item) {
                if ($item instanceof KeptCharge) {
                    $label = trim($item->label);
                    if ($label !== '' && mb_strlen($label) <= 100 && $item->quantity >= 1 && $item->quantity <= Cart::MAX_QUANTITY && preg_match('/^\d{1,11}(\.\d{1,' . Money::DECIMALS . '})?$/D', $item->amount) === 1 && !Money::of($item->amount)->isZero()) {
                        $charges[] = ['label' => $label, 'amount' => Money::of($item->amount), 'quantity' => $item->quantity, 'taxable' => $item->taxable, 'taxGroupId' => $item->taxGroupId, 'forProductIds' => array_values(array_filter($item->forProductIds, \is_int(...)))];
                    } else {
                        $this->logger->error('The cart line type {type} kept a charge "{label}: {amount}" that is not a label of up to 100 characters, an amount and a quantity; it is left out.', ['type' => $type->id(), 'label' => $item->label, 'amount' => $item->amount]);
                    }
                    continue;
                }
                if (!$item instanceof KeptItem || $item->quantity < 1 || $item->quantity > Cart::MAX_QUANTITY) {
                    continue;
                }
                try {
                    $quote = $this->quotes->quote(new QuoteRequest($item->productId, $item->optionIds, $item->quantity, $cart->customerId()));
                } catch (NotFound|RuleViolation) {
                    continue;
                }
                if ($quote->forSale) {
                    $kept[] = ['productId' => $item->productId, 'optionIds' => array_values($item->optionIds), 'quantity' => $item->quantity];
                }
            }
            $cart->keepAddOn($type->id(), $label, $removable, $kept, $this->clock->now(), $charges);
        }
    }
}
