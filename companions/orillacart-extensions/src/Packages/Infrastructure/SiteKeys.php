<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure;

/**
 * The keys this plugin signs and seals with, one for each purpose, so that what was made for one is no good for another.
 * They come from the site's secret keys and its id: another site's, and those of a site whose salts changed, are others.
 */
final readonly class SiteKeys
{
    /** @param string|null $secret what the keys are made from; null for the site's own, read once needed */
    public function __construct(#[\SensitiveParameter] private ?string $secret = null) {}

    /** @return non-empty-string 32 bytes */
    public function for(string $purpose): string
    {
        return hash_hmac('sha256', "orillacart-extensions {$purpose}", $this->secret ?? wp_salt('auth') . '|' . get_current_blog_id(), true);
    }

    /** @return string 64 hexadecimal characters */
    public function sign(string $purpose, string $data): string
    {
        return hash_hmac('sha256', $data, $this->for($purpose));
    }

    public function verify(string $purpose, string $data, #[\SensitiveParameter] string $signature): bool
    {
        return hash_equals($this->sign($purpose, $data), $signature);
    }
}
