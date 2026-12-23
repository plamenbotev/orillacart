<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * Whether the shop deals with a platform's agents (PLAN 674, 1331): it sells through agents, and the platform is
 * among those the owner serves. The one answer for both ways: what a platform may ask, and what it is told.
 */
final readonly class ServedPlatforms
{
    public function __construct(private AgentCommerceSwitch $switch) {}

    /**
     * The platform of a profile, named by its host exactly. A profile a request only names is not proven to be its
     * sender's: a choice of platforms holds against one that names another's when the owner also asks for signed
     * requests.
     */
    public function serves(string $agent): bool
    {
        if (!$this->switch->on()) {
            return false;
        }
        $which = $this->switch->whichPlatforms();
        if ($which === AgentCommerceSwitch::ANY) {
            return true;
        }
        $host = parse_url($agent, \PHP_URL_HOST);
        $named = \is_string($host) && \in_array(strtolower($host), $this->switch->namedPlatforms(), true);

        return $which === AgentCommerceSwitch::ONLY ? $named : !$named;
    }
}
