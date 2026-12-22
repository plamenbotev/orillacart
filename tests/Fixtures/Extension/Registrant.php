<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Registry;

/** An add-on of a test's, for a registry WordPress passes no action (LoneRegistry). */
interface Registrant
{
    public function register(Registry $registry): void;
}
