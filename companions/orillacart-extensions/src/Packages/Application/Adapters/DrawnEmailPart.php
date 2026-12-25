<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\ShownEmail;

/** What an extension's email part answered in a test or a preview, for the shop to draw as it draws a part of an email. */
final readonly class DrawnEmailPart implements EmailPart
{
    /**
     * @param list<array<string, mixed>> $pieces
     * @param list<string>               $sites
     */
    public function __construct(private string $id, private array $pieces, private array $sites) {}

    public function id(): string
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->id;
    }

    public function description(): string
    {
        return '';
    }

    public function addOn(): string
    {
        return '';
    }

    public function about(): array
    {
        return ShopRecord::cases();
    }

    public function pieces(ShownEmail $email): array
    {
        return $this->pieces;
    }

    public function sites(): array
    {
        return $this->sites;
    }
}
