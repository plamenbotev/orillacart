<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Domain\AgentLinkRepository;
use OrillaCart\Customers\Application\PersonalDataSource;

/** The AI assistants a customer linked to their account, and what each may do; an erasure ends the links (EndLinksOfErased). */
final readonly class AgentLinkPersonalData implements PersonalDataSource
{
    public function __construct(private AgentLinkRepository $links) {}

    public function personalData(string $email, ?int $customerId): array
    {
        $items = [];
        foreach ($customerId === null ? [] : $this->links->ofCustomer($customerId) as $link) {
            $items[] = ['group' => 'orillacart-agent-links', 'label' => 'Linked AI assistants', 'id' => 'orillacart-agent-link-' . $link->id(), 'data' => array_values(array_filter([
                ['name' => 'Assistant', 'value' => $link->platform()],
                ['name' => 'May use', 'value' => implode(', ', $link->scopes())],
                ['name' => 'Linked', 'value' => $link->createdAt()->format(\DATE_ATOM)],
                $link->lastUsedAt() === null ? null : ['name' => 'Last used', 'value' => $link->lastUsedAt()->format(\DATE_ATOM)],
            ]))];
        }

        return $items;
    }
}
