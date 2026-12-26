<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use OrillaCart\Extension\Markup\PageText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A script printed in a page is text written in the code, joined with data written by PageText::json() and by nothing
 * else: a label that holds "<!--" and "<script", as wp_json_encode() writes it, keeps the browser from seeing where the
 * script ends. The shop's code only.
 *
 * @implements Rule<FuncCall>
 */
final class ScriptDataRule implements Rule
{
    /** Which argument is the script. */
    private const array PRINTS = ['wp_add_inline_script' => 1, 'wp_print_inline_script_tag' => 0, 'wp_get_inline_script_tag' => 0];

    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $at = str_contains($scope->getFile(), '/src/') && $node->name instanceof Node\Name ? self::PRINTS[strtolower($node->name->toString())] ?? null : null;
        $script = $at === null ? null : $node->getArgs()[$at] ?? null;

        return $script === null || self::isSafe($script->value, $scope) ? [] : [
            RuleErrorBuilder::message('A script of the page is text written here, joined with data by PageText::json() and nothing else.')
                ->identifier('orillacart.scriptData')
                ->build(),
        ];
    }

    private static function isSafe(Expr $script, Scope $scope): bool
    {
        if ($script instanceof Expr\BinaryOp\Concat) {
            return self::isSafe($script->left, $scope) && self::isSafe($script->right, $scope);
        }
        if ($script instanceof FuncCall && $script->name instanceof Node\Name && strtolower($script->name->toString()) === 'sprintf') {
            return array_all($script->getArgs(), static fn(Node\Arg $part): bool => !$part->unpack && self::isSafe($part->value, $scope));
        }
        if ($script instanceof Expr\StaticCall) {
            return $script->class instanceof Node\Name && $scope->resolveName($script->class) === PageText::class && $script->name instanceof Node\Identifier && $script->name->toLowerString() === 'json';
        }

        return $scope->getType($script)->isConstantScalarValue()->yes();
    }
}
