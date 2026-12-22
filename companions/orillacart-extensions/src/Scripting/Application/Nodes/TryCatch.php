<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Catchable;

/** `try … catch e`: what the script may catch (Catchable); a limit of the host is never one of them. */
final readonly class TryCatch extends Line
{
    public function __construct(At $at, private Block $body, private ?string $variable, private Block $handler)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        try {
            return $this->body->run($c, $f);
        } catch (Catchable $e) {
            return $this->variable === null ? $this->handler->run($c, $f) : $this->handler->pass($c, $f, null, null, $this->variable, $e->value());
        }
    }
}
