<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\Domain\RuleViolation;

/** An add-on could not give out or erase what it holds of a person: the request is not done, and nothing of it is. */
final class AddOnPrivacyFailed extends RuleViolation
{
    public static function exporting(string $addOn, ?\Throwable $e = null): self
    {
        return new AddOnPrivacyFailed('The add-on "%s" could not say what it holds of this person, so the export is not complete. Try again; if it fails again, tell the add-on\'s makers.', 'orillacart_addon_export_failed', $e, [$addOn]);
    }

    public static function erasing(string $addOn, ?\Throwable $e = null): self
    {
        return new AddOnPrivacyFailed('The add-on "%s" could not erase what it holds of this person, so nothing was erased this time. Try again; if it fails again, tell the add-on\'s makers. With the add-on switched off the shop erases its own part, but what the add-on holds stays.', 'orillacart_addon_erasure_failed', $e, [$addOn]);
    }

    /** What is switched off cannot forget: the person stays whole until it is on, or gone with all it keeps. */
    public static function switchedOff(string $addOn): self
    {
        return new AddOnPrivacyFailed('"%s" keeps data of people and is not running, so it can neither give it out nor erase it, and nothing was done. Switch it on (on a network, for all its sites), or correct what keeps it from starting, and try again. If the shop no longer needs it, delete it together with its data.', 'orillacart_addon_switched_off', values: [$addOn]);
    }
}
