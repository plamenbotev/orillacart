<?php

declare(strict_types=1);

namespace CompanionExample;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\Module;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class ExampleModule implements Module
{
    public function configure(ContainerBuilder $builder, Companion $companion): void
    {
        new PhpFileLoader($builder, new FileLocator($companion->path('config')))->load('services.php');
    }
}
