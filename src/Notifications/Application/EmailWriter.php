<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Invoicing\Application\ShopEmail;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Shared\Lifecycle\Languages;

/**
 * Writes an email of the shop's (EmailMessages), in the reader's language and from the shop's sender, as HTML and as
 * plain text. Whatever it is about, it knows site_name, site_url and lang (the reader's language, such as de-DE), and
 * unsubscribe_url for a reader on the newsletter.
 */
final readonly class EmailWriter implements ShopEmail
{
    public function __construct(
        private EmailComposer $composer,
        private EmailSettingsRepository $settings,
        private Site $site,
        private Languages $languages,
        private EmailPreviews $previews,
        private ?UnsubscribeLinks $unsubscribe = null,
    ) {}

    /**
     * @param string|EmailMessage                                  $name      the email, as EmailMessages has it: "order-shipped"; or an add-on's
     * @param string|null                                          $locale    the reader's language; null for the site's
     * @param array<string, mixed>|\Closure(): array<string, mixed> $context   a closure is called in the reader's language,
     *                                                                         so the pages it links to are in it
     * @param EmailRegarding|null                                  $regarding the order it is of, where replies go
     *
     * @throws EmailNotWritten a template of its failed: trying again fails the same way
     */
    public function write(string|EmailMessage $name, string $to, ?string $locale, array|\Closure $context, ?EmailRegarding $regarding = null): Email
    {
        $message = $name instanceof EmailMessage ? $name : EmailMessages::get($name);
        $settings = $this->settings->load();
        $trial = $this->previews->trial();
        $locale = $trial->locale ?? $locale;
        try {
            [$subject, $body] = $this->languages->in($locale, function () use ($message, $to, $locale, $context, $trial): array {
                $context = ($context instanceof \Closure ? $context() : $context)
                    + ['site_name' => $this->site->name(), 'site_url' => $this->site->url(), 'lang' => str_replace('_', '-', $locale ?? $this->languages->site())];
                // A reader subscribed to the newsletter can leave it from any of the shop's emails.
                // A preview shows where the link goes without giving away the customer's.
                $context += ['unsubscribe_url' => match (true) {
                    $to === $this->shopAddress() => null,
                    $trial !== null => $this->unsubscribe === null ? null : $this->site->url(),
                    default => $this->unsubscribe?->for($to),
                }];

                return $this->composer->compose($message, $context);
            });
        } catch (\Throwable $e) {
            throw new EmailNotWritten(\sprintf('The %s email could not be written: %s', $message->kind, $e->getMessage()), previous: $e);
        }

        return new Email(
            $to,
            $subject,
            $body,
            PlainText::fromHtml($body),
            $settings->fromName ?? $this->site->name(),
            $settings->fromAddress ?? $this->site->adminEmail(),
            $regarding?->replyTo,
            $message->kind,
            $regarding?->orderNumber,
            subscribers: $regarding?->subscribers,
        );
    }

    /** Where the shop's own emails go. */
    public function shopAddress(): string
    {
        return $this->settings->load()->shopAddress ?? $this->site->adminEmail();
    }
}
