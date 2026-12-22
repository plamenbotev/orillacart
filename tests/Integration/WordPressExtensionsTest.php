<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Shared\InstalledExtensionsContract;

/** The add-ons' registry, to the same contract as the tests' extensions (FixedExtensionsTest). */
final class WordPressExtensionsTest extends InstalledExtensionsContract
{
    protected function extensions(array $builtInGateways, array $gateways, array $cartRules): InstalledExtensions
    {
        $unasked = static fn(): never => throw new \LogicException('Not asked of the registry here.');
        $addOn = new readonly class ($gateways, $cartRules) implements Registrant {
            /**
             * @param list<\OrillaCart\Extension\Payment\PaymentGateway> $gateways
             * @param list<\OrillaCart\Extension\Cart\CartRule>          $rules
             */
            public function __construct(private array $gateways, private array $rules) {}

            public function register(Registry $registry): void
            {
                foreach ($this->gateways as $gateway) {
                    $registry->paymentGateway($gateway);
                }
                foreach ($this->rules as $rule) {
                    $registry->cartRule($rule);
                }
            }
        };

        return new WordPressExtensions($builtInGateways, new MemoryLogger(), $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, $unasked, [$addOn]);
    }
}
