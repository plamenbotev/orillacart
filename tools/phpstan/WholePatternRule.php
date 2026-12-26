<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A pattern that ends in `$` lets a line break through after what it checked: "payfast\n" was an extension's id, beside
 * the real one's. It ends in `\z`, or has the `D` modifier; with `m` the `$` is each line's own. The shop's code only.
 *
 * @implements Rule<FuncCall>
 */
final class WholePatternRule implements Rule
{
    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $first = $node->getArgs()[0] ?? null;
        if (!str_contains($scope->getFile(), '/src/') || !$node->name instanceof Node\Name || strtolower($node->name->toString()) !== 'preg_match' || $first === null) {
            return [];
        }
        $patterns = array_map(static fn($known): string => $known->getValue(), $scope->getType($first->value)->getConstantStrings());
        // Of one put together from what is not known here, the end that is.
        if ($patterns === [] && $first->value instanceof Node\Expr\BinaryOp\Concat && $first->value->right instanceof Node\Scalar\String_) {
            $patterns = [$first->value->right->value];
        }
        foreach ($patterns as $pattern) {
            if (preg_match('/(?<!\\\\)(?:\\\\\\\\)*\$\)*[^\w\s\\\\]([a-zA-Z]*)\z/', $pattern, $found) === 1 && strpbrk($found[1], 'Dm') === false) {
                return [
                    RuleErrorBuilder::message('The pattern ends in $, which lets a line break through at the end: write \z, or add the D modifier.')
                        ->identifier('orillacart.openPattern')
                        ->build(),
                ];
            }
        }

        return [];
    }
}
