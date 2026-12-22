<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

/**
 * Whether an order may be recorded as paid because somebody says its money came: staff completing it or taking it as
 * paid, a courier who delivered it, an add-on. No provider confirms such a payment. The gift cards answer it (a
 * module above this one): what makes money of an order is theirs to know.
 */
interface PaidOnWord
{
    /**
     * @param list<int> $productIds the order's products, as its lines name them
     * @param int|null  $userId     who says so; null when nobody signed in does (an add-on, a courier)
     *
     * @return string|null why not, for that person to read; null when it may be
     */
    public function refusal(array $productIds, ?int $userId): ?string;
}
