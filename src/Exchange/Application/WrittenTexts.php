<?php

declare(strict_types=1);

namespace OrillaCart\Exchange\Application;

/**
 * A product's text as an assistant may write it, whichever way it writes it: a product's own tools or a file of them.
 */
interface WrittenTexts
{
    /**
     * @return string the text written anew
     *
     * @throws \InvalidArgumentException for what it may not have, saying what
     */
    public function written(string $text): string;
}
