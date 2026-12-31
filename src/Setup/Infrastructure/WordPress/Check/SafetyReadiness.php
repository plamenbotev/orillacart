<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Infrastructure\WordPress\Check;

use OrillaCart\Catalog\Application\ProductSafety;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Geography\Application\Dto\CountryView;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Setup\Application\Dto\Readiness;
use OrillaCart\Setup\Application\ReadinessCheck;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Storefront\Infrastructure\WordPress\Blocks\ProductSafetyBlock;
use OrillaCart\Storefront\Infrastructure\WordPress\HeldBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ProductTemplate;

/**
 * What the EU's product safety rules (GPSR, design 96) ask of every offer to consumers there, and in Northern Ireland:
 * each published product's maker, who answers for it in the EU, a picture and translated warnings; and a product page
 * that shows them.
 */
final readonly class SafetyReadiness implements ReadinessCheck
{
    public function __construct(
        private SettingsService $settings,
        private GeographyService $geography,
        private ProductSafety $safety,
    ) {}

    public function check(): array
    {
        $shop = $this->settings->current();
        if ($shop->shopCountry === null || !array_any($this->geography->countries(), static fn(CountryView $one): bool => ($one->inEu || $one->code === 'GB') && $shop->sellsTo($one->code))) {
            return [];
        }
        $found = [];
        $lacking = \count($this->safety->lacking(publishedOnly: true));
        if ($lacking > 0) {
            $found[] = Readiness::advice('safety.products', Text::of('%d published products lack what the EU asks every offer to show: the maker, a responsible person in the EU for a maker outside it, a picture, or warnings in every language. Name the makers under Products → Makers; the products list finds the products with "Missing safety details".', $lacking), 'makers');
        }
        if (array_any([ProductPostType::NAME, ProductTemplate::WIDE, ProductTemplate::TEXT], self::lostTheBlock(...))) {
            $found[] = Readiness::advice('safety.page', Text::of('A product page\'s template has no "Product safety" block, so it does not show the maker and the warnings. Put the block back in the site editor.'));
        }

        return $found;
    }

    /** Whether the owner's own version of the template shows no safety details; the plugin's own has the block. */
    private static function lostTheBlock(string $template): bool
    {
        if (!wp_is_block_theme()) {
            return false;
        }
        $slug = $template === ProductPostType::NAME ? 'single-' . $template : $template;
        $own = array_find(get_block_templates(['slug__in' => [$slug]]), static fn(\WP_Block_Template $one): bool => $one->slug === $slug);

        return $own !== null && $own->source !== 'plugin' && !HeldBlocks::any([ProductSafetyBlock::NAME], $own->content);
    }
}
