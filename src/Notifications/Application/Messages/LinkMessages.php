<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Shared\Domain\Text;

/**
 * The emails that answer what someone typed on a page, always sent. Anyone can type any address, so none of them names
 * what was typed beside it, but the acknowledgements of a withdrawal: they go to the address of an order that was found.
 */
final class LinkMessages
{
    private const string SITE = '{site_name}';

    /** @return list<EmailMessage> */
    public static function all(): array
    {
        $site = ['site_name' => Text::of('The shop’s name')];
        $until = ['until' => Text::of('How long the link works')];
        $link = static fn(Text $to): array => ['link' => $to, 'shop' => Text::of('The shop')];
        $order = ['order_number' => Text::of('The order’s number')];

        return [
            new EmailMessage('account-confirm', 'account_confirm', [...$site, ...$until, 'guest_orders' => Text::of('That orders placed before come with the account')], $link(Text::of('Where the account is made')), [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Make your account', self::SITE))
                ->title(Text::of('Make your account'))
                ->text(Text::of('Choose your password to make your account.'))
                ->value('guest_orders')
                ->button(Text::of('Choose your password'), 'link')
                ->small(Text::of('The link works until %s. If you did not ask for an account, ignore this email.', '{until}')), needs: new EmailNeeds(places: ['link'])),
            new EmailMessage('account-invited', 'account_confirm', [...$site, ...$until, 'guest_orders' => Text::of('That orders placed before come with the account')], $link(Text::of('Where the account is made')), [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Make your account', self::SITE))
                ->title(Text::of('Make your account'))
                ->text(Text::of('The shop invites you to make an account with it. Choose your password to make it.'))
                ->value('guest_orders')
                ->button(Text::of('Choose your password'), 'link')
                ->small(Text::of('The link works until %s. If you do not want an account, ignore this email.', '{until}')), needs: new EmailNeeds(places: ['link'])),
            new EmailMessage('account-exists', 'account_exists', $site, ['login' => Text::of('Where the customer logs in'), 'password' => Text::of('Where a new password is set'), 'shop' => Text::of('The shop')], [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] You have an account already', self::SITE))
                ->title(Text::of('You have an account already'))
                ->text(Text::of('Someone asked for an account with this email, which has one. Log in to it, or set a new password if you forgot yours.'))
                ->button(Text::of('Log in'), 'login')
                ->link(Text::of('Set a new password'), 'password')
                ->small(Text::of('If it was not you, ignore this email: nothing changed.')), needs: new EmailNeeds(places: ['login', 'password'])),
            new EmailMessage('email-confirmation', 'email_confirmation', [...$site, 'hours' => Text::of('How many hours the link works')], $link(Text::of('Where the email is confirmed')), [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Confirm your email to order', self::SITE))
                ->title(Text::of('Confirm your email'))
                ->text(Text::of('Someone, we hope you, is placing an order with this email. Follow the link to confirm the email is yours.'))
                ->button(Text::of('Confirm my email'), 'link')
                ->small(Text::of('The link works on any device, for %s hours. Then go back to where you filled in your order and place it. If you are not ordering, ignore this email: nothing changes.', '{hours}')), needs: new EmailNeeds(places: ['link'])),
            new EmailMessage('newsletter-confirm', 'newsletter_confirm', $site, $link(Text::of('Where the sign-up is confirmed')), [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] Confirm your newsletter sign-up', self::SITE))
                ->title(Text::of('Confirm your sign-up'))
                ->text(Text::of('Someone, we hope you, signed this address up for our newsletter. Confirm it, and the newsletter comes to you.'))
                ->button(Text::of('Confirm my sign-up'), 'link')
                ->small(Text::of('If you did not sign up, ignore this email: you will not hear from us.')), needs: new EmailNeeds(places: ['link'])),
            new EmailMessage('withdrawal-link', 'withdrawal_link', [...$site, ...$order], $link(Text::of('Where the items are named')), [EmailParts::WITHDRAWAL], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] We received your withdrawal from order #%2$s', self::SITE, '{order_number}'))
                ->title(Text::of('We received your withdrawal'))
                ->text(Text::of('This confirms the withdrawal you sent us. Keep it: it says what you declared and when.'))
                ->parts(EmailParts::WITHDRAWAL)
                ->text(Text::of('You need do nothing more to withdraw. To help us find the right items, you can choose them from the order.'))
                ->button(Text::of('Choose the items'), 'link')
                ->small(Text::of('The link works for 7 days. If you did not send this withdrawal, it lets you tell us so.')), needs: new EmailNeeds([EmailParts::WITHDRAWAL], ['link'])),
            new EmailMessage('withdrawal-to-confirm', 'withdrawal_received', [...$site, ...$order], $link(Text::of('Where the customer says it was them')), [EmailParts::WITHDRAWAL], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] We received your withdrawal from order #%2$s', self::SITE, '{order_number}'))
                ->title(Text::of('We received your withdrawal'))
                ->text(Text::of('This confirms the withdrawal you sent us. Keep it: it says what you declared and when.'))
                ->parts(EmailParts::WITHDRAWAL)
                ->text(Text::of('We refund you within 14 days of today, once the goods are back with us or you show they are on their way. Send them back within 14 days.'))
                ->text(Text::of('You need do nothing more to withdraw. It helps us to handle it faster if you tell us that it was you.'))
                ->button(Text::of('Tell us whether it was you'), 'link')
                ->small(Text::of('The link works for 7 days. If you did not send this withdrawal, it lets you tell us so.')), needs: new EmailNeeds([EmailParts::WITHDRAWAL], ['link'])),
            new EmailMessage('withdrawal-not-found', 'withdrawal_not_found', [...$site, ...$order, 'asked_at' => Text::of('When it was sent')], ['shop' => Text::of('The shop')], [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%s] We could not find the order you withdraw from', self::SITE))
                ->title(Text::of('We could not find the order'))
                ->text(Text::of('We received a withdrawal from order #%1$s on %2$s, sent with this email address. No open order has this number and this address.', '{order_number}', '{asked_at}'))
                ->text(Text::of('Check the number, and that you ordered with this address, then send the withdrawal again. If you cannot find them, answer this email with your name and what you ordered: we were told of your withdrawal and when you sent it.'))
                ->small(Text::of('If the order was cancelled or refunded, or you withdrew from it before, there is nothing left to do. If you did not send this, ignore this email.')), needs: new EmailNeeds(values: ['order_number', 'asked_at'])),
            new EmailMessage('withdrawal-received', 'withdrawal_received', [...$site, ...$order], ['shop' => Text::of('The shop')], [EmailParts::WITHDRAWAL], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] We received your withdrawal from order #%2$s', self::SITE, '{order_number}'))
                ->title(Text::of('We received your withdrawal'))
                ->text(Text::of('This confirms the withdrawal you sent us. Keep it: it says what you declared and when.'))
                ->parts(EmailParts::WITHDRAWAL)
                ->text(Text::of('We refund you within 14 days of today, once the goods are back with us or you show they are on their way. Send them back within 14 days.'))
                ->small(Text::of('If you did not send this withdrawal, answer this email.')), needs: new EmailNeeds([EmailParts::WITHDRAWAL])),
        ];
    }
}
