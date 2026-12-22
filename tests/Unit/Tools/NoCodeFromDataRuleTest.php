<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tools;

use OrillaCart\Tools\PHPStan\NoCodeFromDataRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * Design 82, PLAN 1268: no code is made from data. Scripts once ran as PHP the compiler wrote, included from signed
 * files or evaluated; now nothing is, and this rule keeps it so.
 *
 * @extends RuleTestCase<NoCodeFromDataRule>
 */
final class NoCodeFromDataRuleTest extends RuleTestCase
{
    public function testNoCodeIsMadeFromData(): void
    {
        $eval = 'No eval: no code is made from data (design 82). Run data through objects of known operations, as the script Engine does.';
        $include = 'No include but of a file the release ships (design 82): a file the plugin wrote from data is never run. If this one is shipped or compiled from the plugin\'s own sources, name it in NoCodeFromDataRule::INCLUDES with why.';
        $byValue = 'No call of a callable made from a value (design 82): call the function, method or class by its name, or pick it from an allow-list written out (a match).';
        $this->analyse([\dirname(__DIR__, 2) . '/Fixtures/PHPStan/src/Shop/Infrastructure/CodeFromData.php'], [
            [$eval, 18],
            [$include, 19],
            [$include, 20],
            [$byValue, 21],
            [$byValue, 22],
            [$byValue, 23],
            [$byValue, 24],
            [$byValue, 25],
            [$byValue, 26],
        ]);
    }

    protected function getRule(): Rule
    {
        return new NoCodeFromDataRule();
    }
}
