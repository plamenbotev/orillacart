<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Security;

/**
 * Seals what would let someone act as the shop, such as a service's key, so a copy of the database alone does not give
 * it away (Registry::secrets()). Give the shop the sealed values you keep (HoldsSecrets), so they are sealed again when
 * the site gets a new key. Since version 42.
 */
interface Secrets
{
    /** The text sealed, to keep in place of it; an empty text stays empty. */
    public function seal(#[\SensitiveParameter] string $plain): string;

    /**
     * The text again. Null when it can no longer be opened, as after the salts in wp-config.php were changed: ask the
     * owner for it anew, as if it was never given. A text that was never sealed comes back as it is.
     */
    public function open(string $sealed): ?string;
}
