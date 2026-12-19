<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A date made from text names the zone the text is in (design 79, "Time").
 *
 * `new \DateTimeImmutable($text)` reads text without a zone in PHP's default zone, which WordPress sets to UTC:
 * a date the shop wrote in its own zone is then off by the offset (F23). The zone is given as the second
 * argument; a moment written as "@<seconds>" carries its own. With no argument at all the clock is the owner.
 * The shop's code only: a test makes its fixed moments in the zone it states, and runs in a shop whose zone is
 * not UTC (design 79), so a wrong zone there fails the test itself.
 *
 * @implements Rule<New_>
 */
final class ZonedDatesRule implements Rule
{
    private const array DATES = ['datetimeimmutable', 'datetime'];

    public function getNodeType(): string
    {
        return New_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!str_contains($scope->getFile(), '/src/') || !$node->class instanceof Node\Name || !\in_array(strtolower($scope->resolveName($node->class)), self::DATES, true)) {
            return [];
        }
        $arguments = $node->getArgs();
        if ($arguments === [] || \count($arguments) >= 2) {
            return [];
        }
        $text = $arguments[0]->value;
        if ($text instanceof Node\Scalar\String_ && str_starts_with($text->value, '@')) {
            return [];
        }
        if ($text instanceof Node\Expr\BinaryOp\Concat && $text->left instanceof Node\Scalar\String_ && str_starts_with($text->left->value, '@')) {
            return [];
        }

        return [
            RuleErrorBuilder::message('A date made from text names its zone: pass the shop\'s zone (the clock\'s) or UTC as the second argument, or make it through the clock.')
                ->identifier('orillacart.zonelessDate')
                ->build(),
        ];
    }
}
