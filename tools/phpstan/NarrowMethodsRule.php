<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A public method of an Application or Domain class takes at most 6 parameters, 3 of them optional (design 79).
 *
 * A wide list of optional inputs is how a forgotten one compiled: an order was priced again in five places from a
 * function with 18 optional inputs, and each place forgot another (F4, F11, F13, F14). More inputs than this are a
 * request object, made by named constructors that each fill it whole. Constructors are not counted: an entity or
 * a value is made whole by its constructor. The extension API is not either: it changes only by adding.
 *
 * @implements Rule<InClassMethodNode>
 */
final class NarrowMethodsRule implements Rule
{
    public const int MOST = 6;
    public const int MOST_OPTIONAL = 3;

    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $method = $node->getOriginalNode();
        if (!$method->isPublic() || $method->name->toLowerString() === '__construct') {
            return [];
        }
        if (preg_match('#/src/[^/]+/(Application|Domain)/#', $scope->getFile()) !== 1) {
            return [];
        }
        // A method an interface of the extension API declares has the parameters the API gave it.
        foreach ($node->getClassReflection()->getInterfaces() as $interface) {
            if (str_starts_with($interface->getName(), 'OrillaCart\\Extension\\') && $interface->hasNativeMethod($method->name->toString())) {
                return [];
            }
        }
        $all = \count($method->params);
        $optional = \count(array_filter($method->params, static fn(Node\Param $param): bool => $param->default !== null || $param->variadic));
        if ($all <= self::MOST && $optional <= self::MOST_OPTIONAL) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'Method %s::%s() takes %d parameters, %d of them optional (at most %d and %d): give it a request object with named constructors, so no caller can leave an input out.',
                $node->getClassReflection()->getDisplayName(),
                $method->name->toString(),
                $all,
                $optional,
                self::MOST,
                self::MOST_OPTIONAL,
            ))->identifier('orillacart.wideMethod')->build(),
        ];
    }
}
