<?php

declare(strict_types=1);

namespace OrillaCart\Platform;

/**
 * The site a container was made for, which the kernel tells it: its tables, and what WordPress calls back on it,
 * are that site's for as long as it lives, whatever site the process is switched to meanwhile (another plugin's
 * switch_to_blog()). Never read from where the process happens to be when a service is first made.
 */
final readonly class KernelSite
{
    public function __construct(public int $id) {}
}
