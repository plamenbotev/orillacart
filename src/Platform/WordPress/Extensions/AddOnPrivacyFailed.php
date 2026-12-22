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
}
