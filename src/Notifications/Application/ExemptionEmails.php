<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Tax\Application\Dto\TaxExemptionView;
use OrillaCart\Tax\Application\ExemptionMail;
use Psr\Log\LoggerInterface;

/**
 * The emails about tax exemption certificates: to the shop when one comes, to the customer when the shop checked
 * it and a month before it runs out, in the customer's language.
 */
final readonly class ExemptionEmails implements ExemptionMail
{
    public function __construct(
        private EmailWriter $writer,
        private Mailer $mailer,
        private EmailSettingsRepository $settings,
        private AccountLinks $links,
        private LoggerInterface $logger,
        private CustomerLanguage $language,
    ) {}

    public function received(TaxExemptionView $exemption, string $customerName, string $customerEmail): void
    {
        $this->send(EmailKind::ExemptionReceived, 'exemption-received', $this->writer->shopAddress(), null, ['customer' => ['name' => $customerName, 'email' => $customerEmail], 'customer_id' => $exemption->customerId, 'exemption' => self::context($exemption)], $customerEmail);
    }

    public function reviewed(TaxExemptionView $exemption, string $email, string $firstName): void
    {
        $this->send(EmailKind::ExemptionReviewed, $exemption->status === 'approved' ? 'exemption-approved' : 'exemption-refused', $email, $this->language->of($exemption->customerId, $email), fn(): array => ['first_name' => $firstName, 'account_url' => $this->links->accountUrl(), 'customer_id' => $exemption->customerId, 'exemption' => self::context($exemption)]);
    }

    public function expiring(TaxExemptionView $exemption, string $email, string $firstName): void
    {
        $this->send(EmailKind::ExemptionExpiring, 'exemption-expiring', $email, $this->language->of($exemption->customerId, $email), fn(): array => ['first_name' => $firstName, 'account_url' => $this->links->accountUrl(), 'customer_id' => $exemption->customerId, 'exemption' => self::context($exemption)]);
    }

    /** @return array<string, mixed> */
    private static function context(TaxExemptionView $exemption): array
    {
        return ['certificate' => $exemption->certificate, 'regions' => $exemption->regions, 'expires_on' => $exemption->expiresOn, 'status' => $exemption->status, 'refusal' => $exemption->refusal, 'reason' => $exemption->reason];
    }

    /**
     * @param array<string, mixed>|\Closure(): array<string, mixed> $context called in the reader's language, for the pages it links to
     */
    private function send(EmailKind $kind, string $name, string $to, ?string $locale, array|\Closure $context, ?string $replyTo = null): void
    {
        if (!$this->settings->load()->sends($kind)) {
            return;
        }
        try {
            $email = $this->writer->write($name, $to, $locale, $context, EmailRegarding::replyTo($replyTo));
        } catch (EmailNotWritten $e) {
            $this->logger->error('The {kind} email could not be written: {message}', ['kind' => $kind->value, 'message' => $e->getMessage(), 'exception' => $e]);

            return;
        }
        if (!$this->mailer->send($email)) {
            $this->logger->warning('The {kind} email was not sent: the mail system refused it.', ['kind' => $kind->value]);
        }
    }
}
