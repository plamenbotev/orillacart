<?php

declare(strict_types=1);

/*
 * Compiles the shop's service container for a release into generated/ (CompiledContainer.php and container.php,
 * which returns an instance). Usage: php bin/compile-container.php <plugin-dir>
 */

use OrillaCart\Platform\Kernel;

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
