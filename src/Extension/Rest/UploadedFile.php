<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/** A file sent to an add-on's route (Request::$files), which arrived whole. Since version 42. */
final readonly class UploadedFile
{
    /**
     * @param string $name as the sender calls it: check it, and make a name of your own to keep the file under
     * @param string $path where it lies until the request ends: read it, or move it to keep it
     * @param int    $size in bytes
     */
    public function __construct(
        public string $name,
        public string $path,
        public int $size,
    ) {}
}
