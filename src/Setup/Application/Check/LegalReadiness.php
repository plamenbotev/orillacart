<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Application\Check;

use OrillaCart\Catalog\Domain\ProductCriteria;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Geography\Application\Dto\CountryView;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\LegalSettingsService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Setup\Application\Dto\Readiness;
use OrillaCart\Setup\Application\ReadinessCheck;
use OrillaCart\Setup\Domain\LegalProfiles;
use OrillaCart\Shared\Domain\Text;
use Psr\Clock\ClockInterface;

/**
 * The pages the law of the shop's country asks for, published: the terms of sale, the right of withdrawal, the
 * withdrawal function (in the EU) and the legal notice where consumers have those rights; and checkout's button
 * saying that ordering means paying. What only the law of other countries it sells to asks is advice: whether it
 * holds goes by whether the shop turns to consumers there, which it alone knows.
 */
final readonly class LegalReadiness implements ReadinessCheck
{
    public function __construct(
        private LegalSettingsService $legal,
        private SettingsService $settings,
        private GeographyService $geography,
        private ProductRepository $products,
        private ClockInterface $clock,
    ) {}

    public function check(): array
    {
        $shop = $this->settings->current();
        $country = $shop->shopCountry;
        if ($country === null) {
            return [];
        }
        $profile = LegalProfiles::of($country);
        $legal = $this->legal->current();
        $published = $this->legal->publishedPages();
        $found = [];
        $page = static fn(?int $id): bool => $id !== null && \in_array($id, $published, true);
        if (!$page($legal->terms)) {
            $found[] = $profile->consumerCheckout
                ? Readiness::stop('legal.terms', Text::of('The terms of sale are not published.'), 'settings')
                : Readiness::advice('legal.terms', Text::of('The terms of sale are not published.'), 'settings');
        }
        if ($profile->withdrawalDays !== null && !$page($legal->withdrawal)) {
            $found[] = Readiness::stop('legal.withdrawal', Text::of('The right of withdrawal is not published: consumers must be told of it before they order.'), 'settings');
        }
        if ($profile->withdrawalFunction && !$page($legal->withdrawalForm)) {
            $found[] = Readiness::stop('legal.withdrawal_form', Text::of('There is no published page where consumers withdraw from a purchase ("Withdraw from contract here"), which the EU asks of online shops since 19 June 2026.'), 'settings');
        }
        if ($profile->legalNotice && !$page($legal->legalNotice)) {
            $found[] = Readiness::stop('legal.notice', Text::of('The legal notice naming the seller is not published.'), 'settings');
        }
        if ($profile->consumerCheckout && $legal->orderButton === 'place_order') {
            $found[] = Readiness::stop('legal.button', Text::of('Checkout\'s button says "Place order": the law asks it to say that ordering means paying, such as "Buy now".'), 'settings');
        }
        if (!$page($legal->delivery)) {
            $found[] = Readiness::advice('legal.delivery', Text::of('No page tells customers where the shop ships and what it costs.'), 'settings');
        }

        // What the shop's own country asks already is not said again for the others.
        $abroad = array_values(array_filter(LegalProfiles::WITHDRAWAL, static fn(string $code): bool => $code !== $country && $shop->sellsTo($code)));
        $withFunction = array_values(array_filter($abroad, static fn(string $code): bool => LegalProfiles::of($code)->withdrawalFunction));
        if ($profile->withdrawalDays === null && $abroad !== [] && !$page($legal->withdrawal)) {
            $found[] = Readiness::advice('legal.withdrawal_abroad', Text::of('The shop also sells to %s, where consumers must be told of their right to withdraw before they order. Publish the right of withdrawal, or do not sell to consumers there.', $this->named($abroad)), 'settings');
        }
        if (!$profile->withdrawalFunction && $withFunction !== [] && !$page($legal->withdrawalForm)) {
            $found[] = Readiness::advice('legal.withdrawal_form_abroad', Text::of('The shop also sells to %s, in the EU, where consumers must have a page to withdraw from a purchase. Publish one with the block "Withdraw from contract", or do not sell to consumers there.', $this->named($withFunction)), 'settings');
        }
        if (!$profile->consumerCheckout && $abroad !== [] && $legal->orderButton === 'place_order') {
            $found[] = Readiness::advice('legal.button_abroad', Text::of('The shop also sells to %s, where checkout\'s button must say that ordering means paying, such as "Buy now".', $this->named($abroad)), 'settings');
        }
        if (($profile->withdrawalDays !== null || $abroad !== []) && !$legal->askDownloadsNow && $this->sellsDownloads()) {
            $found[] = Readiness::advice('legal.downloads', Text::of('The shop sells downloads, and checkout does not ask their buyers to give up the right to withdraw: consumers in the EU, the UK and Norway may withdraw for 14 days from a file they have downloaded.'), 'settings');
        }

        return $found;
    }

    /**
     * A few countries by name, more by how many.
     *
     * @param list<string> $codes
     */
    private function named(array $codes): string|Text
    {
        if (\count($codes) > 5) {
            return Text::of('%d countries', \count($codes));
        }

        return implode(', ', array_map(static fn(CountryView $country): string => $country->name, array_filter($this->geography->countries(), static fn(CountryView $country): bool => \in_array($country->code, $codes, true))));
    }

    /** Whether a product is sold as a download: files and nothing to send, as ItemQuote::isDownload() has it. */
    private function sellsDownloads(): bool
    {
        $now = $this->clock->now();
        $files = $this->products->idsMatching(new ProductCriteria($now, ProductCriteria::WITH_DOWNLOADS));

        return $files !== [] && array_intersect($files, $this->products->idsMatching(new ProductCriteria($now, ProductCriteria::DOES_NOT_SHIP))) !== [];
    }
}
