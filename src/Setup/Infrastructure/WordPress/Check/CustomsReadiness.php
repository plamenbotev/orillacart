<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Infrastructure\WordPress\Check;

use OrillaCart\Catalog\Application\ProductCustoms;
use OrillaCart\Geography\Application\Dto\CountryView;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Setup\Application\Dto\Readiness;
use OrillaCart\Setup\Application\ReadinessCheck;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\ImportSchemes;

/** What couriers ask of parcels that cross a customs border (design 97), once the shop sells across one. */
final readonly class CustomsReadiness implements ReadinessCheck
{
    public function __construct(
        private SettingsService $settings,
        private GeographyService $geography,
        private ImportSchemes $schemes,
        private ProductCustoms $customs,
    ) {}

    public function check(): array
    {
        $shop = $this->settings->current();
        if (!array_any($this->geography->countries(), fn(CountryView $one): bool => $shop->sellsTo($one->code) && $this->schemes->crossesBorder(new TaxAddress($one->code)))) {
            return [];
        }
        $lacking = \count($this->customs->lacking(publishedOnly: true));

        return $lacking === 0 ? [] : [Readiness::advice('customs.products', Text::of('%d published products lack what customs asks of parcels to other countries: the customs code, the country it was made in, a description in English, a weight, or its barcode and part number. The products list finds them with "Missing customs details", and its bulk edit fills in the code and the country. Leave it if you do not send across a customs border.', $lacking), 'products')];
    }
}
