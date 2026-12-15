<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/** Whether the shop sells through shoppers' agents: the owner switches it on in Shop › Integrations. */
interface AgentCommerceSwitch
{
    public function on(): bool;

    public function set(bool $on): void;

    /**
     * Whether only agents that sign their requests are served (AgentSignatures). Off, a signature is checked when
     * a request has one, and a request without is taken.
     */
    public function signaturesRequired(): bool;

    public function requireSignatures(bool $required): void;
}
