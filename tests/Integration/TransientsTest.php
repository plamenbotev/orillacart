<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Infrastructure\WordPress\TransientLinkCodes;
use OrillaCart\Integrations\Infrastructure\WordPress\TransientAuthorizationCodes;
use OrillaCart\Reports\Infrastructure\WordPress\TransientHomeCache;
use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shared\WordPress\Transients;
use OrillaCart\Tax\Infrastructure\WordPress\TransientTaxQuoteCache;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env. PLAN 1193: WordPress keeps a transient of 0 seconds for ever, and the tax quote cache, the Home
 * cache and the sign-in code stores passed the time they were given on as it was: an answer, an overview or a code
 * asked to be kept for no time would never end. Every transient goes through one owner, which refuses it.
 */
final class TransientsTest extends TestCase
{
    private const string NAME = 'orillacart_test_1193';

    protected function tearDown(): void
    {
        delete_transient(self::NAME);
    }

    public function testATransientOfNoSecondsIsRefused(): void
    {
        foreach ([0, -5] as $seconds) {
            try {
                Transients::keep(self::NAME, 'kept', $seconds);
                self::fail("refused: {$seconds}");
            } catch (ContractBroken $e) {
                self::assertStringContainsString('at least a second', $e->getMessage());
            }
        }
        self::assertFalse(get_transient(self::NAME), 'nothing kept');

        self::assertTrue(Transients::keep(self::NAME, 'kept', 60));
        self::assertSame('kept', get_transient(self::NAME));
    }

    public function testTheStoresRefuseToKeepForNoTime(): void
    {
        $refused = [];
        foreach ([
            'tax quotes' => static fn() => new TransientTaxQuoteCache()->put('contract-1193', [['rate' => '20']], 0),
            'Home' => static fn() => new TransientHomeCache()->put('contract-1193', ['today' => []], 0),
            'link codes' => static fn() => new TransientLinkCodes()->issue(['client' => 'c', 'redirect' => 'https://agent.example/back', 'challenge' => 'x', 'customer' => 1, 'scopes' => [], 'issued' => 1], 0),
            'authorization codes' => static fn() => new TransientAuthorizationCodes()->issue(['key' => 1, 'client' => 'c'], 0),
        ] as $store => $put) {
            try {
                $put();
            } catch (ContractBroken) {
                $refused[] = $store;
            }
        }

        self::assertSame(['tax quotes', 'Home', 'link codes', 'authorization codes'], $refused);
        self::assertNull(new TransientTaxQuoteCache()->get('contract-1193'));
        self::assertNull(new TransientHomeCache()->get('contract-1193'));
    }
}
