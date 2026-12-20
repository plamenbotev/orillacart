<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tools;

use OrillaCart\Tools\PHPStan\ClockedNowRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * PLAN 1192: the shop's code read the server's time where the shop's clock is the owner (a claim, a signed state, a
 * key's allowance), so a test could not move it and a store compared moments of two clocks.
 *
 * @extends RuleTestCase<ClockedNowRule>
 */
final class ClockedNowRuleTest extends RuleTestCase
{
    public function testNowIsTheClocksNotTheServers(): void
    {
        $error = 'Now is the shop\'s clock\'s: take Psr\Clock\ClockInterface in the constructor and ask $clock->now(), so a test can move it and a store compares moments of one clock.';
        $this->analyse([\dirname(__DIR__, 2) . '/Fixtures/PHPStan/src/Shop/Infrastructure/Moments.php'], [[$error, 14], [$error, 15], [$error, 16], [$error, 17], [$error, 18], [$error, 19]]);
    }

    protected function getRule(): Rule
    {
        return new ClockedNowRule();
    }
}
