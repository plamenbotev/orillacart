<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Shared\Users\UserNames;
use OrillaCart\Shared\WordPress\WordPressIds;

final readonly class WordPressUserNames implements UserNames
{
    public function names(array $ids): array
    {
        $ids = WordPressIds::only($ids);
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
