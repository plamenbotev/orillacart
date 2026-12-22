<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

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
