<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();
    $services->load('CompanionExample\\', '../src/')->exclude(['../src/*/Domain/', '../src/ExampleModule.php']);
    $services->load('CompanionExample\\', '../src/*/Application/')->public();
};
