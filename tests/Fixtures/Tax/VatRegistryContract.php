<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Application\Dto\VatCheck;
use OrillaCart\Tax\Application\VatRegistry;
use PHPUnit\Framework\TestCase;

/**
 * What the EU's register of VAT numbers answers, as the site asks it and as the tests' stand-in does (PLAN 1160): a
 * registered number is valid, with the name VIES gives (none where it gives "---"); one it does not know is invalid;
 * when VIES cannot answer the number is unavailable, never valid. The number comes back with its prefix first. An
 * answer is kept a day and a number it could not check is not asked about again for a few minutes (PLAN 1201), so
 * a checkout typed again asks VIES once.
 */
abstract class VatRegistryContract extends TestCase
{
    abstract protected function registry(): VatRegistry;

    /** VIES knows the number (prefix first), with the name it gives; null where it gives none. */
    abstract protected function register(string $number, ?string $name): void;

    /** VIES cannot answer from now on. */
    abstract protected function goDown(): void;

    /** VIES answers again. */
    abstract protected function comeBack(): void;

    /** A number of the run's own: the site keeps VIES's answers a day. */
    protected function number(): string
    {
        return (string) random_int(100000000, 999999999);
    }

    public function testARegisteredNumberIsValidWithItsName(): void
    {
        $number = $this->number();
        $this->register('DE' . $number, 'Lamp Shop GmbH');

        self::assertEquals(new VatCheck(VatCheck::VALID, 'DE' . $number, 'Lamp Shop GmbH'), $this->registry()->check('DE', $number));
    }

    public function testARegisteredNumberWithoutANameIsValidWithNone(): void
    {
        $number = $this->number();
        $this->register('EL' . $number, null);

        self::assertEquals(new VatCheck(VatCheck::VALID, 'EL' . $number), $this->registry()->check('EL', $number));
    }

    public function testANumberItDoesNotKnowIsInvalid(): void
    {
        $number = $this->number();

        self::assertEquals(new VatCheck(VatCheck::INVALID, 'AT' . $number), $this->registry()->check('AT', $number));
    }

    public function testWhenItCannotAnswerTheNumberIsUnavailable(): void
    {
        $number = $this->number();
        $this->register('FR' . $number, 'Lampes SARL');
        $this->goDown();

        self::assertEquals(new VatCheck(VatCheck::UNAVAILABLE, 'FR' . $number), $this->registry()->check('FR', $number));
    }

    public function testAnAnswerIsKeptSoVIESIsAskedOnce(): void
    {
        $number = $this->number();
        $this->register('IT' . $number, 'Lampade SRL');
        self::assertSame(VatCheck::VALID, $this->registry()->check('IT', $number)->status);
        $this->goDown();

        self::assertEquals(new VatCheck(VatCheck::VALID, 'IT' . $number, 'Lampade SRL'), $this->registry()->check('IT', $number), 'kept a day');
    }

    public function testANumberItCouldNotCheckIsNotAskedAgainForAWhile(): void
    {
        $number = $this->number();
        $this->goDown();
        self::assertSame(VatCheck::UNAVAILABLE, $this->registry()->check('NL', $number)->status);
        $this->register('NL' . $number, 'Lampen BV');
        $this->comeBack();

        self::assertSame(VatCheck::UNAVAILABLE, $this->registry()->check('NL', $number)->status, 'kept a few minutes: a checkout typed again does not wait on VIES each time');
    }
}
