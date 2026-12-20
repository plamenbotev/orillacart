<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Infrastructure\Events;

use OrillaCart\Settings\Application\Dto\MeasureFactors;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Shipping\Application\CarrierService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The shop changed its weight or size unit: the shipping rates' measures are converted, so they mean what they did.
 */
#[AsEventListener]
final readonly class ConvertMeasures
{
    public function __construct(private CarrierService $service) {}

    public function __invoke(SettingsChanged $event): void
    {
        $factors = MeasureFactors::of($event);
        if ($factors !== null) {
            $this->service->convertMeasures($factors->weight, $factors->length);
        }
    }
}
