<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Marketing;

/**
 * Who is on the shop's newsletter, for add-ons that write to people who agreed to it (API 60). Subscribed means signed up,
 * confirmed from the email where the shop asks for that, and not left since. Ask again right before each email: who left
 * is not written to. ShopEvent::NewsletterChanged tells when someone's answer changes.
 */
interface Newsletter
{
    /** Whether the address, in any letter case, is subscribed now. */
    public function isSubscribed(string $email): bool;

    /** The sign-up with this id, one who left or has yet to confirm too; null once it was erased. */
    public function find(int $id): ?Subscription;

    /**
     * Those subscribed now, by id: at most $limit (1 to 500) after the one with the id $after. A page shorter than
     * $limit is the last.
     *
     * @return list<Subscription>
     *
     * @throws \InvalidArgumentException for a limit outside 1 to 500
     */
    public function subscribers(int $after = 0, int $limit = 100): array;
}
