<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tools;

use OrillaCart\Tools\PHPStan\ZonedDatesRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ZonedDatesRule> */
final class ZonedDatesRuleTest extends RuleTestCase
{
    public function testADateMadeFromTextNamesItsZone(): void
    {
        $error = 'A date made from text names its zone: pass the shop\'s zone (the clock\'s) or UTC as the second argument, or make it through the clock.';
        $this->analyse([\dirname(__DIR__, 2) . '/Fixtures/PHPStan/src/Shop/Application/Inputs.php'], [[$error, 28], [$error, 29]]);
    }

    protected function getRule(): Rule
    {
        return new ZonedDatesRule();
    }
}
