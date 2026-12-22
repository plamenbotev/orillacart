<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

use OrillaCart\Scripting\Application\Host\HostNamespace;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/** The extensions and their script language as a companion of OrillaCart (design 81). */
final class ExtensionsModule implements Module
{
    /** The name orillacart-companion.php gives this companion. */
    public const string NAME = 'extensions';

    public function configure(ContainerBuilder $builder, Companion $companion): void
    {
        // The host functions scripts may call, each namespace found by its interface.
        $builder->registerForAutoconfiguration(HostNamespace::class)->addTag(HostNamespace::TAG);
        new PhpFileLoader($builder, new FileLocator($companion->path('config')))->load('services.php');
    }
}
