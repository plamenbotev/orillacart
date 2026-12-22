<?php

declare(strict_types=1);

/*
 * Compiles the service containers for a release: the core's alone, into generated/ (CompiledContainer.php and
 * container.php, which returns an instance), and, for the companions staged in its companions/ folder, the core's
 * with theirs, into each companion's generated/<build>/ (design 81): a site with those companions at those
 * versions loads it and builds nothing.
 * Usage: php bin/compile-container.php <plugin-dir>
 */

use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;

$pluginDir = $argv[1] ?? '';
if ($pluginDir === '' || !is_dir($pluginDir)) {
    fwrite(STDERR, "Usage: php bin/compile-container.php <plugin-dir>\n");
    exit(1);
}
$pluginDir = (string) realpath($pluginDir);

require $pluginDir . '/vendor/autoload.php';

$builder = Kernel::buildContainer($pluginDir);
$builder->compile();

$generated = $pluginDir . '/' . dirname(Kernel::COMPILED_CONTAINER_FILE);
Kernel::writeContainer($builder, $generated, 'CompiledContainer');
echo "Compiled container written to {$generated}\n";

$companions = Companions::inSource($pluginDir);
if ($companions->refused !== []) {
    fwrite(STDERR, $companions->refused[0]->getMessage() . "\n");
    exit(1);
}
if ($companions->loaded !== []) {
    $version = PluginContext::headerVersion($pluginDir . '/orillacart.php') ?? '';
    $build = new PluginContext($pluginDir . '/orillacart.php', $version, $companions)->build;
    $builder = Kernel::buildContainer($pluginDir, $companions);
    $builder->compile();
    foreach ($companions->loaded as $companion) {
        $folder = dirname($companion->path(Kernel::prebuiltFile($build)));
        Kernel::writeContainer($builder, $folder, Kernel::prebuiltClass($build));
        echo "The container with the companions ({$build}) written to {$folder}\n";
    }
}
