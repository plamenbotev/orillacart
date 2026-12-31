<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\SafetyLack;
use OrillaCart\Settings\Application\SettingsService;

/** Whether the shop lets a product go public, where the owner asked that its maker be named first (design 96). */
final readonly class SafePublishing
{
    public const string REFUSED = 'orillacart_product_without_maker';
    public const string MESSAGE = 'The product was not published. It must first name its maker and, for a maker outside the EU, a responsible person there: save it as a draft, choose them under Safety, then publish it. Settings → General decides whether the shop asks for this.';

    public function __construct(
        private SettingsService $settings,
        private ProductSafety $safety,
    ) {}

    /** What only a save brings, its picture and its translations, is not waited for: the readiness check lists it. */
    public function refuses(int $productId): bool
    {
        return $this->settings->current()->refuseWithoutMaker
            && array_intersect(array_column($this->safety->of($productId)->lacks, 'value'), [SafetyLack::Maker->value, SafetyLack::OneMaker->value, SafetyLack::Responsible->value]) !== [];
    }
}
