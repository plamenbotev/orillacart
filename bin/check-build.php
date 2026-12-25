<?php

declare(strict_types=1);

/*
 * Fails when the built plugin does not work after prefixing: the autoloader must resolve prefixed library
 * classes and the plugin's own, and the libraries that generate or reflect code at runtime (Twig compiles
 * templates, the serializer, validator and Doctrine read attributes) must still find their prefixed classes,
 * and every shipped template must compile to code that names only prefixed classes.
 * OrillaCart Extensions' build names nothing of the shop's but its public API, and its own container gives its services.
 * Runs without WordPress. Usage: php bin/check-build.php <built-plugin-dir> <built-extensions-dir>
 */

use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Extension\Registry;
use OrillaCart\Ordering\Domain\DownloadGrant;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Platform\Serialization\ValidatorFactory;
use OrillaCart\Platform\Twig\ShopExtension;
use OrillaCart\Platform\Twig\TwigFactory;
use OrillaCart\Platform\Twig\TwigRenderer;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shipping\Domain\ShippingRate;
use OrillaCart\Tax\Domain\TaxGroup;
use OrillaCartExtensions\Platform\Services;
use OrillaCartExtensions\Platform\WordPress\OnTheShop;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\ScriptReference;

$pluginDir = $argv[1] ?? '';
$extensionsDir = $argv[2] ?? '';
if ($pluginDir === '' || !is_file($pluginDir . '/vendor/autoload.php') || !is_file($extensionsDir . '/vendor/scoper-autoload.php')) {
    fwrite(STDERR, "Usage: php bin/check-build.php <built-plugin-dir> <built-extensions-dir>\n");
    exit(1);
}

// As the plugin loads it (orillacart.php): with PHP-Scoper's aliases of the global functions libraries call.
require is_file($pluginDir . '/vendor/scoper-autoload.php') ? $pluginDir . '/vendor/scoper-autoload.php' : $pluginDir . '/vendor/autoload.php';

$fail = static function (string $message): never {
    fwrite(STDERR, $message . "\n");
    exit(1);
};

$classes = [
    'OrillaCart\\Vendor\\Symfony\\Component\\DependencyInjection\\Container',
    'OrillaCart\\Vendor\\Doctrine\\ORM\\EntityManager',
    'OrillaCart\\Vendor\\Doctrine\\Migrations\\DependencyFactory',
    'OrillaCart\\Vendor\\Twig\\Environment',
    'OrillaCart\\Platform\\Kernel',
];
foreach ($classes as $class) {
    if (!class_exists($class)) {
        $fail("The build's autoloader cannot find {$class}");
    }
}
echo "Autoloader resolves library and plugin classes\n";

// A constant of the site's (wp-config.php's, WordPress', another plugin's) that PHP-Scoper prefixed is one nobody
// defines: defined() says no for ever, define() tells nobody. Each belongs in scoper.inc.php's exclude-constants.
$prefixed = [];
$sources = [$pluginDir . '/orillacart.php', $pluginDir . '/uninstall.php'];
foreach (['src', 'config'] as $folder) {
    if (is_dir($pluginDir . '/' . $folder)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pluginDir . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $sources[] = $file->getPathname();
            }
        }
    }
}
foreach ($sources as $source) {
    if (is_file($source) && preg_match_all('/[\'"]OrillaCart\\\\{1,2}Vendor\\\\{1,2}([A-Z][A-Z0-9_]*)[\'"]/', (string) file_get_contents($source), $found) > 0) {
        foreach ($found[1] as $constant) {
            $prefixed[$constant] = substr($source, strlen($pluginDir) + 1);
        }
    }
}
// A library's class named inside a string of code the plugin writes (a Twig node's compiled output) is not
// prefixed with the class: the release would name a class it does not have.
$unprefixed = [];
foreach ($sources as $source) {
    if (is_file($source) && preg_match_all('/[\'"][^\'"\n]*(?<![A-Za-z])\\\\{1,2}((?:Twig|Symfony|Doctrine|Psr|Brick|Dompdf)\\\\{1,2}[A-Za-z\\\\]+)/', (string) file_get_contents($source), $found) > 0) {
        foreach ($found[0] as $at => $literal) {
            if (!str_contains($literal, 'Vendor')) {
                $unprefixed[str_replace('\\\\', '\\', $found[1][$at])] = substr($source, strlen($pluginDir) + 1);
            }
        }
    }
}
if ($unprefixed !== []) {
    $fail("The build names library classes in strings, without the prefix; name them by ::class in the source:\n" . implode("\n", array_map(static fn(string $class, string $in): string => "  {$class} ({$in})", array_keys($unprefixed), $unprefixed)));
}
echo "No library class is named unprefixed in a string\n";

