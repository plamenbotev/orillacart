<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** The values of a call's arguments, worked out in the order written. */
final class Args
{
    /**
     * @param list<Expression> $args
     *
     * @return list<mixed>
     */
    public static function values(array $args, Context $c, Frame $f): array
    {
        $values = [];
        foreach ($args as $arg) {
            $values[] = $arg->value($c, $f);
        }

        return $values;
    }
}
