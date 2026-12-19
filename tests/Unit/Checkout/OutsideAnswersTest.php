<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Checkout\Application\Dto\OutsideAnswers;
use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shipping\Application\Dto\ShippingQuery;
use PHPUnit\Framework\TestCase;

/**
 * Design 79: what services outside the shop answer is gathered before a transaction; in it, nothing is asked.
 */
final class OutsideAnswersTest extends TestCase
{
    public function testEachQuestionIsAskedOnceAndSealedAnswersAskNothingNew(): void
    {
        $asked = new \ArrayObject();
        $ask = static function () use ($asked): array {
            $asked->append(true);

            return [];
        };
        $answers = OutsideAnswers::gathering();
        $answers->shippingOptions(new ShippingQuery('BG', null, [], '10'), $ask);
        $answers->shippingOptions(new ShippingQuery('BG', null, [], '10'), $ask);
        self::assertCount(1, $asked, 'one answer to one question');

        $answers->seal();
        self::assertSame([], $answers->shippingOptions(new ShippingQuery('BG', null, [], '10'), $ask), 'answered from what was gathered');
        self::assertFalse($answers->isGathering());
        try {
            $answers->shippingOptions(new ShippingQuery('BG', null, [], '20'), $ask);
            self::fail('a question the gathering did not ask');
        } catch (ContractBroken) {
        }
        self::assertCount(1, $asked, 'and it is never sent');
    }
}
