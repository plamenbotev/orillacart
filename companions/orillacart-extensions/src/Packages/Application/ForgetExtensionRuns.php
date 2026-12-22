<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Background\Every;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Registry;
use OrillaCart\Shared\Extension\Registrant;
use Psr\Clock\ClockInterface;

/**
 * The log of extensions' runs, as long as the shop keeps history. Recordings hold what a run saw, customers' data
 * among it: they go after a day, whatever the shop keeps of history.
 */
final readonly class ForgetExtensionRuns implements Registrant
{
    public function __construct(
        private RunLog $runs,
        private Recordings $recordings,
        private ClockInterface $clock,
        private Registry $shop,
    ) {}

    public function register(Registry $registry): void
    {
        $registry->add(self::class, fn(): self => $this);
    }

    #[Every(Interval::Daily)]
    public function forget(): void
    {
        $now = $this->clock->now();
        // Apart: what one forgot is kept if the other fails.
        $this->shop->transactions()->run(fn() => $this->runs->forgetBefore($now->sub(new \DateInterval(\sprintf('P%dD', $this->shop->shop()->historyDays())))));
        $this->shop->transactions()->run(fn() => $this->recordings->forgetBefore($now->sub(new \DateInterval('PT' . Recordings::KEPT_HOURS . 'H'))));
    }
}
