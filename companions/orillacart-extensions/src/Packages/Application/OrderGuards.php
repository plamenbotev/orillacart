<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;

/** Whether an extension has a say in what may be ordered: read from its scripts, as one that cannot start has nothing else to ask. */
final class OrderGuards
{
    public static function in(string $source): bool
    {
        try {
            $declarations = Parser::parse($source)->declarations;
        } catch (SyntaxError) {
            return preg_match('/\b(cart_rule|checkout_field)\b/', $source) === 1;
        }

        return array_any($declarations, static fn(object $declaration): bool => $declaration->kind === 'cart_rule' || ($declaration->kind === 'checkout_field' && isset($declaration->functions['check'])));
    }
}
