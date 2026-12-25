<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Home\HomeContributor;
use OrillaCart\Extension\Home\HomeLine;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use Psr\Clock\ClockInterface;

/** On the Home screen: how many extensions failed in the last day, for the shop to look. */
final readonly class FailingExtensions implements HomeContributor
{
    public function __construct(private Failures $failures, private SiteWords $words, private ClockInterface $clock) {}

    public function id(): string
    {
        return 'failing_extensions';
    }

    public function tiles(): array
    {
        return [];
    }

    public function needsYou(): array
    {
        $failing = \count(array_unique(array_map(static fn(FailedFunction $failed): string => $failed->extension, $this->failures->since($this->clock->now()->modify('-1 day')))));

        return $failing === 0 ? [] : [new HomeLine(\sprintf($this->words->plural('%d extension failed in the last day', '%d extensions failed in the last day', $failing), $failing), 'extensions', HomeLine::ATTENTION)];
    }
}
