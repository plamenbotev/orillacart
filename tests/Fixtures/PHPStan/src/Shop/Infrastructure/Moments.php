<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\PHPStan\src\Shop\Infrastructure;

/** What ClockedNowRuleTest reads: not loaded, only analysed. */
final class Moments
{
    /** @return list<mixed> */
    public function now(string $text, int $at): array
    {
        return [
            time(),
            new \DateTimeImmutable(),
            new \DateTime('now'),
            gmdate('Y-m-d'),
            date_create_immutable(),
            current_time('mysql'),
            gmdate('Y-m-d', $at),
            new \DateTimeImmutable('@' . $at),
            new \DateTimeImmutable($text, new \DateTimeZone('UTC')),
            date_create_immutable($text),
            microtime(true),
        ];
    }
}
