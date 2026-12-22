<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * No code is made from data (design 82): what runs is code the plugin ships, never PHP written from a value a
 * user, an extension or a script gave. So in the plugin's code (`src/`, a companion's `src/`):
 *
 * - no `eval`;
 * - no include but of a file of WordPress written out (`ABSPATH . 'wp-admin/includes/plugin.php'`) and of the
 *   files named in INCLUDES, each a file the release ships or one compiled from the plugin's own sources, with why;
 * - no call of a callable made from a value: a function called by a name held in a variable (`$name()` where
 *   `$name` may be text or an array), `call_user_func`, `call_user_func_array`, a method or a class named by a
 *   value (`$object->$method()`, `$class::method()` or `new $class` with `$class` mere text). A closure or an
 *   object held in a variable is code the plugin wrote and may be called, and so may a class of a known kind
 *   (`class-string<JobHandler>`, checked with `is_a`). Code that must pick by a value picks from an allow-list
 *   written out (a `match`), as the script Engine picks its operations; what calls a callable PHP code gave is
 *   named in CALLS, with why.
 *
 * @implements Rule<Node\Expr>
 */
final class NoCodeFromDataRule implements Rule
{
    /** The includes allowed, by the file they are in (as its path ends), with why. */
    private const array INCLUDES = [
        // The service container, compiled by Symfony from the plugin's own services (config/services.php) or
        // shipped prebuilt in the release; written to a folder only the site's owner may write to (CacheFolders).
        '/src/Platform/Kernel.php',
        // The starter plugin's own container, which its release ships compiled (bin/compile).
        '/examples/orillacart-bookings/src/Services.php',
        // A companion plugin's manifest: a PHP file it ships, returning literals.
        '/src/Platform/Companion/Companion.php',
        // A companion plugin's classes, by its autoload folders: files it ships.
        '/src/Platform/Companion/CompanionClasses.php',
        // The `.asset.php` files the build writes beside each script it ships, returning literals.
        '/src/Platform/WordPress/Storefront/StorefrontScripts.php',
        '/src/Platform/WordPress/Admin/AdminScripts.php',
        '/src/Platform/WordPress/Extensions/WordPressExtensionFrames.php',
    ];

    /**
     * The calls of a callable held in a value allowed, by the file they are in, with why: each calls what PHP code
     * gave (WordPress, an add-on's plugin, the plugin's own declarations), never what a script or a request named.
     */
    private const array CALLS = [
        // Another plugin's callback on one of the shop's actions, as the plugin gave it to WordPress, called in a guard.
        '/src/Platform/WordPress/GuardedCallback.php',
        // The REST handler WordPress chose for the route, called in the language of the post being previewed.
        '/src/Platform/WordPress/Languages/BlockPreviewLanguage.php',
        // The service and method an #[AsHook] class or a registrar of the plugin names.
        '/src/Platform/WordPress/HookRegistrar.php',
        // The `callback` of a Choice constraint written in the plugin's own request classes.
        '/src/Shared/Http/Routing/RuleWords.php',
        '/src/Assistant/Application/InputSchemas.php',
        // The class of each migration, as Doctrine Migrations found it in the plugin's migrations folders.
        '/src/Platform/Doctrine/TablePrefixMigrationFactory.php',
    ];

    private const array CALL_BY_NAME = ['call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array'];

    public function getNodeType(): string
    {
        return Node\Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $file = $scope->getFile();
        if (!str_contains($file, '/src/') || str_contains($file, '/vendor/')) {
            return [];
        }
        if ($node instanceof Eval_) {
            return [self::error('No eval: no code is made from data (design 82). Run data through objects of known operations, as the script Engine does.', 'noEval')];
        }
        if ($node instanceof Include_) {
            return self::ofWordPress($node->expr) || array_any(self::INCLUDES, static fn(string $allowed): bool => str_ends_with($file, $allowed))
                ? []
                : [self::error('No include but of a file the release ships (design 82): a file the plugin wrote from data is never run. If this one is shipped or compiled from the plugin\'s own sources, name it in NoCodeFromDataRule::INCLUDES with why.', 'noInclude')];
        }
        if (array_any(self::CALLS, static fn(string $allowed): bool => str_ends_with($file, $allowed))) {
            return [];
        }
        if ($node instanceof FuncCall) {
            if ($node->name instanceof Node\Name) {
                return \in_array(strtolower($node->name->toString()), self::CALL_BY_NAME, true)
                    ? [self::byValue()]
                    : [];
            }

            return $scope->getType($node->name)->isObject()->yes() ? [] : [self::byValue()];
        }
        if (($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) && !$node->name instanceof Node\Identifier) {
            return [self::byValue()];
        }
        if (($node instanceof StaticCall || $node instanceof New_) && $node->class instanceof Node\Expr && !self::known($scope, $node->class)) {
            return [self::byValue()];
        }

        return [];
    }

    /** `ABSPATH . '…'`: a file of WordPress, named in the code. */
    private static function ofWordPress(Node\Expr $path): bool
    {
        return $path instanceof Node\Expr\BinaryOp\Concat
            && $path->left instanceof Node\Expr\ConstFetch && $path->left->name->toString() === 'ABSPATH'
            && $path->right instanceof Node\Scalar\String_ && !str_contains($path->right->value, '..');
    }

    /** An object, or the name of a class of a known kind (`class-string<HealthCheck>`): its methods are the kind's. */
    private static function known(Scope $scope, Node\Expr $class): bool
    {
        $type = $scope->getType($class);

        return $type->isObject()->yes()
            || $type->isClassString()->yes() && $type->getObjectTypeOrClassStringObjectType()->getObjectClassNames() !== [];
    }

    private static function byValue(): IdentifierRuleError
    {
        return self::error('No call of a callable made from a value (design 82): call the function, method or class by its name, or pick it from an allow-list written out (a match).', 'callByValue');
    }

    private static function error(string $message, string $identifier): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('orillacart.' . $identifier)->build();
    }
}
