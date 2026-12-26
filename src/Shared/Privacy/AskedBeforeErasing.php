<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Privacy;

use OrillaCart\Shared\Domain\RuleViolation;

/**
 * Those who forget a person before the shop does, outside its transaction: the shop erases its own part only once each
 * of them has.
 */
interface AskedBeforeErasing
{
    /** @throws RuleViolation when one did not; every one was asked all the same */
    public function eraseFirst(string $email): void;
}
