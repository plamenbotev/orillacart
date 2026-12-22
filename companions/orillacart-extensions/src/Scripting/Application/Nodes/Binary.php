<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `a op b`: the two sides in the order written; `or`, `and` and `??` read the right only when they need it. */
final readonly class Binary implements Expression
{
    public function __construct(private string $op, private Expression $left, private Expression $right) {}

    public function value(Context $c, Frame $f): mixed
    {
        $left = $this->left->value($c, $f);
        switch ($this->op) {
            case 'or':
                return Ops::truthy($left) || Ops::truthy($this->right->value($c, $f));
            case 'and':
                return Ops::truthy($left) && Ops::truthy($this->right->value($c, $f));
            case '??':
                return $left ?? $this->right->value($c, $f);
        }
        $right = $this->right->value($c, $f);

        return match ($this->op) {
            '==' => Ops::eq($left, $right),
            '!=' => !Ops::eq($left, $right),
            '<' => Ops::cmp($left, $right) < 0,
            '>' => Ops::cmp($left, $right) > 0,
            '<=' => Ops::cmp($left, $right) <= 0,
            '>=' => Ops::cmp($left, $right) >= 0,
            'in' => Ops::in($left, $right),
            'not in' => !Ops::in($left, $right),
            'starts with' => Ops::startsWith($left, $right),
            'ends with' => Ops::endsWith($left, $right),
            'matches' => Ops::matches($left, $right),
            '..' => $c->bytes(Ops::range($left, $right)),
            '+' => Ops::add($left, $right),
            '-' => Ops::sub($left, $right),
            '~' => $c->bytes(Ops::concat($left, $right)),
            '*' => Ops::mul($left, $right),
            '/' => Ops::div($left, $right),
            '//' => Ops::intdiv($left, $right),
            '%' => Ops::mod($left, $right),
            default => Ops::pow($left, $right),
        };
    }
}
