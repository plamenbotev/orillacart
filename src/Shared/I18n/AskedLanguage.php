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

    /**
     * The shop's language the tags ask for first; null when the shop has none of them, or one language only.
     *
     * @param string $tags BCP 47 tags, as Accept-Language lists them, or a language's code; empty for none
     */
    public function best(string $tags): ?Language;
}
