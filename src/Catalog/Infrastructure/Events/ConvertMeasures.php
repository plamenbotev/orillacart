<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Events;

use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Settings\Application\Dto\MeasureFactors;
use OrillaCart\Settings\Domain\SettingsChanged;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The shop changed its weight or size unit: the products' measures are converted, so they mean what they did.
 */
#[AsEventListener]
final readonly class ConvertMeasures
{
    public function __construct(private ProductService $service) {}

    public function __invoke(SettingsChanged $event): void
    {
        $factors = MeasureFactors::of($event);
        if ($factors !== null) {
            $this->service->convertMeasures($factors->weight, $factors->length);
        }
    }
}
