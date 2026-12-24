<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Shared\Domain\Text;

/** The emails about an order: to its customer, and to the shop. */
final class OrderMessages
{
    private const string SITE = '{site_name}';
    private const string NUMBER = '{order_number}';

    /** @return list<EmailMessage> */
    public static function all(): array
    {
        return [...self::toCustomers(), ...self::toShop()];
    }

    /** @return list<EmailMessage> */
    private static function toCustomers(): array
    {
        return [
            self::customer(EmailKind::OrderReceived, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] We received your order #%2$s', self::SITE, self::NUMBER))
                ->title(Text::of('Thank you for your order'))
                ->text(Text::of('We have your order and will start on it as soon as your payment arrives.'))
                ->text(Text::of('Would you rather pay another way?'))
                ->link(Text::of('Pay now'), 'pay'), needs: new EmailNeeds([EmailParts::ORDER_ITEMS, EmailParts::ORDER_PAYMENT, EmailParts::LEGAL])),
            self::customer(EmailKind::OrderProcessing, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s is confirmed', self::SITE, self::NUMBER))
                ->title(Text::of('Your order is confirmed'))
                ->text(Text::of('Thank you. We are preparing your order now.')), needs: new EmailNeeds([EmailParts::ORDER_ITEMS, EmailParts::LEGAL])),
            self::customer(EmailKind::OrderBackordered, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Some items of order #%2$s come later', self::SITE, self::NUMBER))
                ->title(Text::of('Some items come later'))
                ->text(Text::of('We did not have all of your order in stock. These items are on backorder; we send them as soon as they arrive:'))
                ->parts(EmailParts::BACKORDERED), parts: [EmailParts::BACKORDERED]),
            self::customer(EmailKind::TrackingAdded, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Follow your order #%2$s', self::SITE, self::NUMBER))
                ->title(Text::of('Your shipment is on its way'))
                ->text(Text::of('Your order, or part of it, has a shipment. From here you can follow it on its way to you.'))
                ->value('shipment')
                ->button(Text::of('Follow the shipment'), 'tracking'), values: ['shipment' => Text::of('The shipment and its courier')], places: ['tracking' => Text::of('The courier’s page of the shipment')]),
            self::customer(EmailKind::OrderShipped, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s is on its way', self::SITE, self::NUMBER))
                ->title(Text::of('Your order is on its way'))
                ->text(Text::of('We have sent your order.'))),
            self::customer(EmailKind::ReadyForPickup, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s is ready to collect', self::SITE, self::NUMBER))
                ->title(Text::of('Your order is ready to collect'))
                ->text(Text::of('Your order waits for you at:'))
                ->quote('pickup_point'), values: ['pickup_point' => Text::of('Where the customer collects it')], needs: new EmailNeeds(values: ['pickup_point'])),
            self::customer(EmailKind::OrderCompleted, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s is complete', self::SITE, self::NUMBER))
                ->title(Text::of('Your order is complete'))
                ->text(Text::of('Thank you for shopping with us.'))),
            self::customer(EmailKind::PaymentReminder, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s waits for your payment', self::SITE, self::NUMBER))
                ->title(Text::of('Your order waits for your payment'))
                ->text(Text::of('We are keeping your order for you. As soon as your payment arrives, we start on it.'))
                ->text(Text::of('Would you rather pay another way?'))
                ->link(Text::of('Pay now'), 'pay'), needs: new EmailNeeds([EmailParts::ORDER_PAYMENT])),
            self::customer(EmailKind::OrderCancelled, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s was cancelled', self::SITE, self::NUMBER))
                ->title(Text::of('Your order was cancelled'))
                ->text(Text::of('Your order was cancelled. If you did not expect this, please reply to this email.'))),
            self::customer(EmailKind::OrderFailed, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] The payment for order #%2$s failed', self::SITE, self::NUMBER))
                ->title(Text::of('Your payment did not go through'))
                ->text(Text::of('The payment for your order failed. You can try again, with the same or another way to pay, as long as the items are in stock.'))
                ->button(Text::of('Pay now'), 'pay'), needs: new EmailNeeds(places: ['pay'])),
            self::refund('order-refunded', static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Your order #%2$s was refunded', self::SITE, self::NUMBER))
                ->title(Text::of('Your order was refunded'))),
            self::refund('order-refunded-in-part', static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] We refunded part of your order #%2$s', self::SITE, self::NUMBER))
                ->title(Text::of('Part of your order was refunded'))),
            self::customer(EmailKind::CustomerNote, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] A note about your order #%2$s', self::SITE, self::NUMBER))
                ->title(Text::of('A note about your order'))
                ->quote('note'), values: ['note' => Text::of('The shop’s note')], needs: new EmailNeeds(values: ['note'])),
            new EmailMessage(
                self::name(EmailKind::ReceiptLink),
                EmailKind::ReceiptLink->value,
                self::values(),
                self::places(),
                [...EmailParts::OF_ORDERS, EmailParts::ORDER_INVOICES],
                static fn(EmailDraft $email): EmailDraft => $email
                    ->subject(Text::of('[%1$s] The link to your order #%2$s', self::SITE, self::NUMBER))
                    ->title(Text::of('Your order'))
                    ->text(Text::of('Here is a new link to your order. It works for 90 days.'))
                    ->button(Text::of('See your order'), 'order')
                    ->small(Text::of('If you did not ask for it, ignore this email.')),
                needs: new EmailNeeds(places: ['order']),
                records: ['order', 'customer'],
            ),
        ];
    }

    /** @return list<EmailMessage> */
    private static function toShop(): array
    {
        return [
            self::shop(EmailKind::NewOrder, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] New order #%2$s from %3$s %4$s', self::SITE, self::NUMBER, '{first_name}', '{last_name}'))
                ->title(Text::of('New order #%s', self::NUMBER))
                ->value('payment_state')
                ->text(Text::of('Customer note: %s', '{order_note}')), [
                    'payment_state' => Text::of('Whether the order is paid, in words'),
                    'order_note' => Text::of('The customer’s note'),
                ], new EmailNeeds([EmailParts::ORDER_ITEMS])),
            self::shop(EmailKind::OrderAttention, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Order #%2$s needs your attention', self::SITE, self::NUMBER))
                ->title(Text::of('Order #%s needs your attention', self::NUMBER))
                ->quote('attention', '#fcf0f1')
                ->text(Text::of('Look at the order, then mark it as handled on its page.')), ['attention' => Text::of('What needs attention')], new EmailNeeds(values: ['attention'])),
            self::shop(EmailKind::PaymentFailed, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] The payment for order #%2$s failed', self::SITE, self::NUMBER))
                ->title(Text::of('The payment for order #%s failed', self::NUMBER))
                ->text(Text::of('The customer was told, and can pay again from their receipt while the items are in stock.'))),
            self::shop(EmailKind::RefundMade, static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Order #%2$s was refunded', self::SITE, self::NUMBER))
                ->title(Text::of('Order #%s was refunded', self::NUMBER))
                ->value('refund_made')
                ->parts(EmailParts::REFUND_ITEMS), [
                    'refund_made' => Text::of('How much went back, in words'),
                    'refund_amount' => Text::of('The amount refunded'),
                ], parts: [EmailParts::REFUND_ITEMS]),
        ];
    }

    /**
     * An email to the order's customer: what it says first, then the order.
     *
     * @param \Closure(EmailDraft): EmailDraft $says
     * @param array<string, Text>             $values      beside those of every order
     * @param array<string, Text>             $places
     * @param list<string>                    $parts
     */
    private static function customer(EmailKind $kind, \Closure $says, array $values = [], array $places = [], array $parts = [], EmailNeeds $needs = new EmailNeeds(), ?string $name = null): EmailMessage
    {
        $legal = \in_array(EmailParts::LEGAL, $needs->parts, true) ? [EmailParts::LEGAL] : [];

        return new EmailMessage(
            $name ?? self::name($kind),
            $kind->value,
            [...self::values(), ...$values],
            [...self::places(), ...$places],
            [...EmailParts::OF_ORDERS, EmailParts::ORDER_INVOICES, ...$parts, ...$legal],
            static fn(EmailDraft $email): EmailDraft => self::details($says($email))
                ->link(Text::of('See your order online'), 'order')
                ->parts(EmailParts::ORDER_INVOICES, ...$legal),
            $needs,
            ['order', 'customer'],
        );
    }

    /** @param \Closure(EmailDraft): EmailDraft $says */
    private static function refund(string $name, \Closure $says): EmailMessage
    {
        return self::customer(
            EmailKind::OrderRefunded,
            static fn(EmailDraft $email): EmailDraft => $says($email)->value('refund')->parts(EmailParts::REFUND_ITEMS),
            ['refund' => Text::of('How much went back and how, in words'), 'refund_amount' => Text::of('The amount refunded')],
            parts: [EmailParts::REFUND_ITEMS],
            name: $name,
        );
    }

    /**
     * @param \Closure(EmailDraft): EmailDraft $says
     * @param array<string, Text>             $values
     * @param list<string>                    $parts
     */
    private static function shop(EmailKind $kind, \Closure $says, array $values = [], EmailNeeds $needs = new EmailNeeds(), array $parts = []): EmailMessage
    {
        return new EmailMessage(self::name($kind), $kind->value, [...self::values(), ...$values], ['shop' => Text::of('The shop')], [...EmailParts::OF_ORDERS, ...$parts], static fn(EmailDraft $email): EmailDraft => self::details($says($email)), $needs, records: ['order', 'customer']);
    }

    /** The order under what its email says. */
    private static function details(EmailDraft $email): EmailDraft
    {
        return $email->heading(Text::of('Order #%s', self::NUMBER))->parts(...EmailParts::OF_ORDERS);
    }

    /** @return array<string, Text> */
    private static function values(): array
    {
        return [
            'site_name' => Text::of('The shop’s name'),
            'order_number' => Text::of('The order’s number'),
            'order_date' => Text::of('When it was placed'),
            'order_total' => Text::of('What it comes to'),
            'first_name' => Text::of('The customer’s first name'),
            'last_name' => Text::of('The customer’s last name'),
            'payment_name' => Text::of('The way of paying'),
            'shipping_name' => Text::of('The way of shipping'),
        ];
    }

    /** @return array<string, Text> */
    private static function places(): array
    {
        return ['order' => Text::of('The order’s page'), 'pay' => Text::of('Where the order is paid'), 'shop' => Text::of('The shop')];
    }

    private static function name(EmailKind $kind): string
    {
        return str_replace('_', '-', $kind->value);
    }
}
