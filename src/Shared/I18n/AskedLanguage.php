<?php

declare(strict_types=1);

namespace OrillaCart\Shared\I18n;

/**
 * Work in the language a caller asks for by language tags (Accept-Language, UCP's context.language), when the
 * shop has it: the shop's words, the translated names of its products. A language the shop has not leaves the
 * work in the shop's own.
 */
interface AskedLanguage
{
    /**
     * @template T
     *
     * @param string        $tags BCP 47 tags, as Accept-Language lists them; empty for none
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function in(string $tags, \Closure $work): mixed;
}
