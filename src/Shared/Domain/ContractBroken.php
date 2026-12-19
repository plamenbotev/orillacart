<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * A rule of the code was broken (Contract): a mistake in the code, never something a shopper or the shop did.
 */
final class ContractBroken extends \LogicException {}
