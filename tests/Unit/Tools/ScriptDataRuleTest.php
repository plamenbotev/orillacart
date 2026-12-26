<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tools;

use OrillaCart\Tools\PHPStan\ScriptDataRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ScriptDataRule> */
final class ScriptDataRuleTest extends RuleTestCase
{
    public function testAScriptOfThePageIsGivenItsDataByPageTextAlone(): void
    {
        $error = 'A script of the page is text written here, joined with data by PageText::json() and nothing else.';
        $this->analyse([\dirname(__DIR__, 2) . '/Fixtures/PHPStan/src/Shop/Application/PageScripts.php'], [[$error, 16], [$error, 17], [$error, 18], [$error, 19], [$error, 20]]);
    }

    protected function getRule(): Rule
    {
        return new ScriptDataRule();
    }
}
