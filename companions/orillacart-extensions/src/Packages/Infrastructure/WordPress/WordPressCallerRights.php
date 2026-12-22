<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\CallerRights;

final readonly class WordPressCallerRights implements CallerRights
{
    public function holds(string $capability): bool
    {
        return current_user_can($capability);
    }
}
