<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Shell\ShellServices;
use OrillaCart\Platform\Shell\ShopShell;
use OrillaCart\Platform\WordPress\Cli\WpCli;
use OrillaCart\Platform\WordPress\Plugin;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The shop's shell (design 80) against WordPress: it runs on a container that reaches every service, and
 * `$shop->rest()` at its prompt changes the shop as the admin screens do: its requests carry
 * the user's nonce, and the route still checks the user's rights and the request.
 */
final class ShellTest extends RestTestCase
{
    public function testTheShellsContainerReachesEveryServiceAndTheSitesDoesNot(): void
    {
        $site = Plugin::booted()?->container();
        self::assertNotNull($site);
        self::assertFalse($site->has(OrderRepository::class), 'the site keeps only the areas\' services');

        $shell = Kernel::shellContainer(\dirname(__DIR__, 2));
        self::assertInstanceOf(Container::class, $shell, 'written out and loaded, as the release\'s container is');
        self::assertNotInstanceOf(ContainerBuilder::class, $shell);
        self::assertInstanceOf(OrderRepository::class, $shell->get(OrderRepository::class));
        self::assertInstanceOf(EntityManagerInterface::class, $shell->get(EntityManagerInterface::class));
        self::assertInstanceOf(OrderRepository::class, new ShellServices($shell)->get('OrderRepository'));
        self::assertFalse(WpCli::runs('orillacart', 'shell'), 'the site boots on its own container but under the shell');
    }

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
