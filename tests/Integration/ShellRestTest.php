<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Shell\ShopShell;

/**
 * `$shop->rest()` at the shell's prompt changes the shop as the admin screens do (design 80): its requests carry
 * the user's nonce, and the route still checks the user's rights and the request.
 */
final class ShellRestTest extends RestTestCase
{
    public function testAChangeCarriesTheNonceAndTheRouteStillChecksTheRest(): void
    {
        // rest() needs neither the transactions nor the script session.
        $shop = new \ReflectionClass(ShopShell::class)->newInstanceWithoutConstructor();

        $this->actAs('administrator');
        $missing = $shop->rest('POST', '/orders/999999999/notes', ['text' => 'From the shell']);
        self::assertSame(404, $missing['status'], 'past the nonce, to the route: ' . json_encode($missing['data']));
        self::assertSame(422, $shop->rest('POST', '/orders/999999999/notes', [])['status'], 'the request is still checked');

        $this->actAs('subscriber');
        $refused = $shop->rest('POST', '/orders/999999999/notes', ['text' => 'From the shell']);
        self::assertSame(403, $refused['status']);
        self::assertNotSame('orillacart_invalid_nonce', \is_array($refused['data']) ? $refused['data']['code'] ?? null : null, 'refused for the rights, not the nonce');
    }
}
