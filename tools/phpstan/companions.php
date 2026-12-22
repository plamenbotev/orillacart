<?php

declare(strict_types=1);

// The companions the repository carries load by their own loader, not Composer's (design 81): PHPStan reflects
// on their classes as the tests do.
OrillaCart\Platform\Companion\Companions::inSource(dirname(__DIR__, 2));
