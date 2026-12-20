<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A job scheduled ahead, such as a search document to build again when a sale starts.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ScheduledJobView
{
    /**
     * @param array<string, mixed> $payload      empty, and the unique key null, where the jobs screens leave them out
     * @param bool                 $payloadShown false where they were left out (JobOverview, PLAN 1148)
     */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $uniqueKey,
        public array $payload,
        public string $at,
        public string $about = '',
        public bool $payloadShown = true,
    ) {}

    /**
     * As the jobs screens show it: with what it is for, and only the part of its payload its handler allows.
     *
     * @param array<string, mixed>|null $payload null: neither the payload nor the unique key is shown
     */
    public function shown(string $about, ?array $payload): self
    {
        return $payload === null
            ? new self($this->id, $this->type, null, [], $this->at, $about, false)
            : new self($this->id, $this->type, $this->uniqueKey, $payload, $this->at, $about);
    }
}