if ($prefixed !== []) {
    $fail("The build prefixed constants the site defines; name them in scoper.inc.php's exclude-constants:\n" . implode("\n", array_map(static fn(string $constant, string $in): string => "  {$constant} ({$in})", array_keys($prefixed), $prefixed)));
}
echo "No constant of the site's is prefixed\n";

// WP-CLI's functions are there only when it runs the plugin, under their own names: a prefixed one ends the command.
$extensionsSources = [];
if (is_dir($extensionsDir . '/src')) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extensionsDir . '/src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $extensionsSources[] = $file->getPathname();
        }
    }
}
$wpCli = array_filter([...$sources, ...$extensionsSources], static fn(string $source): bool => is_file($source) && preg_match('/Vendor\\\\WP_CLI\b/', (string) file_get_contents($source)) === 1);
if ($wpCli !== []) {
    $fail("The build prefixed WP-CLI's functions; name WP_CLI in scoper.inc.php's exclude-namespaces:\n" . implode("\n", array_map(static fn(string $source): string => '  ' . $source, $wpCli)));
}
echo "No function of WP-CLI's is prefixed\n";

// A list the scripts' reference reads as data, which PHP-Scoper leaves behind unless its finder names it.
if (!is_file($extensionsDir . '/config/frame.json')) {
    $fail("The build of OrillaCart Extensions has no config/frame.json; name it in its scoper.inc.php's finders.\n");
}
echo "The list of what a frame's script may do is in the build\n";

// Twig writes PHP for each template that names its own classes; they must be the prefixed ones.
// Rendered through the plugin's own factory, from a template in a temporary plugin folder.
$plugin = sys_get_temp_dir() . '/orillacart-check-build-' . bin2hex(random_bytes(4));
mkdir($plugin . '/' . TwigFactory::PLUGIN_FOLDER, 0o755, true);
// Macros, imports and includes compile to code of their own, as do tests such as "in" and "starts with".
$templates = [
    'check.twig' => '{% import "macros.twig" as m %}{% for item in items %}{{ item|upper }} {% endfor %}{{ html }}'
        . '{{ "%.2f"|format(price) }}{{ m.mark("a") }}{% include "part.twig" with {x: 1} %}'
        . '{{ "a" in items ? "" : "-" }}{{ "mug" starts with "m" ? "!" : "" }}{{ items is empty ? "" : "." }}',
    'macros.twig' => '{% macro mark(text) %}[{{ text }}]{% endmacro %}',
    'part.twig' => '{% set y = x + 1 %}({{ y }})',
];
foreach ($templates as $name => $source) {
    file_put_contents($plugin . '/' . TwigFactory::PLUGIN_FOLDER . '/' . $name, $source);
}
$renderer = new TwigRenderer(new TwigFactory(new PluginContext($plugin . '/orillacart.php', 'check'))->create());
$html = $renderer->render('check.twig', ['items' => ['mug'], 'html' => '<b>', 'price' => 2.5]);
foreach (array_keys($templates) as $name) {
    unlink($plugin . '/' . TwigFactory::PLUGIN_FOLDER . '/' . $name);
}
rmdir($plugin . '/' . TwigFactory::PLUGIN_FOLDER);
rmdir($plugin);
if ($html !== 'MUG &lt;b&gt;2.50[a](2)-!.') {
    $fail('Twig rendered ' . var_export($html, true) . ' instead of the expected template output.');
}
echo "Twig compiles and renders templates\n";

