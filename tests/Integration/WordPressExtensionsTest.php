<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Shared\InstalledExtensionsContract;

/** The add-ons' registry, to the same contract as the tests' extensions (FixedExtensionsTest). */
final class WordPressExtensionsTest extends InstalledExtensionsContract
{
    protected function extensions(array $builtInGateways, array $gateways, array $cartRules): InstalledExtensions
    {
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

        return LoneRegistry::with(new MemoryLogger(), [$addOn], $builtInGateways);
    }
}
