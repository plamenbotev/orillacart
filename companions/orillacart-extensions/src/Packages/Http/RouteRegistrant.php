<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Http;

use OrillaCart\Extension\Registry;
use OrillaCart\Shared\Extension\Registrant;

/** Gives the shop the extensions' own routes, for the admin's screen, editors and the assistant: /addons/extensions/…. */
final readonly class RouteRegistrant implements Registrant
{
    /** @param array<class-string, \Closure(): object> $routes makes each class of routes, when one of its routes is called */
    public function __construct(private array $routes) {}

    public function register(Registry $registry): void
    {
        foreach ($this->routes as $class => $make) {
            $registry->add($class, $make);
        }
    }
}
