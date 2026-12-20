<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Security;

/**
 * The one maker of random UUIDs (version 4, RFC 9562), PLAN 1210: a webhook's event id, an agent's order update,
 * and the extension scripts' crypto.uuid() alike, from the system's secure random source.
 */
final class Uuid
{
    public static function random(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