// The shipped templates use more of Twig: compile each and look for a class name left without the prefix.
// The plugin's own extension names the functions and filters; compiling never calls them, so it needs no settings.
$extension = new ReflectionClass(ShopExtension::class)->newInstanceWithoutConstructor();
$shipped = new TwigFactory(new PluginContext($pluginDir . '/orillacart.php', 'check'), $extension)->create();
$folder = $pluginDir . '/' . TwigFactory::PLUGIN_FOLDER;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file instanceof SplFileInfo) {
        continue;
    }
    $name = substr($file->getPathname(), strlen($folder) + 1);
    $code = $shipped->compileSource($shipped->getLoader()->getSourceContext($name));
    // Twig's classes outside the library's prefix; the plugin's own Platform\Twig namespace is fine.
    if (preg_match('/(?<!Vendor\\\\)(?<!Platform\\\\)(?<![A-Za-z])Twig\\\\[A-Z]/', $code, $match) === 1) {
        $fail(sprintf('The compiled %s names %s without the prefix.', $name, $match[0]));
    }
}
echo "Every shipped template compiles to prefixed classes\n";

// The serializer and validator read attributes from plugin DTOs; their class names were rewritten too.
$serializers = new SerializerFactory();
$mapper = new RequestMapper($serializers->create(), new ValidatorFactory()->create(), $serializers->nameConverter(), new GettextTranslations());
$dto = $mapper->map(['currency' => 'USD', 'fewer_decimals' => 0, 'weight_unit' => 'lb', 'dimension_unit' => 'in'], UpdateSettings::class);
if ($dto->currency !== 'USD' || $dto->fewerDecimals !== 0) {
    $fail('The serializer did not fill the settings DTO.');
}
try {
    $mapper->map(['currency' => 'usd', 'fewer_decimals' => 0, 'weight_unit' => 'lb', 'dimension_unit' => 'in'], UpdateSettings::class);
    $fail('The validator accepted a lower-case currency code.');
} catch (HttpException $e) {
    if ($e->status !== 422) {
        $fail('Invalid input gave status ' . $e->status . ' instead of 422.');
    }
}
// Nested lists are typed by docblocks, read with phpdoc-parser, which was prefixed too.
$product = $mapper->map(['price' => '9.5', 'attributes' => [['name' => 'Size', 'options' => [['name' => 'M', 'adjustment' => '2']]]]], SaveProduct::class);
if (!($product->attributes[0] ?? null) instanceof SaveAttribute || $product->attributes[0]->options[0]->name !== 'M') {
    $fail('The serializer did not fill the nested attribute DTOs of a product.');
}
echo "Serializer and validator read DTO attributes\n";

