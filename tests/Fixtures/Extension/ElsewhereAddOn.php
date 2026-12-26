<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Privacy\ErasesFirst;
use OrillaCart\Extension\Privacy\NotErased;
use OrillaCart\Extension\Registry;

/** Keeps something of people at a service elsewhere, which it asks to forget before the shop does. */
final class ElsewhereAddOn implements ErasesFirst, Registrant
{
    /** @var list<string> */
    public array $asked = [];
    public ?string $fails = null;
    /** @var (\Closure(): void)|null run as it is asked first */
    public ?\Closure $whenAsked = null;

    public function __construct(private readonly string $id = 'acme_elsewhere') {}

    public function register(Registry $registry): void
    {
        $registry->personalData($this);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function export(string $email, ?int $customerId, array $orders): array
    {
        return [];
    }

    public function eraseFirst(string $email, ?int $customerId): void
    {
        $this->asked[] = "first {$email} " . ($customerId ?? 'guest');
        if ($this->whenAsked !== null) {
            ($this->whenAsked)();
        }
        if ($this->fails !== null) {
            throw new NotErased($this->fails);
        }
    }

    public function erasePerson(string $email, ?int $customerId): void
    {
        $this->asked[] = "person {$email} " . ($customerId ?? 'guest');
    }

    public function eraseOrder(int $order, string $email): void {}
}
