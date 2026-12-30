<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Shared\Lifecycle\Languages;

/**
 * The emails signing up sends, in the visitor's language. Sent at
 * once: the visitor waits for the link. One that fails is logged, and the visitor asks again. The welcome is the
 * shop's to turn off.
 */
final readonly class AccountEmails implements AccountMail
{
    public function __construct(
        private EmailDelivery $delivery,
        private EmailSettingsRepository $settings,
        private Languages $languages,
        private CustomerLanguage $language,
        private AccountLinks $links,
    ) {}

    public function confirm(string $email, string $firstName, string $link, \DateTimeImmutable $until, bool $guestOrders = true, bool $invited = false): void
    {
        // The visitor who asks reads the page's language; an invitation is made in the admin, in the staff's.
        $this->delivery->send($invited ? 'account-invited' : 'account-confirm', $email, $invited ? null : $this->languages->current(), ['first_name' => $firstName, 'link' => $link, 'until' => $until->format(\DATE_ATOM), 'guest_orders' => $guestOrders]);
    }

    public function exists(string $email, string $loginUrl, string $lostPasswordUrl): void
    {
        $this->delivery->send('account-exists', $email, $this->languages->current(), ['login_url' => $loginUrl, 'lost_password_url' => $lostPasswordUrl]);
    }

    public function welcome(int $customerId, string $email, string $firstName, string $accountUrl): void
    {
        if ($this->settings->load()->sends(EmailKind::AccountWelcome)) {
            $this->delivery->send('account-welcome', $email, $this->languages->current(), ['first_name' => $firstName, 'account_url' => $accountUrl, 'lost_password_url' => '', 'customer_id' => $customerId]);
        }
    }

    public function welcomeByStaff(int $customerId, string $email, string $firstName): bool
    {
        return $this->settings->load()->sends(EmailKind::AccountWelcome)
            && $this->delivery->send('account-welcome', $email, $this->language->of($customerId, $email), fn(): array => ['first_name' => $firstName, 'account_url' => $this->links->accountUrl(), 'lost_password_url' => $this->links->lostPasswordUrl(), 'customer_id' => $customerId]);
    }
}
