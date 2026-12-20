<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\PriceHistoryRepository;
use OrillaCart\Catalog\Domain\PricePoint;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryPriceHistory implements PriceHistoryRepository
{
    /** @var list<PricePoint> in the order they were added, as their ids count up */
    public array $points = [];

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    /** Each item's most recent point, the last added of those at the same moment, as the database finds it (PLAN 1160). */
    public function latest(array $items): array
    {
        $latest = [];
        foreach ($this->points as $point) {
            if (\in_array($point->item(), $items, true) && (!isset($latest[$point->item()]) || $point->recordedAt() >= $latest[$point->item()]->recordedAt())) {
                $latest[$point->item()] = $point;
            }
        }

        return $latest;
    }

    public function since(array $items, \DateTimeImmutable $since): array
    {
        $found = [];
        $before = [];
        foreach ($this->points as $point) {
            if (!\in_array($point->item(), $items, true)) {
                continue;
            }
            if ($point->recordedAt() >= $since) {
                $found[] = $point;
            } elseif (!isset($before[$point->item()]) || $point->recordedAt() > $before[$point->item()][0]->recordedAt()) {
                $before[$point->item()] = [$point];
            } elseif ($point->recordedAt()->getTimestamp() === $before[$point->item()][0]->recordedAt()->getTimestamp()) {
                $before[$point->item()][] = $point;
            }
        }
        // Of those before, the one in effect at the start: every point at the latest moment before it.
        $all = [...array_merge(...array_values($before)), ...$found];
        $order = array_flip(array_map(spl_object_id(...), $this->points));
        usort($all, static fn(PricePoint $a, PricePoint $b): int => [$a->item(), $a->recordedAt(), $order[spl_object_id($a)]] <=> [$b->item(), $b->recordedAt(), $order[spl_object_id($b)]]);

        return $all;
    }

    public function add(array $points): void
    {
        $this->transactions?->written('A price point');
        foreach ($points as $point) {
            MappedKeys::refuseTooLong($point);
        }
        array_push($this->points, ...$points);
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        $this->transactions?->written('A price point');
        $latest = [];
        foreach ($this->points as $point) {
            $latest[$point->item()] = max($latest[$point->item()] ?? $point->recordedAt(), $point->recordedAt());
        }
        $kept = array_values(array_filter($this->points, static fn(PricePoint $point): bool => $point->recordedAt() >= $before || $point->recordedAt() >= $latest[$point->item()]));
        $gone = \count($this->points) - \count($kept);
        $this->points = $kept;

        return $gone;
    }

    public function forget(array $items): void
    {
        $this->transactions?->written('A price point');
        $this->points = array_values(array_filter($this->points, static fn(PricePoint $point): bool => !\in_array($point->item(), $items, true)));
    }
}
