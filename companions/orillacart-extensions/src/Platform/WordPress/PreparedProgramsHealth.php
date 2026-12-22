<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Platform\Scripting\PreparedFolder;

/** Whether the extensions' programs can be kept prepared, or are made anew on every request. */
final readonly class PreparedProgramsHealth
{
    public function __construct(private PreparedFolder $folder) {}

    public static function label(): string
    {
        return __('Prepared extensions', 'orillacart');
    }

    /** @return array{status: string, label: string, description: string} */
    public function check(): array
    {
        return $this->folder->path() === null
            ? [
                'status' => 'recommended',
                'label' => __('Extensions are prepared anew for every page', 'orillacart'),
                'description' => __('The shop works, but slower: it has no safe folder to keep prepared extensions in. Let PHP write to wp-content/cache/orillacart-extensions, and let no other user of the server write there.', 'orillacart'),
            ]
            : [
                'status' => 'good',
                'label' => __('Extensions are kept prepared', 'orillacart'),
                'description' => __('Pages run them without preparing them again.', 'orillacart'),
            ];
    }
}
