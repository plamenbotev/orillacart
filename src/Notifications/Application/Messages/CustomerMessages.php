<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Shared\Domain\Text;

/** The emails to customers that are not about an order: their account, a cart they left, a gift card, a certificate. */
final class CustomerMessages
{
    private const string SITE = '{site_name}';

    /** @return list<EmailMessage> */
    public static function all(): array
    {
        $site = ['site_name' => Text::of('The shop’s name')];
        $name = ['first_name' => Text::of('The customer’s first name')];
        $certificate = ['certificate' => Text::of('The certificate’s number'), 'states' => Text::of('Its states'), 'expires_on' => Text::of('Its last day')];
        $shop = ['shop' => Text::of('The shop')];
        $account = ['account' => Text::of('The customer’s account'), ...$shop];

        return [
            new EmailMessage('account-welcome', EmailKind::AccountWelcome->value, [...$site, ...$name], [...$account, 'password' => Text::of('Where a password is set, when the shop made the account')], [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Your account is ready', self::SITE))
                ->title(Text::of('Welcome, %s', '{first_name}'))
                ->text(Text::of('Your account is ready. In it you follow your orders, download what you bought and keep your addresses for next time.'))
                ->button(Text::of('Go to your account'), 'account')
                ->link(Text::of('Set your password'), 'password'), records: ['customer']),
            new EmailMessage('cart-reminder', EmailKind::CartReminder->value, [...$site, 'cart_total' => Text::of('What the cart comes to'), 'coupon_code' => Text::of('The code of the coupon the reminder offers'), 'coupon_description' => Text::of('What the coupon gives')], ['cart' => Text::of('The cart, as it was left'), ...$shop], [EmailParts::CART_ITEMS], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Your cart is waiting for you', self::SITE))
                ->title(Text::of('Your cart is waiting for you'))
                ->text(Text::of('You left some things in your cart. We kept it for you, so you can pick up where you left off.'))
                ->parts(EmailParts::CART_ITEMS)
                ->text(Text::of('Use the code %1$s at checkout. %2$s The button below puts it in your cart.', '{coupon_code}', '{coupon_description}'))
                ->button(Text::of('Back to your cart'), 'cart')
                ->small(Text::of('You asked us at checkout to remind you of your cart. This is the only reminder we send for it.')), needs: new EmailNeeds(places: ['cart']), records: ['customer']),
            new EmailMessage('back-in-stock', EmailKind::BackInStock->value, [...$site, 'product_name' => Text::of('The product, with its choices')], ['product' => Text::of('The product’s page'), ...$shop], [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] %2$s is back in stock', self::SITE, '{product_name}'))
                ->title(Text::of('It is back in stock'))
                ->text(Text::of('%s is back. Get it before it sells out again.', '{product_name}'))
                ->button(Text::of('See it in the shop'), 'product')
                ->small(Text::of('You asked us to tell you once. We have forgotten your email for it now.')), needs: new EmailNeeds(places: ['product']), records: ['product']),
            new EmailMessage('gift-card', EmailKind::GiftCard->value, [...$site, 'recipient_name' => Text::of('Who it is for'), 'amount' => Text::of('What the card is worth'), 'gift_message' => Text::of('The giver’s message')], $shop, [EmailParts::GIFT_CARD], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] A gift card worth %2$s', self::SITE, '{amount}'))
                ->title(Text::of('A gift card for you'))
                ->text(Text::of('Hello %s,', '{recipient_name}'))
                ->text(Text::of('Here is a gift card worth %s to spend in our shop.', '{amount}'))
                ->quote('gift_message')
                ->parts(EmailParts::GIFT_CARD)
                ->text(Text::of('Enter the code at checkout, in the gift card field. What you do not spend stays on the card for next time.'))
                ->button(Text::of('Go to the shop'), 'shop')
                ->small(Text::of('Keep this email: whoever has the code can spend it.')), needs: new EmailNeeds([EmailParts::GIFT_CARD])),
            new EmailMessage('exemption-approved', EmailKind::ExemptionReviewed->value, [...$site, ...$name, ...$certificate], $account, [EmailParts::CERTIFICATE], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Your tax exemption certificate is approved', self::SITE))
                ->title(Text::of('Your certificate is approved'))
                ->text(Text::of('Hello %s,', '{first_name}'))
                ->text(Text::of('Certificate %s is approved: your orders into its states are no longer taxed.', '{certificate}'))
                ->button(Text::of('Go to your account'), 'account'), records: ['customer']),
            new EmailMessage('exemption-refused', EmailKind::ExemptionReviewed->value, [...$site, ...$name, ...$certificate, 'refusal' => Text::of('Why it was not approved')], $account, [EmailParts::CERTIFICATE], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Your tax exemption certificate was not approved', self::SITE))
                ->title(Text::of('Your certificate was not approved'))
                ->text(Text::of('Hello %s,', '{first_name}'))
                ->text(Text::of('Certificate %s was not approved, so your orders are still taxed.', '{certificate}'))
                ->value('refusal')
                ->button(Text::of('Go to your account'), 'account'), records: ['customer']),
            new EmailMessage('exemption-expiring', EmailKind::ExemptionExpiring->value, [...$site, ...$name, ...$certificate], $account, [EmailParts::CERTIFICATE], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Your tax exemption certificate runs out soon', self::SITE))
                ->title(Text::of('Your certificate runs out soon'))
                ->text(Text::of('Hello %s,', '{first_name}'))
                ->text(Text::of('Certificate %1$s runs out on %2$s. After that day your orders are taxed again; send the new certificate from your account before then.', '{certificate}', '{expires_on}'))
                ->button(Text::of('Go to your account'), 'account'), records: ['customer']),
        ];
    }
}
