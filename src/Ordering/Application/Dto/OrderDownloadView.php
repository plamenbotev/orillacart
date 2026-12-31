<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Ordering\Domain\DownloadGrant;
use OrillaCart\Shared\Security\Shows;

/**
 * A file the buyer may download, with its link and what is left of it.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class OrderDownloadView
{
    public function __construct(
        public int $orderNumber,
        public string $product,
        public string $name,
        public string $url,
        public ?int $remaining,
        public ?string $expiresAt,
        public int $downloads,
        public int $id = 0,
        /** The place of its item in the order. */
        public int $line = 0,
        /** Kept for withdrawals and the personal data export. A matching accessor name would expose it in JSON. */
        private ?\DateTimeImmutable $firstStart = null,
    ) {}

    public function firstDownloadedAt(): ?\DateTimeImmutable
    {
        return $this->firstStart;
    }

    /**
     * @param \Closure(string): string $url the link of a token
     */
    public static function fromGrant(DownloadGrant $grant, string $product, \Closure $url): self
    {
        return new self($grant->order()->id(), $product, $grant->name(), $url($grant->token()), $grant->remaining(), $grant->expiresAt()?->format(\DATE_ATOM), $grant->downloads(), $grant->id(), $grant->linePosition(), $grant->firstDownloadedAt());
    }
}
