<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Shared\Domain\Text;

/**
 * The emails that bring a link someone asked for, always sent. Anyone can type any address, so none of them names what
 * was typed beside it.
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
            new EmailMessage('withdrawal-link', 'withdrawal_link', [...$site, ...$order, 'asked_at' => Text::of('When it was asked for')], $link(Text::of('Where the withdrawal is made')), [], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] Withdraw from order #%2$s', self::SITE, '{order_number}'))
                ->title(Text::of('Withdraw from your order'))
                ->text(Text::of('Someone, we hope you, asked on %1$s to withdraw from order #%2$s. Follow the link to choose what you withdraw from and confirm it: the withdrawal counts as sent when it was asked for.', '{asked_at}', '{order_number}'))
                ->button(Text::of('Withdraw from the order'), 'link')
                ->small(Text::of('The link works for 7 days. If you did not ask, ignore this email: nothing changes.')), needs: new EmailNeeds(places: ['link'])),
            new EmailMessage('withdrawal-received', 'withdrawal_received', [...$site, ...$order], ['shop' => Text::of('The shop')], [EmailParts::WITHDRAWAL], static fn(EmailDraft $email): EmailDraft => $email
                ->subject(Text::of('[%1$s] We received your withdrawal from order #%2$s', self::SITE, '{order_number}'))
                ->title(Text::of('We received your withdrawal'))
                ->text(Text::of('This confirms the withdrawal you sent us. Keep it: it says what you declared and when.'))
                ->parts(EmailParts::WITHDRAWAL)
                ->text(Text::of('We refund you within 14 days of today, once the goods are back with us or you show they are on their way. Send them back within 14 days.')), needs: new EmailNeeds([EmailParts::WITHDRAWAL])),
        ];
    }
}
