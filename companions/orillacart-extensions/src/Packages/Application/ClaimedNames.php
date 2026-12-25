<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedRouteTool;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;

/**
 * The names an extension's parts take in the shop: a cart rule, a checkout question, a filter, a tool. The shop keeps
 * the first of a name, so an extension that took another's would stand in its place. One is not enabled while another
 * add-on has a name of its, and does not start where one came to have it since.
 */
final readonly class ClaimedNames
{
    /** @param \Closure(): Registry $registry a closure: the registry asks the extensions what they register */
    public function __construct(private \Closure $registry) {}

    /**
     * @param list<LoadedPackage> $running the extensions that run now, the one asked about among them or not
     *
     * @throws PackageRuleViolation
     */
    public function mustBeFree(string $extension, PackageManifest $manifest, array $running): void
    {
        $others = $own = [];
        foreach ($running as $loaded) {
            foreach (self::of($loaded->slug, $loaded->manifest) as [$part, $name]) {
                if ($loaded->slug === $extension) {
                    $own[$part][$name] = true;
                } else {
                    $others[$part][$name] = $loaded->name;
                }
            }
        }
        $registry = ($this->registry)();
        $taken = [];
        foreach (self::of($extension, $manifest) as [$part, $name, $label]) {
            if (isset($others[$part][$name])) {
                $taken[] = \sprintf('%s (the extension "%s")', $label, $others[$part][$name]);
            } elseif (!isset($own[$part][$name]) && $registry->isTaken($part, $name)) {
                $taken[] = $label;
            }
        }
        if ($taken !== []) {
            throw new PackageRuleViolation('Another add-on of the shop has these names already: %s. Give them names of their own, or switch the other off first.', 'orillacart_extension_names_taken', values: [implode(', ', $taken)]);
        }
    }

    /**
     * What an extension that starts would register under a name the shop has given already.
     *
     * @return list<string> as the script declares them: `cart_rule "adults"`
     */
    public static function heldInThe(Registry $registry, LoadedPackage $loaded): array
    {
        return array_values(array_column(array_filter(self::of($loaded->slug, $loaded->manifest), static fn(array $claim): bool => $registry->isTaken($claim[0], $claim[1])), 2));
    }

    /**
     * @return list<array{string, string, string}> the registry's method, the name it is given, and what the script calls it
     */
    private static function of(string $extension, PackageManifest $manifest): array
    {
        $claims = [];
        foreach ($manifest->all() as $declaration) {
            $kind = $declaration['kind'];
            $name = $declaration['name'];
            if ($name === null) {
                continue;
            }
            $label = Compiler::label($kind, $declaration['words'], $name);
            $part = ExtensionDeclarations::REGISTERED[$kind] ?? null;
            if ($part !== null) {
                $claims[] = [$part, ExtensionDeclarations::registeredName($extension, $kind, $name), $label];
            } elseif ($kind === 'route' && ScriptedRoutes::who($declaration) === 'manager' && ($declaration['props']['tool'] ?? true) !== false) {
                $claims[] = ['assistantTool', ScriptedRouteTool::nameOf($extension, $declaration, strtoupper($declaration['words'][0] ?? 'GET'), $name), $label];
            }
        }

        return $claims;
    }
}
