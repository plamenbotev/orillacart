<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * What the shop announces, once it is saved, with what a handler is given (OnEvent). Each is also the WordPress action
 * "orillacart_" and its value. Since version 39.
 */
enum ShopEvent: string
{
    /** int $order */
    case OrderPlaced = 'order_placed';
    /** int $order */
    case OrderPaid = 'order_paid';
    /** int $order, string $status, string $previous */
    case OrderStatusChanged = 'order_status_changed';
    /** int $order: its items, its customer's details or whose order it is */
    case OrderChanged = 'order_changed';
    /** int $order, string $amount, bool $inFull */
    case OrderRefunded = 'order_refunded';
    /** int $order, string $note, bool $forCustomer */
    case OrderNoteAdded = 'order_note_added';
    /** int $order, string $reason */
    case OrderNeedsAttention = 'order_needs_attention';
    /** int $order */
    case OrderDeleted = 'order_deleted';
    /** int $order, string $platform: a buyer placed the order an AI agent prepared */
    case AgentCheckoutCompleted = 'agent_checkout_completed';
    /** int $product */
    case ProductChanged = 'product_changed';
    /** int $product, ?int $customer: not for pages a page cache serves */
    case ProductViewed = 'product_viewed';
    /** array $products, array $variations, array $options: their ids */
    case CatalogItemsRemoved = 'catalog_items_removed';
    /** string $item (product:12, variation:30, option:7), ?int $before, ?int $after: how many could be sold, null for no limit */
    case StockChanged = 'stock_changed';
    /** array $scopes: before and after */
    case PriceRulesChanged = 'price_rules_changed';
    /** int $taxGroup */
    case TaxRatesChanged = 'tax_rates_changed';
    /** array $now, array $before */
    case SettingsChanged = 'settings_changed';
    /** int $product, ?int $variation, int $added, ?int $customer */
    case CartItemAdded = 'cart_item_added';
    /** int $product, ?int $variation, int $quantity, int $previous, ?int $customer */
    case CartItemChanged = 'cart_item_changed';
    /** int $product, ?int $variation, int $quantity, ?int $customer */
    case CartItemRemoved = 'cart_item_removed';
}