// Doctrine reads the entity mapping from attributes, whose class names were prefixed with the library.
// With the server version given, Doctrine reads the mapping without connecting to a database.
$database = new DatabaseConfig('127.0.0.1', null, null, 'none', 'none', 'none', 'utf8mb4', '', 'wp_orillacart_', '8.4.0');
$entityManager = new EntityManagerFactory($database, new PluginContext($pluginDir . '/orillacart.php', 'check'))->create();
$metadata = $entityManager->getClassMetadata(TaxGroup::class);
if ($metadata->getTableName() !== 'wp_orillacart_tax_groups' || !$metadata->hasAssociation('rates') || !$metadata->isIdGeneratorIdentity()) {
    $fail('Doctrine did not read the mapping attributes of TaxGroup.');
}
$metadata = $entityManager->getClassMetadata(Product::class);
// Library classes cannot be named here: in the build they carry the prefix.
$joinTable = $metadata->getAssociationMapping('sets')->toArray()['joinTable'] ?? null;
if (!isset($metadata->embeddedClasses['pricing']) || !is_array($joinTable) || ($joinTable['name'] ?? null) !== 'wp_orillacart_product_attribute_sets') {
    $fail('Doctrine did not read the embedded pricing or the attribute sets of Product.');
}
// DQL names its token types in strings too; parsing a query proves the lexer finds them.
$sql = $entityManager->createQuery('SELECT g, r FROM ' . TaxGroup::class . ' g LEFT JOIN g.rates r ORDER BY g.name')->getSQL();
if (!is_string($sql) || !str_contains($sql, 'wp_orillacart_tax_groups')) {
    $fail('Doctrine could not turn a DQL query into SQL.');
}
// Embedded value objects with column prefixes, and enum columns, as orders and shipping rates use them.
$metadata = $entityManager->getClassMetadata(Order::class);
if (($metadata->getFieldMapping('billing.country')->columnName ?? null) !== 'billing_country' || ($metadata->getFieldMapping('status')->enumType ?? null) === null) {
    $fail('Doctrine did not read the embedded addresses or the status enum of Order.');
}
if ($entityManager->getClassMetadata(ShippingRate::class)->getFieldMapping('weight.max')->columnName !== 'weight_max') {
    $fail('Doctrine did not read the embedded ranges of ShippingRate.');
}
$sql = $entityManager->createQuery('DELETE FROM ' . Cart::class . ' c WHERE c.updatedAt < :before')->getSQL();
if (!is_string($sql) || !str_contains($sql, 'wp_orillacart_carts')) {
    $fail('Doctrine could not turn a DQL delete into SQL.');
}
// A download is counted with one UPDATE using CASE, whose DQL tokens must resolve in the scoped lexer too.
$sql = $entityManager->createQuery('UPDATE ' . DownloadGrant::class . ' g SET g.remaining = CASE WHEN g.remaining IS NULL THEN g.remaining ELSE g.remaining - 1 END WHERE g.id = :id')->getSQL();
if (!is_string($sql) || !str_contains($sql, 'CASE WHEN')) {
    $fail('Doctrine could not turn the download counter into SQL.');
}
echo "Doctrine reads the entity mapping and parses DQL\n";

// The extension API is what add-ons compile against: it may name only plain PHP and its own classes, since
// every library class is renamed in the build and an add-on cannot know the new names.
$extensionFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pluginDir . '/src/Extension', FilesystemIterator::SKIP_DOTS));
$checked = 0;
foreach ($extensionFiles as $file) {
    if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
        continue;
    }
    $code = (string) file_get_contents($file->getPathname());
    if (preg_match('/OrillaCart\\\\{1,2}Vendor|\buse (?!OrillaCart\\\\Extension\\\\)[A-Z]\w*\\\\/', $code, $match) === 1) {
        $fail(sprintf('%s names %s: the extension API must not use library or plugin-internal classes.', $file->getFilename(), $match[0]));
    }
    ++$checked;
}
if ($checked === 0) {
    $fail('The build has no extension API.');
}
echo "The extension API names no library classes\n";

// The libraries ship by allowlist (bin/vendor-files.php): their PHP outside test folders, and the data files
// they read. A schema, a translation catalogue, a test helper or a shell script in the zip fails the build.
/** @var array{php_excluded: list<string>, data: list<string>} $vendorFiles */
$vendorFiles = require __DIR__ . '/vendor-files.php';
$matches = static function (string $path, array $patterns): bool {
    foreach ($patterns as $pattern) {
        if (is_string($pattern) && preg_match($pattern, $path) === 1) {
            return true;
        }
    }

    return false;
};
$vendor = $pluginDir . '/vendor';
$shipped = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file instanceof SplFileInfo || $file->isDir()) {
        continue;
    }
    $path = substr(str_replace('\\', '/', $file->getPathname()), strlen($vendor) + 1);
    $php = $file->getExtension() === 'php' && !$matches($path, $vendorFiles['php_excluded']);
    if (!$php && !$matches($path, $vendorFiles['data'])) {
        $fail("vendor/{$path} is not on the list of library files the release ships (bin/vendor-files.php).");
    }
    ++$shipped;
}
foreach (['dompdf/dompdf/lib/res/html.css', 'dompdf/dompdf/lib/fonts/mustRead.html', 'dompdf/dompdf/VERSION', 'composer/autoload_classmap.php'] as $needed) {
    if (!is_file($vendor . '/' . $needed)) {
        $fail("vendor/{$needed} is missing from the build.");
    }
}
echo "The libraries ship only their code and the data they read ({$shipped} files)\n";

