<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A colour as every mail program knows it: "#2271b1". */
final class EmailColor
{
    /** Written the one way; null for what is no such colour. */
    public static function of(mixed $value): ?string
    {
        return \is_string($value) && preg_match('/^#[0-9a-f]{6}\z/i', $value) === 1 ? strtolower($value) : null;
    }

    /** Black or white, whichever reads better on the colour. */
    public static function on(string $background): string
    {
        $light = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $at => $weight) {
            $part = hexdec(substr($background, 1 + 2 * $at, 2)) / 255;
            $light += $weight * ($part <= 0.03928 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4);
        }

        // The contrast with white, against the contrast with black.
        return 1.05 / ($light + 0.05) >= ($light + 0.05) / 0.05 ? '#ffffff' : '#000000';
    }
}
