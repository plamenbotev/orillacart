<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\Emails;
use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Shared\Domain\Locale;
use OrillaCart\Shared\View\HtmlCleaner;
use Psr\Log\LoggerInterface;

/**
 * Email from add-ons (design 61): the body, cleaned as a product block is, inside the shop's email layout, from
 * the shop's address, in the reader's language or the site's; sent as the shop's own emails are sent.
 */
final readonly class ExtensionEmails implements Emails
{
    public const int MAX_SUBJECT = 200;
    public const int MAX_BODY = 64 * 1024;

    public function __construct(
        private EmailWriter $writer,
        private Mailer $mailer,
        private HtmlCleaner $cleaner,
        private LoggerInterface $logger,
        private AddOnEmailParts $parts,
        private EmailLookRepository $looks,
    ) {}

    public function check(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): void
    {
        self::checked($to, $subject, $html, $replyTo, $language);
    }

    public function send(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): bool
    {
        [$to, $subject] = self::checked($to, $subject, $html, $replyTo, $language);
        try {
            $email = $this->writer->write(EmailMessages::EXTENSION, $to, $language, ['subject' => $subject, 'body' => $this->cleaner->clean($html)], EmailRegarding::replyTo($replyTo === null ? null : trim($replyTo)));
        } catch (EmailNotWritten $e) {
            $this->logger->error('An extension\'s email could not be written: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return false;
        }
        if (!$this->mailer->send($email)) {
            // Without the address: a log is no place for a customer's.
            $this->logger->warning('An extension\'s email was not sent: the mail system refused it.');

            return false;
        }

        return true;
    }

    public function drawn(EmailPart $part, ShownEmail $email): string
    {
        try {
            return $this->parts->html($part, $email, $this->looks->load());
        } catch (EmailRuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    /**
     * What an email must be before it is written.
     *
     * @return array{string, string} the address and the subject, as they are sent
     *
     * @throws \InvalidArgumentException for an address that is none, a subject of no or too many characters, a body too large, a language that is no locale
     */
    private static function checked(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): array
    {
        $to = trim($to);
        if (filter_var($to, \FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an email address.', $to));
        }
        $subject = trim(preg_replace('/\s+/', ' ', $subject) ?? $subject);
        if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT) {
            throw new \InvalidArgumentException(\sprintf('An email\'s subject is one line, up to %d characters.', self::MAX_SUBJECT));
        }
        if (\strlen($html) > self::MAX_BODY) {
            throw new \InvalidArgumentException(\sprintf('An email\'s body is at most %d KB.', intdiv(self::MAX_BODY, 1024)));
        }
        if ($replyTo !== null && filter_var(trim($replyTo), \FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an email address to reply to.', $replyTo));
        }
        if ($language !== null) {
            Locale::asked($language);
        }

        return [$to, $subject];
    }
}
