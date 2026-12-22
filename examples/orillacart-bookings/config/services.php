<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return static function (ContainerConfigurator $container): void {
    // The hours of a day an appointment may start at, in the shop's time.
    $container->parameters()->set('hours', range(9, 16));

    $services = $container->services()->defaults()->autowire()->public()->bind('$hours', '%hours%');
    $services->load('Acme\\Bookings\\', '../src/')->exclude(['../src/{Appointment,Plugin,Services}.php']);
};
