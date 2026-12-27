<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Domain;

/**
 * Whether the order's customer said that a withdrawal is theirs, where it was declared with only the order's number and
 * email, which others may know. The withdrawal counts either way; this is for the shop to go by.
 */
enum WithdrawalProof: string
{
    /** Asked by the link in the acknowledgement, and not answered. */
    case Missing = 'missing';
    /** They followed the link and said it was them. */
    case Given = 'given';
    /** They followed the link and said it was not. */
    case Denied = 'denied';
}
