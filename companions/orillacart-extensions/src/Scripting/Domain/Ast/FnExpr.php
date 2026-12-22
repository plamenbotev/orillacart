<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain\Ast;

/** `fn(params…) { body }`, named in a declaration or a lambda in an expression. */
final readonly class FnExpr extends Expr
{
    /**
     * @param list<string> $params
     * @param list<Stmt>   $body
     * @param array<string, Expr> $defaults what a parameter is when the caller leaves it out, by its name
     */
    public function __construct(public array $params, public array $body, int $line, int $column, public array $defaults = [])
    {
        parent::__construct($line, $column);
    }
}
