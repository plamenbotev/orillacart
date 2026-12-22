<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures;

use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Integration\SiteContext;
use OrillaCartExtensions\Platform\Services;
use Psr\Container\ContainerInterface;

/** This plugin's services on the test site, joined to a shop as a request joins them: through the shop's action. */
final class OnTheSite
{
    /**
     * @template T of object
     *
     * @param class-string<T>         $class
     * @param ContainerInterface|null $shop  the shop it works in; a new one, as the next request has, when not given
     *
     * @return T
     */
    public static function get(string $class, ?ContainerInterface $shop = null): object
    {
        $registry = ($shop ?? new Kernel(SiteContext::now())->container())->get(WordPressExtensions::class);
        \assert($registry instanceof WordPressExtensions);
        $registry->collected();

        return Services::on($registry)->get($class);
    }
}
