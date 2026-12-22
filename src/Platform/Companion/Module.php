<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * What a companion plugin adds to the shop (design 81): a plugin built from OrillaCart's own repository and
 * released with it, such as the extensions and their script language; a site refuses any other (Companion::isOurs(),
 * design 84). Not the add-on API, which other people's plugins use and which changes only by adding: a companion may
 * use any of the core's classes, and runs only on the core's minor series it was built with.
 *
 * Its routes, hooks, jobs, commands, admin pages, assistant tools and the rest join as the core's do, by the
 * interfaces and attributes they carry; its entities, migrations, templates and admin scripts are found in its
 * folder by the names its manifest gives. Only its services are its own to add, here.
 */
interface Module
{
    /** Adds the companion's services to the container, after the core's own: typically it loads its config/services.php. */
    public function configure(ContainerBuilder $builder, Companion $companion): void;
}
