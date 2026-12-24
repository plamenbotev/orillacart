<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Shared\Domain\Text;

/**
 * What the shop draws in an email, each from its template in emails/parts/, which a theme may replace. By name, with
 * what the shop reads it as.
 */
final class EmailParts
{
    public const string ORDER_ITEMS = 'order-items';
    public const string ORDER_DELIVERY = 'order-delivery';
    public const string ORDER_PAYMENT = 'order-payment';
    public const string ORDER_ADDRESSES = 'order-addresses';
    public const string ORDER_ANSWERS = 'order-answers';
    public const string ORDER_INVOICES = 'order-invoices';
    public const string ORDER_EXTRAS = 'order-extras';
    public const string BACKORDERED = 'backordered-items';
    public const string REFUND_ITEMS = 'refund-items';
    public const string LEGAL = 'legal-texts';
    public const string CART_ITEMS = 'cart-items';
    public const string GIFT_CARD = 'gift-card-code';
    public const string STOCK = 'stock-items';
    public const string CERTIFICATE = 'certificate';
    public const string WITHDRAWAL = 'withdrawal';
    /** An extension's own words, in an email it sends. */
    public const string BODY = 'body';

    /** What every order's email may show. */
    public const array OF_ORDERS = [self::ORDER_ITEMS, self::ORDER_DELIVERY, self::ORDER_PAYMENT, self::ORDER_ADDRESSES, self::ORDER_ANSWERS, self::ORDER_EXTRAS];

    /** @return array{Text, Text} its name, and what it shows */
    public static function described(string $part): array
    {
        return match ($part) {
            self::ORDER_ITEMS => [Text::of('Items and totals'), Text::of('What was ordered, the discounts, shipping, tax and total.')],
            self::ORDER_DELIVERY => [Text::of('Delivery'), Text::of('The shipments with their tracking links, the day of delivery and the pickup point; nothing while there are none.')],
            self::ORDER_PAYMENT => [Text::of('Payment'), Text::of('How the order is paid, how to pay for one that waits, and what the tax office asks for.')],
            self::ORDER_ADDRESSES => [Text::of('Addresses'), Text::of('The billing and the shipping address, beside each other.')],
            self::ORDER_ANSWERS => [Text::of('Answers at checkout'), Text::of('What the customer answered to the shop’s and the extensions’ questions at checkout.')],
            self::ORDER_INVOICES => [Text::of('Invoice links'), Text::of('A link to each invoice and credit note of the order.')],
            self::ORDER_EXTRAS => [Text::of('From extensions'), Text::of('What extensions and plugins add to an order’s emails.')],
            self::BACKORDERED => [Text::of('Items that come later'), Text::of('What of the order was not in stock, and how many.')],
            self::REFUND_ITEMS => [Text::of('Refunded items'), Text::of('Which items the refund is for, and how many.')],
            self::LEGAL => [Text::of('Terms and withdrawal'), Text::of('The terms of sale and the right of withdrawal, as the law asks of a confirmation.')],
            self::CART_ITEMS => [Text::of('Items in the cart'), Text::of('What the customer left in the cart, and its subtotal.')],
            self::GIFT_CARD => [Text::of('Gift card code'), Text::of('The code to spend the card with, and until when.')],
            self::STOCK => [Text::of('Items running low'), Text::of('Each item with its stockroom and what is left of it.')],
            self::CERTIFICATE => [Text::of('Certificate'), Text::of('The certificate’s number, its states and its last day.')],
            self::WITHDRAWAL => [Text::of('The withdrawal'), Text::of('What was declared, by whom, when, and the items.')],
            default => throw new \InvalidArgumentException(\sprintf('There is no part "%s" of an email.', $part)),
        };
    }
}
