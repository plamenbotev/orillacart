<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tools;

use OrillaCart\Tools\PHPStan\WholePatternRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<WholePatternRule> */
final class WholePatternRuleTest extends RuleTestCase
{
    public function testAPatternOfAWholeTextEndsWhereTheTextDoes(): void
    {
        $error = 'The pattern ends in $, which lets a line break through at the end: write \z, or add the D modifier.';
        $this->analyse([\dirname(__DIR__, 2) . '/Fixtures/PHPStan/src/Shop/Application/Patterns.php'], [[$error, 16], [$error, 17], [$error, 18], [$error, 19]]);
    }

    protected function getRule(): Rule
    {
        return new WholePatternRule();
    }
}
