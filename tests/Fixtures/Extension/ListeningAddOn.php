<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Event\OnEvent;
use OrillaCart\Extension\Event\ShopEvent;

/** An add-on's class that hears of notes on orders, and fails at one that says so. */
final class ListeningAddOn
{
    /** @var list<array{int, string}> */
    public array $notes = [];

    #[OnEvent(ShopEvent::OrderNoteAdded)]
    public function noted(int $order, string $note): void
    {
        if ($note === 'fail') {
            throw new \RuntimeException('Broken add-on');
        }
        $this->notes[] = [$order, $note];
    }
}
