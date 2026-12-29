<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailContentView;
use OrillaCart\Notifications\Application\Dto\EmailItemView;
use OrillaCart\Notifications\Application\Dto\EmailLayoutView;
use OrillaCart\Notifications\Application\Dto\EmailPartView;
use OrillaCart\Notifications\Application\Dto\EmailPreviewView;
use OrillaCart\Notifications\Application\Dto\EmailValueView;
use OrillaCart\Notifications\Application\Dto\EmailWords;
use OrillaCart\Notifications\Application\Dto\PreviewEmail;
use OrillaCart\Notifications\Application\Dto\SaveEmail;
use OrillaCart\Notifications\Application\Dto\TestEmailView;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Application\Messages\EmailParts;
use OrillaCart\Notifications\Domain\EditedEmail;
use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Notifications\Domain\EmailNotFound;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\Dto\ContentLanguageView;
use OrillaCart\Translations\Application\TranslationPackages;
use Psr\Clock\ClockInterface;

/**
 * The shop writes its emails in the admin, of pieces (design 90): laid out once, each text in the site's other languages
 * beside it. A preview shows the email as it is saved or as it is being written, with a real order; a test sends it to
 * whoever asks. Resetting goes back to the plugin's.
 */
final readonly class EmailEditor
{
    public function __construct(
        private EditedEmails $emails,
        private EmailSamples $samples,
        private EmailPreviews $previews,
        private EmailWording $wording,
        private EmailFields $fields,
        private AddOnEmailParts $addOns,
        private Mailer $mailer,
        private Site $site,
        private ClockInterface $clock,
        private Translations $words,
        private Languages $languages,
        private ContentTranslations $translations,
        private Transactions $transactions,
        private TranslationPackages $packages,
    ) {}

    /** @return list<EmailItemView> */
    public function all(): array
    {
        $edited = [];
        foreach ($this->emails->all() as $email) {
            $edited[$email->name()] = $email->updatedAt()->format(\DATE_ATOM);
        }

        return array_map(
            static fn(EmailMessage $message): EmailItemView => new EmailItemView($message->name, $message->kind, isset($edited[$message->name]), $edited[$message->name] ?? null),
            array_values(array_filter(EmailMessages::all(), static fn(EmailMessage $message): bool => $message->edited)),
        );
    }

    /** @throws EmailNotFound */
    public function email(string $name): EmailContentView
    {
        $message = self::message($name);
        $email = $this->emails->find($name);
        $default = $this->default($message);
        try {
            $layout = $email?->layout() ?? $default;
        } catch (EmailRuleViolation) {
            // Kept before a rule it breaks now: its readers get the plugin's too.
            $layout = $default;
        }
        return new EmailContentView(
            $name,
            $message->kind,
            $email !== null,
            $email?->updatedAt()->format(\DATE_ATOM),
            EmailLayoutView::of($layout),
            EmailLayoutView::of($default),
            [...$this->labelled($message->values), ...$this->fields->declared($message->records)],
            $this->labelled($message->places),
            [...array_map(function (string $part): EmailPartView {
                [$label, $help] = EmailParts::described($part);

                return new EmailPartView($part, $this->words->text($label), $this->words->text($help));
            }, $message->parts), ...$this->addOns->offered($message)],
            $message->needs->parts,
            $message->needs->places,
            $message->needs->values,
            $this->kept($name, $layout),
            $this->provided($message),
        );
    }

    /**
     * @throws EmailNotFound
     * @throws EmailRuleViolation for pieces no email has, or what this one does not
     */
    public function save(string $name, SaveEmail $command, ?int $userId): EmailContentView
    {
        $message = self::message($name);
        $layout = self::layout($message, $command->subject, $command->pieces);
        $id = EmailTranslations::id($name);
        $words = $this->checked($message, $layout, $command->translations);
        $this->transactions->run(function () use ($name, $layout, $id, $words, $userId): void {
            $email = $this->emails->find($name);
            if ($email === null) {
                $email = new EditedEmail($name, $layout, $this->clock->now(), $userId);
            } else {
                $email->change($layout, $this->clock->now(), $userId);
            }
            $this->emails->save($email);
            $this->translations->write(EmailTranslations::TYPE, $id, $words);
        });
        $this->packages->changed(EmailPackages::KIND, $id);

        return $this->email($name);
    }

    /**
     * Goes back to the plugin's email, the shop's translations going with its own.
     *
     * @throws EmailNotFound
     */
    public function reset(string $name): EmailContentView
    {
        self::message($name);
        $id = EmailTranslations::id($name);
        $removed = $this->transactions->run(function () use ($name, $id): bool {
            $email = $this->emails->find($name);
            if ($email === null) {
                return false;
            }
            $this->emails->remove($email);
            $this->translations->forget(EmailTranslations::TYPE, [$id]);

            return true;
        });
        if ($removed) {
            $this->packages->removed(EmailPackages::KIND, $id);
        }

        return $this->email($name);
    }

    /**
     * @throws EmailNotFound
     * @throws EmailRuleViolation for an order's email when the shop has no order to show it with
     * @throws EmailNotWritten    when a template it shows fails, as a theme's own may
     */
    public function preview(string $name, PreviewEmail $command): EmailPreviewView
    {
        $email = $this->write($name, $command);

        return new EmailPreviewView($email->to, $email->subject, $email->html, $email->text, $email->orderNumber, $this->previews->drawn());
    }

    /**
     * Sends the preview to whoever asks, with "Test:" before its subject.
     *
     * @throws EmailNotFound
     * @throws EmailRuleViolation
     * @throws EmailNotWritten
     */
    public function sendTest(string $name, PreviewEmail $command, int $userId): TestEmailView
    {
        $to = $this->site->userEmail($userId) ?? throw new EmailRuleViolation('Your user has no email address to send the test to.', 'orillacart_no_email');
        $email = $this->write($name, $command);
        // Without the order's number: it goes to whoever asks, so that its order is a test one holds nothing back.
        $test = new Email($to, 'Test: ' . $email->subject, $email->html, $email->text, $email->fromName, $email->fromAddress, null, $email->kind, null, $email->attachments);

        return new TestEmailView($to, $this->mailer->send($test));
    }

    /**
     * @throws EmailNotFound
     * @throws EmailRuleViolation
     * @throws EmailNotWritten
     */
    private function write(string $name, PreviewEmail $command): Email
    {
        $message = self::message($name);
        $layout = $command->pieces === null ? null : self::layout($message, $command->subject ?? '', $command->pieces);
        $locale = $command->locale === '' ? null : $command->locale;
        if ($locale !== null && !\in_array($locale, $this->locales(), true)) {
            throw new EmailRuleViolation('The site has no %s to write emails in.', 'orillacart_email_language', values: [$locale]);
        }
        $words = null;
        foreach ($command->translations ?? [] as $translation) {
            $message->checkValues(EmailText::values($translation->words));
            if ($translation->locale === $locale && trim($translation->words) !== '') {
                foreach (self::asKept($translation->text) as $text) {
                    $words[$text] = $translation->words;
                }
            }
        }
        if ($command->translations !== null || ($layout !== null && $locale === null)) {
            $words ??= [];
        }

        return $this->previews->during(fn(): Email => $this->samples->write($name, $message->kind, $command->order), new EmailTrial($locale ?? $this->languages->site(), $name, $layout, $words, $command->look?->look()));
    }

    /**
     * @param array<array-key, mixed> $pieces
     *
     * @throws EmailRuleViolation
     */
    private static function layout(EmailMessage $message, string $subject, array $pieces): EmailLayout
    {
        $layout = EmailLayout::from($subject, $pieces);
        $message->check($layout);

        return $layout;
    }

    /**
     * The translations to write with an email: those given of the texts it has, and none of a text it no longer has.
     *
     * @param list<EmailWords>|null $given null to keep those there are
     *
     * @return array<string, array<string, string>> by field and locale
     *
     * @throws EmailRuleViolation
     */
    private function checked(EmailMessage $message, EmailLayout $layout, ?array $given): array
    {
        $id = EmailTranslations::id($message->name);
        $has = array_flip(array_map(EmailTranslations::field(...), $layout->texts()));
        $existing = $this->translations->of(EmailTranslations::TYPE, [$id])[$id] ?? [];
        $fields = array_map(static fn(): array => [], $given === null ? array_diff_key($existing, $has) : $existing + $has);
        foreach ($given ?? [] as $translation) {
            $message->checkValues(EmailText::values($translation->words));
            foreach (self::asKept($translation->text) as $text) {
                $field = EmailTranslations::field($text);
                if (isset($has[$field])) {
                    $fields[$field][$translation->locale] = $translation->words;
                }
            }
        }

        return $this->translations->check(EmailTranslations::TYPE, $fields);
    }

    /**
     * A text as the email may keep it: a paragraph is written anew, a subject and a button's words stay as they came.
     *
     * @return list<string>
     */
    private static function asKept(string $text): array
    {
        return array_values(array_unique([$text, EmailText::clean($text)]));
    }

    /**
     * @param array<string, Text> $texts
     *
     * @return list<EmailValueView>
     */
    private function labelled(array $texts): array
    {
        return array_map(fn(string $name, Text $label): EmailValueView => new EmailValueView($name, $this->words->text($label)), array_keys($texts), array_values($texts));
    }

    /** @return list<EmailWords> */
    private function kept(string $name, EmailLayout $layout): array
    {
        $id = EmailTranslations::id($name);
        $fields = $this->translations->of(EmailTranslations::TYPE, [$id])[$id] ?? [];
        $kept = [];
        foreach ($layout->texts() as $text) {
            foreach ($fields[EmailTranslations::field($text)] ?? [] as $locale => $words) {
                $kept[] = new EmailWords($text, $locale, $words);
            }
        }

        return $kept;
    }

    /** @return list<EmailWords> */
    private function provided(EmailMessage $message): array
    {
        $provided = [];
        foreach ($this->locales() as $locale) {
            foreach ($this->languages->in($locale, fn(): array => $this->wording->provided($message)) as $text => $words) {
                $provided[] = new EmailWords((string) $text, $locale, $words);
            }
        }

        return $provided;
    }

    private function default(EmailMessage $message): EmailLayout
    {
        return $this->languages->in(null, fn(): EmailLayout => $message->draft($this->words));
    }

    /** @return list<string> the site's other languages */
    private function locales(): array
    {
        return array_values(array_map(static fn(ContentLanguageView $language): string => $language->locale, array_filter($this->translations->languages(), static fn(ContentLanguageView $language): bool => !$language->default)));
    }

    /** @throws EmailNotFound */
    private static function message(string $name): EmailMessage
    {
        return EmailMessages::editable($name) ?? throw new EmailNotFound($name);
    }
}
