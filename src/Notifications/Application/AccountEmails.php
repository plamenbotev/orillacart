<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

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
    ) {}

    public function confirm(string $email, string $firstName, string $link, \DateTimeImmutable $until, bool $guestOrders = true, bool $invited = false): void
    {
        $this->send($email, $invited ? 'account-invited' : 'account-confirm', ['first_name' => $firstName, 'link' => $link, 'until' => $until->format(\DATE_ATOM), 'guest_orders' => $guestOrders]);
    }

    public function exists(string $email, string $loginUrl, string $lostPasswordUrl): void
    {
        $this->send($email, 'account-exists', ['login_url' => $loginUrl, 'lost_password_url' => $lostPasswordUrl]);
    }

    public function welcome(int $customerId, string $email, string $firstName, string $accountUrl): void
    {
        if ($this->settings->load()->sends(EmailKind::AccountWelcome)) {
            $this->send($email, 'account-welcome', ['first_name' => $firstName, 'account_url' => $accountUrl, 'customer_id' => $customerId]);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(string $to, string $name, array $context): void
    {
        try {
            $email = $this->writer->write($name, $to, $this->languages->current(), $context);
        } catch (EmailNotWritten $e) {
            $this->logger->error('The {kind} email could not be written: {message}', ['kind' => $name, 'message' => $e->getMessage(), 'exception' => $e]);

            return;
        }
        if (!$this->mailer->send($email)) {
            $this->logger->warning('The {kind} email was not sent: the mail system refused it.', ['kind' => $name]);
        }
    }
}
