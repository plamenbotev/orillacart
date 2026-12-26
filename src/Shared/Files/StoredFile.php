<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Files;

/**
 * A file the shop keeps privately: its key in the store, and what it was when uploaded.
 */
final readonly class StoredFile
{
    public function __construct(
        public string $key,
        public string $filename,
        public string $mimeType,
        public int $size,
    ) {}

    /** Whether the text is a key the store gives (32 hex digits): nothing else names a file, nor a path out of it. */
    public static function isKey(string $key): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', $key) === 1;
    }
}
