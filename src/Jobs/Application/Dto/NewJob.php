<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

use OrillaCart\Jobs\Domain\JobKey;

/**
 * A job to push, with its lane already chosen by its handler.
 */
final readonly class NewJob
{
    public ?string $uniqueKey;

    /**
     * @param array<string, mixed> $payload what the handler needs, as JSON
     */
    public function __construct(
        public string $queue,
        public string $type,
        public array $payload,
        ?string $uniqueKey,
        public \DateTimeImmutable $availableAt,
    ) {
        $this->uniqueKey = $uniqueKey === null ? null : JobKey::of($uniqueKey);
    }
}
