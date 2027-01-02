<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Infrastructure\WordPress;

use OrillaCart\Settings\Domain\LegalSettings;
use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Settings\Domain\OrderButton;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;
use OrillaCart\Shared\WordPress\ReadablePage;

final readonly class OptionLegalSettingsRepository implements LegalSettingsRepository, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_legal';
    /** The states of a page that can be chosen: written or being written, not in the bin, not a revision. */
    private const array STATES = ['publish', 'draft', 'pending', 'future', 'private'];

    public function __construct(private ContentLanguages $languages) {}

    public function load(): LegalSettings
    {
        $stored = get_option(self::OPTION);
        if (!\is_array($stored)) {
            return new LegalSettings();
        }
        $page = static fn(string $key): ?int => \is_int($stored[$key] ?? null) && $stored[$key] > 0 ? $stored[$key] : null;
        $button = \is_string($stored['order_button'] ?? null) ? OrderButton::tryFrom($stored['order_button']) : null;
        $downloads = ($stored['ask_downloads_now'] ?? false) === true;
        try {
            return new LegalSettings($page('terms'), $page('withdrawal'), $page('delivery'), $page('legal_notice'), ($stored['accept_terms'] ?? false) === true, $button ?? OrderButton::PlaceOrder, $page('withdrawal_form'), $downloads);
        } catch (RuleViolation) {
            // The terms page went: checkout no longer asks for it.
            return new LegalSettings(null, $page('withdrawal'), $page('delivery'), $page('legal_notice'), false, $button ?? OrderButton::PlaceOrder, $page('withdrawal_form'), $downloads);
        }
    }

    public function save(LegalSettings $settings): void
    {
        update_option(self::OPTION, [
            'terms' => $settings->terms,
            'withdrawal' => $settings->withdrawal,
            'delivery' => $settings->delivery,
            'legal_notice' => $settings->legalNotice,
            'accept_terms' => $settings->acceptTerms,
            'order_button' => $settings->orderButton->value,
            'withdrawal_form' => $settings->withdrawalForm,
            'ask_downloads_now' => $settings->askDownloadsNow,
        ], true);
    }

    public function isPage(int $id): bool
    {
        // A private page or one with a password is a page too: why buyers cannot read it is said by its fault
        // (LegalPageFault::Closed), not by calling it unknown.
        return get_post_type($id) === 'page' && \in_array(get_post_status($id), self::STATES, true);
    }

    public function makePage(string $title, string $content, bool $publish): int
    {
        $id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => $publish ? 'publish' : 'draft',
            'post_title' => $title,
            'post_content' => $content,
            'comment_status' => 'closed',
        ], true);
        if ($id instanceof \WP_Error) {
            throw new \RuntimeException('The page could not be made: ' . $id->get_error_message());
        }

        return $id;
    }

    /**
     * The page's text in the current language (an email's, the request's), where its version in it is one anyone
     * may read: published, with no password (ReadablePage).
     */
    public function published(int $id): ?array
    {
        $page = get_post($id);
        if (!$page instanceof \WP_Post || $page->post_type !== 'page' || !ReadablePage::is($page)) {
            return null;
        }
        $language = $this->languages->current();
        $translation = $language === null ? null : get_post($this->languages->postTranslations($id)[$language->code] ?? 0);
        if ($translation instanceof \WP_Post && $translation->post_type === 'page' && ReadablePage::is($translation)) {
            $page = $translation;
        }

        return ['title' => get_the_title($page), 'html' => wp_kses_post(do_blocks($page->post_content))];
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }
}
