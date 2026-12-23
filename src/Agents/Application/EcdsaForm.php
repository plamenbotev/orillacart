<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * The one form a signature is known by. ECDSA takes two values for each signature, r with s and r with the curve's
 * order less s: anyone who has one can write the other. The shop knows both by the lower s, so a signature taken
 * once is taken in either form. An Ed25519 signature has one form.
 */
final class EcdsaForm
{
    /** The order of each curve's group (SEC 2: secp256r1, secp384r1), big-endian. */
    private const array ORDERS = [
        'P-256' => 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551',
        'P-384' => 'ffffffffffffffffffffffffffffffffffffffffffffffffc7634d81f4372ddf581a0db248b0a77aecec196accc52973',
    ];

    /**
     * @param array<string, mixed> $key       the public key (a JWK) the signature holds with
     * @param string               $signature its bytes: r and s, one after the other, for ECDSA
     */
    public static function of(array $key, string $signature): string
    {
        $curve = $key['crv'] ?? null;
        $order = \is_string($curve) ? (string) hex2bin(self::ORDERS[$curve] ?? '') : '';
        $size = \strlen($order);
        if ($size === 0 || \strlen($signature) !== 2 * $size) {
            return $signature;
        }
        $s = substr($signature, $size);
        $other = self::less($order, $s);

        return substr($signature, 0, $size) . (strcmp($other, $s) < 0 ? $other : $s);
    }

    /** $from less $taken, numbers of the same length with $from the greater, as a signature that holds has it. */
    private static function less(string $from, string $taken): string
    {
        $left = '';
        $borrow = 0;
        for ($at = \strlen($from) - 1; $at >= 0; --$at) {
            $digit = \ord($from[$at]) - \ord($taken[$at]) - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $left = \chr(($digit + 256) % 256) . $left;
        }

        return $left;
    }
}
