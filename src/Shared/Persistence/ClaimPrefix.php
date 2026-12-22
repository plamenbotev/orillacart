<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence;

/**
 * The names the plugin's claims (KeptClaims) take in the site's options, each the start of a row's name: the one
 * list of them, so the daily clean-up removes what ran out of these and of nothing else in the options table.
 */
enum ClaimPrefix: string
{
    /** A yes spent, a question's state redeemed (the assistant). */
    case Once = '_orillacart_once_';

    /** A shopper's agent's change by its idempotency key, and the answer kept for its retries. */
    case AgentKey = '_orillacart_ucp_key_';

    /** A signature a shopper's agent's request carried, taken once. */
    case AgentSignature = '_orillacart_ucp_sig_';

    /** A turn of an add-on's scheduled work, taken once in its period. */
    case AddOnSchedule = '_orillacart_schedule_';
}
