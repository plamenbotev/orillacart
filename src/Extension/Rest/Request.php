<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/** A call of an add-on's route (Route), as it was sent: check what is in it. Since version 41. */
final readonly class Request
{
    /**
     * @param array<string, string>   $params  what stands for each {name} of the path
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $body    the JSON or the form sent; empty when it is neither
     * @param string                  $raw     the body as sent, which a service's signature is of
     * @param array<string, string>   $headers by name in lowercase
     * @param int|null                $userId  who is logged in
     * @param array<string, UploadedFile> $files the files of a form (multipart), by their fields. Since version 42
     * @param bool                    $readOnly whether it came with an API key that only reads, so nothing may change:
     *                                          asked by a GET that would write. Since version 42
     */
    public function __construct(
        public string $method,
        public array $params,
        public array $query,
        public array $body,
        public string $raw,
        public array $headers,
        public ?int $userId,
        public array $files = [],
        public bool $readOnly = false,
    ) {}
}
