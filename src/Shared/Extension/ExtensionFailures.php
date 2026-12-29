<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Extension;

/**
 * What add-ons failed to do in this request, besides the log: the order being placed notes it for the shop, and
 * refuses when one that fails closed did. One that refuses orders is told to the shop manager here too
 * (ClosedFailures), so no kind of add-on can stop the shop unheard (PLAN 1430).
 */
final class ExtensionFailures
{
    /** @var list<array{what: string, closed: bool}> */
    private array $failures = [];

    public function __construct(private readonly ClosedFailures $told) {}

    /** @param string $what one the order goes on without: for the shop, as an order note says it */
    public function record(string $what): void
    {
        $this->failures[] = ['what' => $what, 'closed' => false];
    }

    /**
     * One the shop cannot do without failed: orders are refused until it answers.
     *
     * @param string $id   the add-on's part, as "order_fee:deposit"
     * @param string $what for the shop manager: what failed and what it stops
     */
    public function refusing(string $id, string $what): void
    {
        $this->failures[] = ['what' => $what, 'closed' => true];
        $this->told->failed($id, $what);
    }

    /** Where to read from: what fails after this. */
    public function mark(): int
    {
        return \count($this->failures);
    }

    /** @return list<string> what failed since the mark, each once */
    public function since(int $mark): array
    {
        return array_values(array_unique(array_column(\array_slice($this->failures, $mark), 'what')));
    }

    public function closedSince(int $mark): bool
    {
        return \in_array(true, array_column(\array_slice($this->failures, $mark), 'closed'), true);
    }
}
