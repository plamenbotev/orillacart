<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailTemplate;
use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Shared\View\EditedTemplates;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * Keeps the edited templates in memory as MySQL does (PLAN 1160): all of them by name, then language, as its _ci
 * collation orders them, and, given the shop's transactions, a write outside one refused.
 */
final class InMemoryEmailTemplates implements EmailTemplateRepository, EditedTemplates
{
    use WrittenInTransactions;

    /** @var array<string, EmailTemplate> by name and locale */
    private array $templates = [];

    public function edited(string $name, string $locale): ?string
    {
        // As MySQL's: only the emails are the shop's to edit; the storefront's templates come from the files.
        if (!str_starts_with($name, 'emails/')) {
            return null;
        }

        return ($this->templates[$name . '|' . $locale] ?? $this->templates[$name . '|'] ?? null)?->source();
    }

    public function find(string $name, string $locale = EmailTemplate::EVERY_LANGUAGE): ?EmailTemplate
    {
        return $this->templates[$name . '|' . $locale] ?? null;
    }

    public function all(): array
    {
        $templates = array_values($this->templates);
        usort($templates, static fn(EmailTemplate $a, EmailTemplate $b): int => [MappedKeys::order($a->name(), $b->name()), MappedKeys::order($a->locale(), $b->locale())] <=> [0, 0]);

        return $templates;
    }

    public function save(EmailTemplate $template): void
    {
        $this->written('An email template');
        MappedKeys::refuseDuplicate($template, $this->templates);
        $this->templates[$template->name() . '|' . $template->locale()] = $template;
    }

    public function remove(EmailTemplate $template): void
    {
        $this->written('An email template');
        unset($this->templates[$template->name() . '|' . $template->locale()]);
    }
}
