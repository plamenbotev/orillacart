<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\PHPStan\src\Shop\Application;

/** What NarrowMethodsRuleTest and ZonedDatesRuleTest read: not loaded, only analysed. */
final class Inputs
{
    public function __construct(int $a, int $b, int $c, int $d, int $e, int $f, int $g) {}

    public function narrow(int $a, int $b, int $c, int $d, ?int $e = null, ?int $f = null): void {}

    public function wide(int $a, int $b, int $c, int $d, int $e, int $f, int $g): void {}

    public function optional(int $a, ?int $b = null, ?int $c = null, ?int $d = null, ?int $e = null): void {}

    private function hidden(int $a, int $b, int $c, int $d, int $e, int $f, int $g): void {}

    /** @return list<\DateTimeImmutable> */
    public function dates(string $text): array
    {
        return [
            new \DateTimeImmutable(),
            new \DateTimeImmutable('@0'),
            new \DateTimeImmutable('@' . $text),
            new \DateTimeImmutable($text, new \DateTimeZone('UTC')),
            new \DateTimeImmutable($text),
            new \DateTime('2026-12-24'),
        ];
    }
}
