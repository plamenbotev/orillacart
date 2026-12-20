<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Application\VatRegistry;
use OrillaCart\Tax\Infrastructure\WordPress\ViesVatRegistry;
use OrillaCart\Tests\Fixtures\Tax\FakeViesServer;
use OrillaCart\Tests\Fixtures\Tax\VatRegistryContract;
use Psr\Log\NullLogger;

/**
 * The site's VIES client, asking a stand-in of VIES's REST API, to the same contract as the tests' (FakeVatRegistryTest).
 * Without the rate limit of checks per visitor, which would keep counts of the test's own address.
 */
final class ViesVatRegistryTest extends VatRegistryContract
{
    private FakeViesServer $server;

    protected function setUp(): void
    {
        $this->server = new FakeViesServer();
        $this->server->install();
    }

    protected function tearDown(): void
    {
        $this->server->uninstall();
        foreach ($this->server->asked as $number) {
            // The answer the client kept a day, under the name it gives it.
            delete_transient('orillacart_vies_' . substr(hash('sha256', $number), 0, 32));
        }
    }

    protected function registry(): VatRegistry
    {
        return new ViesVatRegistry(new NullLogger());
    }

    protected function register(string $number, ?string $name): void
    {
        $this->server->known[$number] = $name;
    }

    protected function goDown(): void
    {
        $this->server->down = true;
    }

    protected function comeBack(): void
    {
        $this->server->down = false;
    }
}
