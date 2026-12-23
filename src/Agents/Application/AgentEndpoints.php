<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/** Where the shop answers agents, and the links it hands buyers. */
interface AgentEndpoints
{
    /** Where agents read the shop's profile: /.well-known/ucp at the site's root. */
    public function profile(): string;

    /** The REST endpoint, without a trailing slash: OpenAPI paths go after it. */
    public function rest(): string;

    public function mcp(): string;

    /** The shop's own address, for a buyer to go on at when nothing could be put in a cart. */
    public function shop(): string;

    /** A product's own page, where a buyer makes the choices an agent cannot (PLAN 678); null when it has none to show. */
    public function product(int $productId): ?string;

    /**
     * The link that hands the session's cart to the buyer's browser at the shop's checkout, signed for it alone.
     *
     * @param string $handoverId what the link names the session by (AgentCheckout::handoverId()), never its id
     */
    public function continueUrl(string $handoverId): string;
}
