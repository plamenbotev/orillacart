<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tools;

use OrillaCart\Tools\PHPStan\NarrowMethodsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<NarrowMethodsRule> */
final class NarrowMethodsRuleTest extends RuleTestCase
{
    public function testAPublicMethodTakesAtMostSixParametersThreeOfThemOptional(): void
    {
        $this->analyse([\dirname(__DIR__, 2) . '/Fixtures/PHPStan/src/Shop/Application/Inputs.php'], [
            ['Method OrillaCart\Tests\Fixtures\PHPStan\src\Shop\Application\Inputs::wide() takes 7 parameters, 0 of them optional (at most 6 and 3): give it a request object with named constructors, so no caller can leave an input out.', 14],
            ['Method OrillaCart\Tests\Fixtures\PHPStan\src\Shop\Application\Inputs::optional() takes 5 parameters, 4 of them optional (at most 6 and 3): give it a request object with named constructors, so no caller can leave an input out.', 16],
        ]);
    }

    protected function getRule(): Rule
    {
        return new NarrowMethodsRule();
    }
}
