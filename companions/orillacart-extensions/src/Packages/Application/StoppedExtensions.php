<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Home\HomeContributor;
use OrillaCart\Extension\Home\HomeLine;

/** On the Home screen: how many extensions were stopped after failing, for the shop to look. */
final readonly class StoppedExtensions implements HomeContributor
{
    public function __construct(private PackageService $packages, private SiteWords $words) {}

    public function id(): string
    {
        return 'stopped_extensions';
    }

    public function tiles(): array
    {
        return [];
    }

    public function needsYou(): array
    {
        $stopped = $this->packages->stopped();

        return $stopped === 0 ? [] : [new HomeLine(\sprintf($this->words->plural('%d extension stopped after failing', '%d extensions stopped after failing', $stopped), $stopped), 'extensions', HomeLine::ATTENTION)];
    }
}
