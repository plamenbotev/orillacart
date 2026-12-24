<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Packages\Application\Host\ShippingFunctions;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Scripting\ShopTargets;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1175: a refusal of a script's input names what it was given, in a line: a megabyte given as a shipping code
 * came back whole in the message, into the run's log, the debugger and the error its caller was sent.
 */
final class QuotedInputTest extends TestCase
{
    public function testAMegabyteShippingCodeIsQuotedByItsStart(): void
    {
        $code = 'Express-' . str_repeat('x', 1024 * 1024);
        $context = new Context(new HostCatalog([new ShippingFunctions(new ShopTargets())]), new Budget(), new Grant('ship'));
        try {
            $context->call('shipping.rate', [$code, 'Express', '5.00']);
            self::fail('A code of a megabyte is no service code.');
        } catch (ScriptError $e) {
            $message = $e->getMessage();
        }

        self::assertLessThan(300, mb_strlen($message), $message);
        self::assertStringStartsWith('"Express-xxx', $message, 'the start of what was given');
        self::assertStringContainsString('(1048584 characters)', $message, 'and how long it was');
        self::assertStringContainsString('is not a service code', $message, 'the sentence after the quote is kept');
    }

    public function testAQuoteOfShortInputIsWhole(): void
    {
        try {
            Ops::inCurrency(Money::of('5'), 'euros');
            self::fail('"euros" is no currency code.');
        } catch (ScriptError $e) {
            self::assertSame('"euros" is not a currency code such as EUR', $e->getMessage());
        }
    }

    public function testAnyMessageTooLongIsCut(): void
    {
        // Input with quotes of its own, so no quote of it can be told apart: the message is cut at its length.
        $message = new ScriptError(\sprintf('"%s" is not a name', str_repeat('a"b', 100000)))->getMessage();

        self::assertLessThanOrEqual(1001, mb_strlen($message));
        self::assertStringEndsWith('…', $message);
    }
}
