<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Shared\Lifecycle\Languages;
use Psr\Log\LoggerInterface;

/**
 * The emails signing up sends, in the visitor's language. Sent at
 * once: the visitor waits for the link. One that fails is logged, and the visitor asks again. The welcome is the
 * shop's to turn off.
 */
final readonly class AccountEmails implements AccountMail
{
    public function __construct(
        private EmailWriter $writer,
        private Mailer $mailer,
        private EmailSettingsRepository $settings,
        private Languages $languages,
        private LoggerInterface $logger,
        private CustomerLanguage $language,
        private AccountLinks $links,
    ) {}

    public function confirm(string $email, string $firstName, string $link, \DateTimeImmutable $until, bool $guestOrders = true, bool $invited = false): void
    {
        // The visitor who asks reads the page's language; an invitation is made in the admin, in the staff's.
        $this->send($invited ? null : $this->languages->current(), $email, $invited ? 'account-invited' : 'account-confirm', ['first_name' => $firstName, 'link' => $link, 'until' => $until->format(\DATE_ATOM), 'guest_orders' => $guestOrders]);
    }

    public function exists(string $email, string $loginUrl, string $lostPasswordUrl): void
    {
        $this->send($this->languages->current(), $email, 'account-exists', ['login_url' => $loginUrl, 'lost_password_url' => $lostPasswordUrl]);
    }

    public function welcome(int $customerId, string $email, string $firstName, string $accountUrl): void
    {
        if ($this->settings->load()->sends(EmailKind::AccountWelcome)) {
            $this->send($this->languages->current(), $email, 'account-welcome', ['first_name' => $firstName, 'account_url' => $accountUrl, 'lost_password_url' => '', 'customer_id' => $customerId]);
        }
    }

    public function welcomeByStaff(int $customerId, string $email, string $firstName): bool
    {
        return $this->settings->load()->sends(EmailKind::AccountWelcome)
            && $this->send($this->language->of($customerId, $email), $email, 'account-welcome', fn(): array => ['first_name' => $firstName, 'account_url' => $this->links->accountUrl(), 'lost_password_url' => $this->links->lostPasswordUrl(), 'customer_id' => $customerId]);
    }

    /**
     * @param string|null                                          $locale  the reader's language; null for the site's
     * @param array<string, mixed>|\Closure(): array<string, mixed> $context called in that language
     */
    private function send(?string $locale, string $to, string $name, array|\Closure $context): bool
    {
        try {
            $email = $this->writer->write($name, $to, $locale, $context);
        } catch (EmailNotWritten $e) {
            $this->logger->error('The {kind} email could not be written: {message}', ['kind' => $name, 'message' => $e->getMessage(), 'exception' => $e]);

            return false;
        }
        if (!$this->mailer->send($email)) {
            $this->logger->warning('The {kind} email was not sent: the mail system refused it.', ['kind' => $name]);

            return false;
        }

        return true;
    }
}