// OrillaCart Extensions is a plugin of its own (design 84): the shop's build holds none of its code.
foreach (['companions', 'src/Scripting', 'src/Packages', 'src/Platform/Scripting'] as $theirs) {
    if (file_exists($pluginDir . '/' . $theirs)) {
        $fail("The shop's build holds {$theirs}, which is OrillaCart Extensions'.");
    }
}
// Each copy goes with its licence, and with the notices of the libraries built into its scripts.
foreach ([$pluginDir, $extensionsDir] as $dir) {
    if (!is_file($dir . '/LICENSE') || !str_contains((string) file_get_contents($dir . '/LICENSE'), 'GNU GENERAL PUBLIC LICENSE')) {
        $fail("{$dir} ships without its licence.");
    }
    // Written by the build beside the scripts (tools/webpack/notices.js), which fails for a library without one.
    $builds = glob($dir . '/build/*', GLOB_ONLYDIR);
    foreach ($builds === false ? [] : $builds as $scripts) {
        if (!is_file($scripts . '/THIRD-PARTY-NOTICES.txt')) {
            $fail("{$scripts} ships without the notices of the libraries in its scripts (THIRD-PARTY-NOTICES.txt).");
        }
    }
}
foreach ([$vendor, $extensionsDir . '/vendor'] as $libraries) {
    /** @var array{packages: list<array{name: string}>} $installed */
    $installed = json_decode((string) file_get_contents($libraries . '/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($installed['packages'] as $library) {
        $its = scandir($libraries . '/' . $library['name']);
        if ($its === false || preg_grep('/^(LICEN[CS]E|COPYING)(\.[A-Za-z]+)?$/', $its) === []) {
            $fail("vendor/{$library['name']} ships without its licence.");
        }
    }
}
echo "Each plugin ships its licence and the notices of what it includes\n";

// Of the shop it names the public API alone, and of the libraries its own copies alone.
$read = 0;
foreach (['src', 'config', 'generated'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extensionsDir . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        ++$read;
        if (preg_match('/(?<![A-Za-z0-9_\\\\])\\\\{0,2}(OrillaCart\\\\{1,2}(?!Extension\\\\)[A-Z]\w*|(?:Symfony|Psr)\\\\{1,2}[A-Z]\w*)/', (string) file_get_contents($file->getPathname()), $named) === 1) {
            $fail("{$file->getPathname()} names {$named[1]}, which is neither the shop's public API nor its own.");
        }
    }
}
echo "OrillaCart Extensions names only the shop's public API and its own libraries ({$read} files)\n";

// Its container loads beside the shop's, and gives its services.
defined('ABSPATH') || define('ABSPATH', $pluginDir . '/');
require $extensionsDir . '/vendor/scoper-autoload.php';
$context = new PluginContext($pluginDir . '/orillacart.php', PluginContext::headerVersion($pluginDir . '/orillacart.php') ?? '');
$shop = new Kernel($context)->container();
$container = require $extensionsDir . '/' . Services::COMPILED;
if (!is_object($container) || !method_exists($container, 'get') || !method_exists($container, 'set') || !method_exists($container, 'has')) {
    $fail('OrillaCart Extensions ships no container.');
}
$container->set(Registry::class, $shop->get(WordPressExtensions::class));
if ($container->has(OnTheShop::class) !== true || !$container->get(HostCatalog::class) instanceof HostCatalog || !$container->get(ScriptReference::class) instanceof ScriptReference) {
    $fail('OrillaCart Extensions\' container does not give its services.');
}
echo "OrillaCart Extensions' own container gives its services beside the shop's\n";
