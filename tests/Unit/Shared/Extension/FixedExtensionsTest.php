<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Extension;

use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Shared\InstalledExtensionsContract;

/** The tests' extensions, to the same contract as the add-ons' registry (WordPressExtensionsTest). */
final class FixedExtensionsTest extends InstalledExtensionsContract
{
    protected function extensions(array $builtInGateways, array $gateways, array $cartRules): InstalledExtensions
    {
        $extensions = new FixedExtensions([...$builtInGateways, ...$gateways]);
        $extensions->cartRules = $cartRules;

        return $extensions;
    }
}
