<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Web;

/** What another server answered (Requests::send()), whatever its status. Since version 42. */
final readonly class Answer
{
    /**
     * @param array<string, string> $headers by name in lowercase
     * @param bool                  $whole   false when the body was cut at Requests::MOST_BYTES
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
        public bool $whole = true,
    ) {}
}
