<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application;

use OrillaCart\Settings\Application\Dto\LegalSettingsView;
use OrillaCart\Settings\Application\Dto\UpdateLegalSettings;
use OrillaCart\Settings\Domain\LegalPageFault;
use OrillaCart\Settings\Domain\LegalPageFaults;
use OrillaCart\Settings\Domain\LegalPart;
use OrillaCart\Settings\Domain\LegalSettings;
use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Settings\Domain\OrderButton;
use OrillaCart\Shared\Domain\RuleViolation;

/**
 * The shop's legal pages and what checkout asks before an order.
 */
final readonly class LegalSettingsService
{
    public function __construct(
        private LegalSettingsRepository $settings,
        private LegalPageFaults $faults,
    ) {}

    public function current(): LegalSettingsView
    {
        return LegalSettingsView::fromSettings($this->settings->load());
    }

    /** Whether checkout asks the customer to accept the terms of sale. */
    public function asksToAcceptTerms(): bool
    {
        return $this->settings->load()->acceptTerms;
    }

    /** Whether checkout asks buyers of downloads to get them at once and accept that they lose the right to withdraw. */
    public function asksDownloadsNow(): bool
    {
        return $this->settings->load()->askDownloadsNow;
    }

    /** @return list<int> the legal pages that are published */
    public function publishedPages(): array
    {
        $settings = $this->settings->load();

        return array_values(array_filter([$settings->terms, $settings->withdrawal, $settings->delivery, $settings->legalNotice, $settings->withdrawalForm], fn(?int $id): bool => $id !== null && $this->settings->published($id) !== null));
    }

    /**
     * What is wrong with the pages chosen, by part: the cart's page as the terms of sale, for one.
     *
     * @return array<string, LegalPageFault> by LegalPart's value
     */
    public function faults(): array
    {
        $settings = $this->settings->load();
        $faults = [];
        foreach (LegalPart::cases() as $part) {
            $page = $settings->page($part);
            $fault = $page === null ? null : $this->faults->of($part, $page);
            if ($fault !== null) {
                $faults[$part->value] = $fault;
            }
        }

        return $faults;
    }

    /**
     * The terms of sale and the right of withdrawal, published, for the order confirmation to carry: the law asks
     * that a consumer gets them on a durable medium, such as an email.
     *
     * @return list<array{title: string, html: string}>
     */
    public function confirmationTexts(): array
    {
        $settings = $this->settings->load();
        $texts = [];
        foreach ([$settings->terms, $settings->withdrawal] as $id) {
            $page = $id === null ? null : $this->settings->published($id);
            if ($page !== null) {
                $texts[] = $page;
            }
        }

        return $texts;
    }

    /**
     * @throws RuleViolation for an id that is not a page, a page the site uses for something else, one that is
     *                       private or asks for a password, or accepting terms without their page
     */
    public function update(UpdateLegalSettings $command): LegalSettingsView
    {
        foreach ([$command->terms, $command->withdrawal, $command->delivery, $command->legalNotice, $command->withdrawalForm] as $id) {
            if ($id !== null && !$this->settings->isPage($id)) {
                throw new RuleViolation('Page %d is not a page of the site.', 'orillacart_unknown_page', values: [$id]);
            }
        }
        $settings = new LegalSettings($command->terms, $command->withdrawal, $command->delivery, $command->legalNotice, $command->acceptTerms, OrderButton::from($command->orderButton), $command->withdrawalForm, $command->askDownloadsNow);
        foreach (LegalPart::cases() as $part) {
            $page = $settings->page($part);
            $fault = $page === null ? null : $this->faults->of($part, $page);
            if ($fault === LegalPageFault::InUse) {
                throw new RuleViolation($fault->told($part), 'orillacart_legal_page_in_use');
            }
            // Its text goes to buyers, in the order's email and behind the checkout's links.
            if ($fault === LegalPageFault::Closed) {
                throw new RuleViolation($fault->told($part), 'orillacart_legal_page_closed');
            }
        }
        $this->settings->save($settings);

        return LegalSettingsView::fromSettings($settings);
    }

    /**
     * Makes the page of one of the legal parts (terms, withdrawal, delivery, legal_notice, withdrawal_form) and
     * links it there.
     */
    public function makePage(string $part, string $title, string $content, bool $publish): LegalSettingsView
    {
        $id = $this->settings->makePage($title, $content, $publish);
        $now = $this->settings->load();
        $page = static fn(string $which, ?int $current): ?int => $which === $part ? $id : $current;
        $settings = new LegalSettings($page('terms', $now->terms), $page('withdrawal', $now->withdrawal), $page('delivery', $now->delivery), $page('legal_notice', $now->legalNotice), $now->acceptTerms, $now->orderButton, $page('withdrawal_form', $now->withdrawalForm), $now->askDownloadsNow);
        $this->settings->save($settings);

        return LegalSettingsView::fromSettings($settings);
    }

    /**
     * Whether checkout asks to accept the terms, and what its button says; the pages as they are.
     *
     * @throws RuleViolation for accepting terms without their page
     */
    public function checkout(bool $acceptTerms, OrderButton $button): LegalSettingsView
    {
        $now = $this->settings->load();
        $settings = new LegalSettings($now->terms, $now->withdrawal, $now->delivery, $now->legalNotice, $acceptTerms, $button, $now->withdrawalForm, $now->askDownloadsNow);
        $this->settings->save($settings);

        return LegalSettingsView::fromSettings($settings);
    }

    /** Checkout asks buyers of downloads to get them at once and accept that they lose the right to withdraw; the rest as it is. */
    public function askDownloadsNow(): void
    {
        $now = $this->settings->load();
        $this->settings->save(new LegalSettings($now->terms, $now->withdrawal, $now->delivery, $now->legalNotice, $now->acceptTerms, $now->orderButton, $now->withdrawalForm, true));
    }
}
