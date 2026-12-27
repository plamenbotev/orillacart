<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Shared\Domain\Text;

/** The emails to the shop that are not about an order it has. */
final class ShopMessages
{
    private const string SITE = '{site_name}';

    /** @return list<EmailMessage> */
    public static function all(): array
    {
        $site = ['site_name' => Text::of('The shop’s name')];

        return [
            new EmailMessage('low-stock', EmailKind::LowStock->value, [...$site, 'new_items' => Text::of('How many ran low since the last email')], ['shop' => Text::of('The shop')], [EmailParts::STOCK], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Stock runs low', self::SITE))
                ->title(Text::of('Stock runs low'))
                ->text(Text::of('These items are at or below the stock you want to hear of. New since the last email: %s', '{new_items}'))
                ->parts(EmailParts::STOCK), needs: new EmailNeeds([EmailParts::STOCK])),
            new EmailMessage('exemption-received', EmailKind::ExemptionReceived->value, [...$site, 'customer_name' => Text::of('The customer’s name'), 'customer_email' => Text::of('Their email')], ['shop' => Text::of('The shop')], [EmailParts::CERTIFICATE], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] A tax exemption certificate to check', self::SITE))
                ->title(Text::of('A tax exemption certificate to check'))
                ->text(Text::of('%1$s (%2$s) sent a certificate, with a copy of it. Their orders are taxed until you approve it.', '{customer_name}', '{customer_email}'))
                ->parts(EmailParts::CERTIFICATE)
                ->text(Text::of('Check it on the customer’s page in Shop → Customers, where the copy is.')), needs: new EmailNeeds([EmailParts::CERTIFICATE]), records: ['customer']),
            new EmailMessage('withdrawal-unmatched', 'withdrawal_unmatched', [...$site, 'order_number' => Text::of('The order’s number')], ['shop' => Text::of('The shop')], [EmailParts::WITHDRAWAL], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] A withdrawal without an order', self::SITE))
                ->title(Text::of('A withdrawal without an order'))
                ->text(Text::of('A customer sent this withdrawal, and no open order has this number and email. They may have mistyped one, or the order is cancelled, refunded or withdrawn from already.'))
                ->parts(EmailParts::WITHDRAWAL)
                ->text(Text::of('Look for the order in Shop → Orders. If there is one, the withdrawal counts from when it was sent. An answer to this email goes to the customer.')), needs: new EmailNeeds([EmailParts::WITHDRAWAL])),
        ];
    }
}
