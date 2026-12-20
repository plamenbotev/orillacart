<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Shared\Users\UserNames;

final readonly class WordPressUserNames implements UserNames
{
    public function names(array $ids): array
    {
        // Only ids a user can have: WordPress reads the list through absint(), so -1 would name user 1 (PLAN 1160).
        $ids = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (get_users(['include' => $ids,'fields' => ['ID', 'display_name']]) as $user) {
            if (\is_object($user) && isset($user->ID, $user->display_name) && is_numeric($user->ID) && \is_string($user->display_name)) {
                $names[(int) $user->ID] = $user->display_name;
            }
        }

        return $names;
    }
}
