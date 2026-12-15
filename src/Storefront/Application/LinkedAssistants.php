<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Application;

/**
 * The assistants a customer linked their account to (design 76), for their account page: which platforms may
 * shop as them, since when, and when each last did.
 */
interface LinkedAssistants
{
    /**
     * @return list<array{id: int, platform: string, scopes: list<string>, linked_at: string, last_used_at: ?string}>
     */
    public function ofCustomer(int $customerId): array;
}
