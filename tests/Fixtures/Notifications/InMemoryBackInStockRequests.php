<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\BackInStockRequest;
use OrillaCart\Notifications\Domain\BackInStockRequests;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * Keeps the requests in memory as MySQL does (PLAN 1160): emails compared as its _ci collation compares them, an
 * email's by when they asked, and, given the shop's transactions, a write outside one refused.
 */
final class InMemoryBackInStockRequests implements BackInStockRequests
{
    use WrittenInTransactions;

    /** @var list<BackInStockRequest> */
    public array $requests = [];

    public function has(string $item, string $email): bool
    {
        return array_filter($this->requests, static fn(BackInStockRequest $request): bool => $request->item() === $item && MappedKeys::same($request->email(), $email)) !== [];
    }

    public function wanted(string $item): bool
    {
        return $this->forItem($item, 1) !== [];
    }

    public function forItem(string $item, int $limit): array
    {
        return \array_slice(array_values(array_filter($this->requests, static fn(BackInStockRequest $request): bool => $request->item() === $item)), 0, $limit);
    }

    public function save(BackInStockRequest $request): void
    {
        $this->written('A back in stock request');
        MappedKeys::refuseDuplicate($request, $this->requests);
        if (\in_array($request, $this->requests, true)) {
            return;
        }
        $this->requests[] = $request;
    }

    public function remove(BackInStockRequest $request): void
    {
        $this->written('A back in stock request');
        $this->requests = array_values(array_filter($this->requests, static fn(BackInStockRequest $other): bool => $other !== $request));
    }

    public function ofEmail(string $email): array
    {
        $found = array_values(array_filter($this->requests, static fn(BackInStockRequest $request): bool => MappedKeys::same($request->email(), $email)));
        usort($found, static fn(BackInStockRequest $a, BackInStockRequest $b): int => $a->at() <=> $b->at());

        return $found;
    }

    public function forgetEmail(string $email): int
    {
        $this->written('A back in stock request');
        $before = \count($this->requests);
        $this->requests = array_values(array_filter($this->requests, static fn(BackInStockRequest $request): bool => !MappedKeys::same($request->email(), $email)));

        return $before - \count($this->requests);
    }

    public function forgetProducts(array $productIds): void
    {
        $this->written('A back in stock request');
        $this->requests = array_values(array_filter($this->requests, static fn(BackInStockRequest $request): bool => !\in_array($request->productId(), $productIds, true)));
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        $this->written('A back in stock request');
        $at = new \ReflectionProperty(BackInStockRequest::class, 'at');
        $count = \count($this->requests);
        $this->requests = array_values(array_filter($this->requests, static fn(BackInStockRequest $request): bool => $at->getValue($request) >= $before));

        return $count - \count($this->requests);
    }
}
