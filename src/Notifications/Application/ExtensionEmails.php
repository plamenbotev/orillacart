<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\Emails;
use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Notifications\Application\Dto\SubscriberMail;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Shared\Domain\Locale;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\View\HtmlCleaner;

/**
 * Email from add-ons (design 61): the body, cleaned as a product block is, inside the shop's email layout, from
 * the shop's address, in the reader's language or the site's; sent as the shop's own emails are sent.
 */
final readonly class ExtensionEmails implements Emails
{
    public const int MAX_SUBJECT = 200;
    public const int MAX_BODY = 64 * 1024;

    private ?SubscriberMail $subscribers;

    public function __construct(
        private EmailDelivery $delivery,
        private HtmlCleaner $cleaner,
        private AddOnEmailParts $parts,
        private EmailLookRepository $looks,
        private EditableEmails $editable,
        private Translations $words,
        private LaidOutEmails $laidOut,
        private Site $site,
    ) {
        $this->subscribers = null;
    }

    public function forSubscribers(?string $ifSkipped = null, array $arguments = []): self
    {
        return clone($this, ['subscribers' => SubscriberMail::from($ifSkipped, $arguments)]);
    }

    public function check(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): void
    {
        self::checked($to, $subject, $html, $replyTo, $language);
    }

    public function send(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): bool
    {
        [$to, $subject] = self::checked($to, $subject, $html, $replyTo, $language);

        return $this->delivery->send(EmailMessages::EXTENSION, $to, $language, ['subject' => $subject, 'body' => $this->cleaner->clean($html)], $this->replies($replyTo));
    }

    public function sendOwn(string $id, string $to, array $values = [], ?string $replyTo = null, ?string $language = null): bool
    {
        $email = $this->editable->declared($id) ?? throw new \InvalidArgumentException(\sprintf('No email "%s" is declared.', $id));
        $to = self::address($to, $replyTo, $language);
        try {
            return $this->delivery->send($this->editable->message($email), $to, $language, $this->editable->context($email, $values), $this->replies($replyTo));
        } catch (EmailRuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    public function checkOwn(OwnEmail $email, string $to, array $values = [], ?string $replyTo = null, ?string $language = null): void
    {
        self::address($to, $replyTo, $language);
        try {
            $this->editable->context($email, $values);
            $this->editable->message($email)->draft($this->words);
        } catch (EmailRuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    public function laidOut(string $id): ?string
    {
        return $this->laidOut->subject(EmailMessage::ADD_ON . $id);
    }

    public function layoutUrl(string $id): string
    {
        return $this->site->emailEditorUrl(EmailMessage::ADD_ON . $id);
    }

    public function forgetOwn(string $id): void
    {
        $this->laidOut->forget(EmailMessage::ADD_ON . $id);
    }

    public function shopAddress(): string
    {
        return $this->delivery->shopAddress();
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
        $to = self::address($to, $replyTo, $language);
        $subject = trim(preg_replace('/\s+/', ' ', $subject) ?? $subject);
        if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT) {
            throw new \InvalidArgumentException(\sprintf('An email\'s subject is one line, up to %d characters.', self::MAX_SUBJECT));
        }
        if (\strlen($html) > self::MAX_BODY) {
            throw new \InvalidArgumentException(\sprintf('An email\'s body is at most %d KB.', intdiv(self::MAX_BODY, 1024)));
        }

        return [$to, $subject];
    }

    /**
     * Whom it is to, as it is sent.
     *
     * @throws \InvalidArgumentException for an address that is none, to or to reply to, or a language that is no locale
     */
    private static function address(string $to, ?string $replyTo, ?string $language): string
    {
        $to = trim($to);
        if (filter_var($to, \FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an email address.', $to));
        }
        if ($replyTo !== null && filter_var(trim($replyTo), \FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an email address to reply to.', $replyTo));
        }
        if ($language !== null) {
            Locale::asked($language);
        }

        return $to;
    }

    private function replies(?string $to): EmailRegarding
    {
        return EmailRegarding::replyTo($to === null ? null : trim($to), $this->subscribers);
    }
}
