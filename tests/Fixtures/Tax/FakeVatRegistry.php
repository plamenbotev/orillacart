<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Application\Dto\VatCheck;
use OrillaCart\Tax\Application\VatRegistry;
use OrillaCart\Tests\Fixtures\Outbound;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * VIES as a test wants it: the numbers it knows, and whether it answers at all. Its answers are kept as the site's
 * client keeps them (PLAN 1201): a day, and a number it could not check five minutes, by the test's clock.
 */
final class FakeVatRegistry implements VatRegistry
{
    /** @var array<string, array{VatCheck, int}> each answer and until when it is kept, by number with prefix */
    private array $kept = [];

    public function __construct(private readonly ClockInterface $clock = new MockClock('2030-01-01 12:00:00')) {}

    /** @var array<string, ?string> registered names, by number with prefix; null for a business VIES gives no name of */
    public array $known = [];
    public bool $answers = true;
    /** @var list<string> the numbers asked about */
    public array $asked = [];

    public function check(string $prefix, string $number): VatCheck
    {
        $now = $this->clock->now()->getTimestamp();
        [$kept, $until] = $this->kept[$prefix . $number] ?? [null, 0];
        if ($kept !== null && $until > $now) {
            return $kept;
        }
        Outbound::asked('The VAT register');
        $this->asked[] = $prefix . $number;
        if (!$this->answers) {
            $check = new VatCheck(VatCheck::UNAVAILABLE, $prefix . $number);
            $this->kept[$prefix . $number] = [$check, $now + 300];

            return $check;
        }
        $check = \array_key_exists($prefix . $number, $this->known)
            ? new VatCheck(VatCheck::VALID, $prefix . $number, $this->known[$prefix . $number])
            : new VatCheck(VatCheck::INVALID, $prefix . $number);
        $this->kept[$prefix . $number] = [$check, $now + 86_400];

        return $check;
    }
}
