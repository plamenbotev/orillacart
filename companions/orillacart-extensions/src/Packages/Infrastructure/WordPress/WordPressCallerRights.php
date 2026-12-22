<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\CallerRights;

final readonly class WordPressCallerRights implements CallerRights
{
    public function holds(string $capability): bool
    {
        return current_user_can($capability);
    }
}
